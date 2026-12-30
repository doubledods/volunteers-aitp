<?php

namespace Tests\Feature;

use App\Http\Controllers\WelcomeController;
use App\Models\Event;
use App\Models\Invite;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserRole;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class OneTapSetupTest extends TestCase
{
    use RefreshDatabase;

    const KEY = 'test-key-test-key-test-key-test-key-1234';

    const SAM = ['email' => 'sam@example.org', 'full_name' => 'Sam Example', 'display_name' => 'Sam', 'phone' => '555-0100'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Setting::setOneTapSetup(true);
        Setting::setLoginLinks(true);
        config(['mail.default' => 'array', 'mail.driver' => 'array', 'mail.admin_alert_email' => 'info@example.org', 'app.site_url' => 'http://localhost', 'app.invite_api_key' => self::KEY]);
        Mail::purge();

        foreach(['admin', 'volunteer'] as $role)
        {
            Role::firstOrCreate(['name' => $role]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sentMail()
    {
        return Mail::mailer()->getSymfonyTransport()->messages();
    }

    private function api($data = self::SAM, $key = self::KEY)
    {
        return $this->withHeaders($key === null ? [] : ['Authorization' => 'Bearer ' . $key])->postJson('/api/v1/invites', $data);
    }

    private function invite($data = [])
    {
        $response = $this->api(array_merge(self::SAM, $data))->assertStatus(201);

        return substr($response->json('link'), strlen('http://localhost'));
    }

    private function finish($path, $data = [])
    {
        return $this->post($path, array_merge(['display_name' => 'Sam', 'full_name' => 'Sam Example', 'phone' => '555-0100'], $data));
    }

    private function makeUser($attributes = [])
    {
        return User::create(array_merge(['name' => 'oldsam', 'email' => 'sam@example.org', 'password' => bcrypt('correct-horse')], $attributes))->fresh();
    }

    public function test_a_volunteer_goes_from_link_to_event_page()
    {
        $event = Event::create(['name' => 'Miami', 'description' => 'x', 'start_date' => Carbon::now()->addMonth()->format('Y-m-d'), 'end_date' => Carbon::now()->addMonth()->format('Y-m-d')]);
        $path = $this->invite();

        $this->get($path)->assertOk()->assertSee('value="Sam Example"', false)->assertSee('value="555-0100"', false)->assertSee('sam@example.org')
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertDontSee('password');
        $this->assertStringContainsString('no-store', $this->get($path)->headers->get('Cache-Control'));
        $this->assertGuest();
        $this->assertSame(0, User::count());

        $this->finish($path, ['display_name' => 'Sámmy ★'])->assertRedirect('/event/' . $event->id);

        $user = User::first();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('sammy', $user->name);
        $this->assertFalse($user->has_password);
        $this->assertSame('Sámmy ★', $user->data->burner_name);
        $this->assertSame('Sam Example', $user->data->full_name);
        $this->assertSame('555-0100', $user->data->phone);
        $this->assertSame(['volunteer'], $user->getRoleNames());

        // Welcome email to them, alert to the coordinator
        $this->assertCount(2, $this->sentMail());

        $invite = Invite::first();
        $this->assertNull($invite->full_name . $invite->display_name . $invite->phone ?: null);
        $this->assertStringNotContainsString($invite->token, $path);
    }

    public function test_emergency_contact_and_birthday_are_optional()
    {
        $path = $this->invite();
        $this->get($path)->assertOk()->assertSee('name="emergency_name"', false)->assertSee('name="emergency_phone"', false)->assertSee('name="birthday"', false);

        foreach(['2999-01-01', '0026-05-04', 'May 4'] as $wrong)
        {
            $this->finish($path, ['birthday' => $wrong, 'emergency_name' => 'Alex'])->assertRedirect($path)->assertSessionHasErrors('birthday');
        }

        // What they typed is still there to fix
        $this->get($path)->assertSee('value="Alex"', false);

        $this->finish($path, ['emergency_name' => "Alex \u{1F600}", 'emergency_phone' => '555-0199', 'birthday' => '1990-05-04'])->assertSessionHasNoErrors();
        $data = User::where('email', 'sam@example.org')->first()->data;
        $this->assertSame(['Alex', '555-0199', '1990-05-04'], [$data->emergency_name, $data->emergency_phone, substr($data->birthday, 0, 10)]);

        // The usual profile page shows the same details
        $this->get('/profile/data/edit')->assertOk()->assertSee('value="Alex"', false)->assertSee('value="555-0199"', false)->assertSee('1990-05-04');

        $this->post('/logout');
        auth()->logout();
        $this->finish($this->invite(['email' => 'kim@example.org']), ['emergency_name' => '', 'emergency_phone' => '', 'birthday' => ''])->assertSessionHasNoErrors();
        $data = User::where('email', 'kim@example.org')->first()->data;
        $this->assertSame([null, null, null], [$data->emergency_name, $data->emergency_phone, $data->birthday]);
    }

    public function test_finishing_twice_makes_one_account()
    {
        $path = $this->invite();
        $this->finish($path);
        $this->finish($path)->assertRedirect('/');
        $this->get('/logout');
        $this->finish($path)->assertOk()->assertSee('already set up');
        $this->get($path)->assertOk()->assertSee('already set up')->assertDontSee('555-0100');
        $this->assertGuest();
        $this->assertSame(1, User::count());
    }

    public function test_existing_accounts_get_the_login_page_and_nothing_changes()
    {
        $user = $this->makeUser();

        $this->api(['email' => ' SAM@Example.org ', 'display_name' => 'New name'] + self::SAM)->assertStatus(200)->assertExactJson(['status' => 'existing', 'link' => 'http://localhost/login']);
        $this->assertSame(0, Invite::count());
        $this->assertNull($user->fresh()->data);
    }

    public function test_someone_who_changed_their_email_is_still_recognised()
    {
        $this->finish($this->invite());
        User::first()->update(['email' => 'new@example.org']);

        $this->api()->assertStatus(200)->assertJson(['status' => 'existing']);
    }

    public function test_registering_another_way_retires_the_link()
    {
        $path = $this->invite();
        $this->makeUser();

        $this->get($path)->assertSee('already set up');
        $this->finish($path)->assertSee('already set up');
        $this->assertSame(1, User::count());
        $this->assertGuest();
    }

    public function test_inviting_again_replaces_the_link()
    {
        $old = $this->invite();
        $new = $this->invite(['email' => 'Sam@Example.org ']);

        $this->get($old)->assertOk()->assertSee('expired')->assertDontSee('Sam Example');
        $this->finish($old)->assertSee('expired');
        $this->assertSame(0, User::count());
        $this->finish($new);
        $this->assertSame(1, User::count());
    }

    public function test_expired_links_can_email_a_new_one_to_the_invited_address_only()
    {
        $path = $this->invite();
        $this->post($path . '/renew', ['email' => 'thief@example.org']);
        $this->assertCount(0, $this->sentMail());

        Carbon::setTestNow(Carbon::now()->addDays(31));
        $this->get($path)->assertOk()->assertSee('expired')->assertDontSee('sam@example.org');
        $this->finish($path)->assertSee('expired');

        $this->post($path . '/renew', ['email' => 'thief@example.org'])->assertRedirect($path);
        $this->assertCount(1, $this->sentMail());
        $message = $this->sentMail()->last()->getOriginalMessage();
        $this->assertSame('sam@example.org', $message->getTo()[0]->getAddress());

        preg_match('#http://localhost(/welcome/[A-Za-z0-9]{64})#', $message->getHtmlBody(), $match);
        $this->get($match[1])->assertSee('value="Sam Example"', false);

        // The old link can keep asking, up to the limit
        foreach(range(1, 4) as $i)
        {
            $this->post($path . '/renew');
        }

        $this->assertCount(3, $this->sentMail());
    }

    public function test_unknown_links_show_no_details()
    {
        $this->invite();
        $this->get('/welcome/' . str_repeat('a', 64))->assertNotFound()->assertSee("doesn't work", false)->assertSee('info@example.org')->assertDontSee('Sam Example');
        $this->post('/welcome/nope')->assertNotFound();
        $this->post('/welcome/nope/renew')->assertRedirect('/welcome/nope');
    }

    public function test_the_key_is_required()
    {
        $this->api(self::SAM, null)->assertStatus(401);
        $this->api(self::SAM, 'wrong')->assertStatus(401);

        // A blank or short key in .env never matches anything
        foreach(['', null, 'short'] as $key)
        {
            config(['app.invite_api_key' => $key]);
            $this->api(self::SAM, (string) $key)->assertStatus(401);
        }

        $this->assertSame(0, Invite::count());
    }

    public function test_wrong_keys_are_limited_without_blocking_the_right_one()
    {
        foreach(range(1, 30) as $i)
        {
            $this->api(self::SAM, 'wrong')->assertStatus(401);
        }

        $this->api(self::SAM, 'wrong')->assertStatus(429);
        $this->api()->assertStatus(201);
    }

    public function test_bad_details_are_refused_and_extras_ignored()
    {
        $this->api(['email' => 'nope'] + self::SAM)->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['email']]);
        $this->api(['full_name' => ' '] + self::SAM)->assertStatus(422);
        $this->api(['full_name' => ['a']] + self::SAM)->assertStatus(422);
        $this->api(['email' => 'a@example.org', 'full_name' => 'Ana Lee', 'phone' => 5550100, 'display_name' => null, 'user_id' => 1, 'used_at' => '2020-01-01'])->assertStatus(201);

        $invite = Invite::first();
        $this->assertSame('5550100', $invite->phone);
        $this->assertNull($invite->user_id);
        $this->assertNull($invite->used_at);
    }

    public function test_a_missing_display_name_starts_as_the_first_name()
    {
        $this->get($this->invite(['display_name' => '']))->assertSee('value="Sam"', false);
    }

    public function test_names_are_required()
    {
        $path = $this->invite();
        $this->finish($path, ['full_name' => ' '])->assertRedirect($path)->assertSessionHasErrors('full_name');
        $this->finish($path, ['display_name' => '🌸'])->assertRedirect($path)->assertSessionHasErrors('display_name');
        $this->assertSame(0, User::count());
    }

    public function test_usernames()
    {
        $names = ['Sam' => 'sam', 'Sam Lee' => 'samlee', 'José Ñandú' => 'josenandu', 'さくら' => 'volunteer', 'さくら Sakura' => 'sakura', '1234' => 'volunteer', '★☆' => 'volunteer'];

        foreach($names as $display => $username)
        {
            $this->assertSame($username, WelcomeController::usernameBase((string) $display), $display);
        }
    }

    public function test_people_with_the_same_or_unusual_names()
    {
        $made = [];

        foreach(['Sam', 'Sam', 'sam!', 'さくら', '桜', 'Al', '🌸Mia🌸'] as $i => $display)
        {
            $this->finish($this->invite(['email' => "p$i@example.org"]), ['display_name' => $display]);
            $user = User::where('email', "p$i@example.org")->first();
            $made[] = $user->name . '|' . $user->data->burner_name;
            $this->get('/logout');
        }

        $this->assertSame(['sam|Sam', 'sam2|Sam', 'sam3|sam!', 'volunteer1|さくら', 'volunteer2|桜', 'al10|Al', 'mia|Mia'], $made);
    }

    public function test_a_password_is_asked_for_while_login_links_are_off()
    {
        Setting::setLoginLinks(false);
        $path = $this->invite();

        $this->get($path)->assertSee('Choose a password');
        $this->finish($path)->assertSessionHasErrors('password');
        $this->finish($path, ['password' => 'correct-horse', 'password_confirmation' => 'correct-horse']);
        $this->assertTrue(User::first()->has_password);
        $this->get('/logout');
        $this->post('/login', ['name' => 'sam', 'password' => 'correct-horse']);
        $this->assertAuthenticated();
    }

    public function test_everything_is_hidden_while_off()
    {
        $path = $this->invite();
        Setting::query()->delete();

        $this->api()->assertStatus(404);
        $this->get($path)->assertNotFound()->assertDontSee('Sam Example');
        $this->finish($path)->assertNotFound();
        $this->post($path . '/renew')->assertNotFound();
        $this->assertSame(0, User::count());
    }

    public function test_only_admins_can_change_the_setting()
    {
        Setting::setOneTapSetup(false);
        $user = $this->makeUser();

        $this->post('/settings/one-tap', ['one_tap_setup' => '1']);
        $this->actingAs($user)->post('/settings/one-tap', ['one_tap_setup' => '1']);
        $this->assertFalse(Setting::oneTapSetup());

        UserRole::assign($user, 'admin');
        config(['app.invite_api_key' => '']);
        $this->actingAs($user->fresh())->get('/settings')->assertOk()->assertSee('Turn one-tap setup on')->assertSee('INVITE_API_KEY');
        $this->actingAs($user->fresh())->post('/settings/one-tap', ['one_tap_setup' => '1'])->assertRedirect('/settings');
        $this->assertTrue(Setting::oneTapSetup());
    }

    private function admin()
    {
        $admin = $this->makeUser(['name' => 'boss', 'email' => 'boss@example.org']);
        UserRole::assign($admin, 'admin');

        return $admin->fresh();
    }

    public function test_the_invites_page_sorts_people_by_status()
    {
        $this->invite(['email' => 'late@example.org', 'full_name' => 'Late Lee']);
        Carbon::setTestNow(Carbon::now()->addDays(31));
        $waiting = $this->invite(['email' => 'wait@example.org', 'full_name' => 'Wait <b>Ing</b>']);
        $this->finish($this->invite(['email' => 'done@example.org']), ['full_name' => 'Done Deal', 'display_name' => 'Donna']);
        $this->finish($this->invite(['email' => 'gone@example.org']), ['full_name' => 'Gone Girl', 'display_name' => 'Gone']);
        User::where('email', 'gone@example.org')->first()->delete();
        $this->invite(['email' => 'code@example.org', 'full_name' => 'Code User']);
        $this->makeUser(['name' => 'coder', 'email' => 'Code@example.org']);

        $page = $this->actingAs($this->admin())->get('/invites')->assertOk();
        $page->assertSeeInOrder(['Waiting (1)', 'Wait <b>Ing</b>', 'Expired (1)', 'Late Lee', 'Registered another way (1)', 'coder', 'Set up (2)', 'Done Deal', 'donna']);
        $page->assertSee('Account deleted since')->assertDontSee('Code User')->assertDontSee(basename($waiting));
        $page->assertDontSee('Wait <b>Ing</b>', false);
    }

    public function test_cancelling_stops_every_link_for_that_person()
    {
        $old = $this->invite();
        $new = $this->invite();
        $other = $this->invite(['email' => 'other@example.org']);
        $id = Invite::where('email', 'sam@example.org')->latest('id')->first()->id;

        $this->actingAs($this->admin())->post("/invites/$id/cancel")->assertRedirect('/invites')->assertSessionHas('success');
        $this->post("/invites/$id/cancel")->assertSessionHas('error');
        $this->get('/logout');

        foreach([$old, $new] as $path)
        {
            $this->get($path)->assertNotFound();
            $this->finish($path)->assertNotFound();
            $this->post($path . '/renew');
        }

        $this->assertSame(['boss@example.org'], User::pluck('email')->all());
        $this->assertCount(0, $this->sentMail());
        $this->get($other)->assertOk();

        // Changing your mind again works
        $this->get($this->invite())->assertOk();
    }

    public function test_a_used_link_cannot_be_cancelled()
    {
        $this->finish($this->invite());
        $this->actingAs($this->admin())->post('/invites/' . Invite::first()->id . '/cancel')->assertSessionHas('error');
        $this->assertSame(1, Invite::count());
        $this->assertSame(2, User::count());
    }

    public function test_only_admins_see_invites()
    {
        $this->invite();
        $id = Invite::first()->id;
        $user = $this->makeUser(['email' => 'v@example.org']);
        UserRole::assign($user, 'volunteer');

        $this->get('/invites')->assertDontSee('Sam Example');
        $this->post("/invites/$id/cancel");
        $this->actingAs($user->fresh())->get('/invites')->assertDontSee('Sam Example');
        $this->post("/invites/$id/cancel");
        $this->assertSame(1, Invite::count());
    }

    public function test_old_unused_invites_are_deleted()
    {
        $this->invite();
        $this->finish($this->invite(['email' => 'used@example.org']));
        Carbon::setTestNow(Carbon::now()->addDays(61));
        $this->invite(['email' => 'later@example.org']);

        $this->assertSame(['used@example.org', 'later@example.org'], Invite::orderBy('id')->pluck('email')->all());
    }

    public function test_a_database_error_keeps_personal_details_out_of_the_log()
    {
        \Illuminate\Support\Facades\Log::shouldReceive('error')->once()->withArgs(function($message)
        {
            return !str_contains($message, 'sam@example.org') && !str_contains($message, 'Sam Example');
        });
        Invite::creating(function() { throw new \Illuminate\Database\QueryException('mysql', 'insert ?', ['sam@example.org'], new \Exception('Sam Example')); });

        $this->api()->assertStatus(503);
        Invite::flushEventListeners();
    }

    public function test_deleting_the_account_lets_them_be_invited_again()
    {
        $this->finish($this->invite());
        User::first()->delete();
        $this->api()->assertStatus(201);
    }
}
