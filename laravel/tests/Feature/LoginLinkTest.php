<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class LoginLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        \App\Models\Setting::setLoginLinks(true);
        config(['mail.default' => 'array', 'mail.driver' => 'array', 'app.site_url' => 'http://localhost', 'app.register_invite' => 'letmein']);
        Mail::purge();
        foreach(['admin', 'volunteer'] as $role)
        {
            \App\Models\Role::firstOrCreate(['name' => $role]);
        }
    }

    private function makeUser($attributes = [])
    {
        $user = User::create(array_merge(['name' => 'sam', 'email' => 'sam@example.org', 'password' => bcrypt('correct-horse')], $attributes));

        return $user->fresh();
    }

    private function sentMail()
    {
        return Mail::mailer()->getSymfonyTransport()->messages();
    }

    private function requestLink($identifier = 'sam@example.org')
    {
        $before = count($this->sentMail());
        $this->post('/login/link', ['user' => $identifier])->assertRedirect('/login/code');
        $messages = $this->sentMail();

        if(count($messages) == $before)
        {
            return null;
        }

        preg_match('#/login/link/([A-Za-z0-9]{64})#', $messages->last()->getOriginalMessage()->getHtmlBody(), $match);

        return $match[1];
    }

    public function test_link_logs_in_once()
    {
        $user = $this->makeUser();
        $token = $this->requestLink();

        $this->assertNotSame($token, $user->fresh()->login_token);
        $this->post("/login/link/$token");
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->login_at);

        $this->get('/logout');
        $this->post("/login/link/$token")->assertRedirect('/login/link');
        $this->assertGuest();
    }

    public function test_opening_the_link_does_not_use_it_up()
    {
        $this->makeUser();
        $token = $this->requestLink('sam');

        $this->get("/login/link/$token")->assertOk()->assertSee('Finish logging in');
        $this->get("/login/link/$token")->assertOk();
        $this->assertGuest();
        $this->post("/login/link/$token");
        $this->assertAuthenticated();
    }

    public function test_expired_and_superseded_links_fail()
    {
        $this->makeUser();
        $first = $this->requestLink();
        $second = $this->requestLink();

        $this->post("/login/link/$first");
        $this->assertGuest();

        Carbon::setTestNow(Carbon::now()->addMinutes(31));
        $this->post("/login/link/$second")->assertRedirect('/login/link');
        $this->assertGuest();
        Carbon::setTestNow();
    }

    public function test_changing_email_or_password_cancels_the_link()
    {
        foreach(['email' => 'new@example.org', 'password' => bcrypt('another-password')] as $field => $value)
        {
            RateLimiter::clear('login-link:1');
            $user = User::first() ?: $this->makeUser();
            $token = $this->requestLink($user->name);
            $user = $user->fresh();
            $user->$field = $value;
            $user->save();

            $this->post("/login/link/$token");
            $this->assertGuest();
        }
    }

    public function test_requests_are_limited_and_do_not_reveal_accounts()
    {
        $this->makeUser();

        $this->assertNull($this->requestLink('nobody@example.org'));
        $unknown = session('success');

        foreach(range(1, 3) as $i)
        {
            $this->assertNotNull($this->requestLink());
        }

        $this->assertNull($this->requestLink());
        $this->assertSame($unknown, session('success'));
    }

    public function test_password_guesses_are_limited_but_links_still_work()
    {
        $this->makeUser();

        foreach(range(1, 10) as $i)
        {
            $this->post('/login', ['name' => 'sam', 'password' => 'wrong-password']);
        }

        // Email and username count against the same account
        $this->post('/login', ['name' => 'sam@example.org', 'password' => 'correct-horse'])->assertRedirect('/login/link');
        $this->assertGuest();

        $this->post('/login/link/' . $this->requestLink());
        $this->assertAuthenticated();
    }

    public function test_successful_password_login_resets_the_count()
    {
        $this->makeUser();

        foreach(range(1, 3) as $round)
        {
            foreach(range(1, 8) as $i)
            {
                $this->post('/login', ['name' => 'sam', 'password' => 'wrong-password']);
            }

            $this->post('/login', ['name' => 'sam', 'password' => 'correct-horse']);
            $this->assertAuthenticated();
            $this->get('/logout');
        }
    }

    public function test_register_with_or_without_a_password()
    {
        $base = ['invite' => 'letmein', 'password' => '', 'password_confirmation' => ''];

        $this->post('/register', ['name' => 'nopass', 'email' => 'a@example.org'] + $base);
        $this->assertAuthenticated();
        $this->assertFalse(User::where('name', 'nopass')->first()->has_password);
        $this->get('/logout');

        $this->post('/register', ['name' => 'withpass', 'email' => 'b@example.org', 'password' => 'correct-horse', 'password_confirmation' => 'correct-horse'] + $base);
        $this->assertTrue(User::where('name', 'withpass')->first()->has_password);
        $this->get('/logout');

        $this->post('/register', ['name' => 'oops', 'email' => 'c@example.org', 'password_confirmation' => 'correct-horse'] + $base)->assertSessionHasErrors('password');
        $this->post('/register', ['name' => 'short', 'email' => 'd@example.org', 'password' => 'abc', 'password_confirmation' => 'abc'] + $base)->assertSessionHasErrors('password');
        $this->assertSame(2, User::count());
    }

    public function test_passwordless_account_changes_need_a_recent_link()
    {
        $user = $this->makeUser();
        $user->forceFill(['has_password' => false])->save();
        $change = ['type' => 'account', 'name' => 'sam', 'email' => 'other@example.org'];

        $this->actingAs($user)->post('/profile/edit', $change)->assertRedirect('/login/link');
        $this->assertSame('sam@example.org', $user->fresh()->email);

        $this->post('/login/link/' . $this->requestLink());
        $this->get('/profile/edit')->assertOk()->assertDontSee('current_password');
        $this->post('/profile/edit', $change)->assertRedirect('/profile');
        $this->assertSame('other@example.org', $user->fresh()->email);

        $this->post('/profile/edit', ['type' => 'password', 'new_password' => 'brand-new-pass', 'new_password_confirmation' => 'brand-new-pass']);
        $this->assertTrue($user->fresh()->has_password);
    }

    public function test_password_accounts_still_need_the_password_to_change_email()
    {
        $user = $this->makeUser();

        $this->actingAs($user)->post('/profile/edit', ['type' => 'account', 'name' => 'sam', 'email' => 'x@example.org'])->assertSessionHasErrors('current_password');
        $this->assertSame('sam@example.org', $user->fresh()->email);
    }

    public function test_feature_is_off_until_an_admin_turns_it_on()
    {
        \App\Models\Setting::query()->delete();
        $this->makeUser();

        $this->get('/login')->assertOk()->assertDontSee('Email me a login link');
        $this->get('/login/link')->assertNotFound();
        $this->post('/login/link', ['user' => 'sam'])->assertNotFound();
        $this->get('/register')->assertOk()->assertDontSee('Password (optional)');
        $this->post('/register', ['invite' => 'letmein', 'name' => 'nopass', 'email' => 'a@example.org', 'password' => '', 'password_confirmation' => ''])->assertSessionHasErrors('password');
        $this->assertCount(0, $this->sentMail());
    }

    public function test_only_admins_can_change_the_setting()
    {
        \App\Models\Setting::setLoginLinks(false);
        $user = $this->makeUser();

        $this->post('/settings', ['login_links' => '1']);
        $this->actingAs($user)->get('/settings');
        $this->actingAs($user)->post('/settings', ['login_links' => '1']);
        $this->assertFalse(\App\Models\Setting::loginLinksEnabled());

        \App\Models\UserRole::assign($user, 'admin');
        $this->actingAs($user->fresh())->get('/settings')->assertOk()->assertSee('Turn login links on');
        $this->actingAs($user->fresh())->post('/settings', ['login_links' => '1'])->assertRedirect('/settings');
        $this->assertTrue(\App\Models\Setting::loginLinksEnabled());
    }

    public function test_turning_it_off_cancels_links_already_sent()
    {
        $user = $this->makeUser();
        \App\Models\UserRole::assign($user, 'admin');
        $token = $this->requestLink();

        $this->actingAs($user->fresh())->post('/settings', ['login_links' => '0']);
        $this->post('/settings', ['login_links' => '1']);
        $this->get('/logout');
        $this->post("/login/link/$token");
        $this->assertGuest();
    }

    public function test_admin_without_a_password_cannot_lock_themselves_out()
    {
        $user = $this->makeUser();
        $user->forceFill(['has_password' => false])->save();
        \App\Models\UserRole::assign($user, 'admin');

        $this->actingAs($user->fresh())->post('/settings', ['login_links' => '0']);
        $this->assertTrue(\App\Models\Setting::loginLinksEnabled());
    }

    public function test_passwordless_volunteer_can_set_a_password_while_off()
    {
        $user = $this->makeUser();
        $user->forceFill(['has_password' => false])->save();
        \App\Models\Setting::setLoginLinks(false);

        $this->actingAs($user)->post('/profile/edit', ['type' => 'account', 'name' => 'sam', 'email' => 'x@example.org'])->assertRedirect('/forgot');
        $this->get('/logout');

        $this->post('/forgot', ['user' => 'sam']);
        $token = $user->fresh()->reset_token;
        $this->post("/forgot/$token", ['password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass']);
        $this->post('/login', ['name' => 'sam', 'password' => 'brand-new-pass']);
        $this->assertAuthenticated();
    }

    public function test_password_reset_allows_three_emails_per_fifteen_minutes()
    {
        $this->makeUser();

        foreach(range(1, 3) as $i)
        {
            $this->post('/forgot', ['user' => 'sam']);
        }

        $this->post('/forgot', ['user' => 'sam']);
        $this->assertCount(3, $this->sentMail());
        $this->assertNotNull(session('error'));

        Carbon::setTestNow(Carbon::now()->addMinutes(16));
        $this->post('/forgot', ['user' => 'sam']);
        $this->assertCount(4, $this->sentMail());
        Carbon::setTestNow();
    }

    public function test_admin_can_see_and_filter_accounts_without_a_password()
    {
        $admin = $this->makeUser(['name' => 'boss', 'email' => 'boss@example.org']);
        \App\Models\UserRole::assign($admin, 'admin');
        $user = $this->makeUser();
        $user->forceFill(['has_password' => false])->save();

        $this->actingAs($admin->fresh())->get('/users')->assertOk()->assertSee('boss@example.org')->assertSee('sam@example.org');
        $this->get('/users?no_password=1')->assertOk()->assertSee('sam@example.org')->assertDontSee('boss@example.org');
        $this->get('/users?no_password=1&search=nobody')->assertOk()->assertDontSee('sam@example.org');
        $this->get('/user/' . $user->id)->assertOk()->assertSee('No (logs in with emailed links)');
    }

    private function requestCode()
    {
        $this->requestLink();
        preg_match('#>(\d{6})<#', $this->sentMail()->last()->getOriginalMessage()->getHtmlBody(), $match);

        return $match[1];
    }

    private function wrong($code)
    {
        return str_pad((string) (((int) $code + 1) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public function test_code_logs_in_once_and_cancels_the_link()
    {
        $user = $this->makeUser();
        $token = $this->requestLink();
        $code = $this->requestCode();

        $this->get('/login/code')->assertOk()->assertSee('Enter your code');
        $this->post('/login/code', ['code' => substr($code, 0, 3) . ' ' . substr($code, 3)]);
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->login_token);
        $this->get('/logout');
        $this->post("/login/link/$token");
        $this->assertGuest();
    }

    public function test_using_the_link_cancels_the_code()
    {
        $user = $this->makeUser();
        $this->post('/login/link', ['user' => 'sam']);
        $body = $this->sentMail()->last()->getOriginalMessage()->getHtmlBody();
        preg_match('#/login/link/([A-Za-z0-9]{64})#', $body, $token);
        preg_match('#>(\d{6})<#', $body, $code);

        $this->post('/login/link/' . $token[1]);
        $this->assertAuthenticated();
        $this->get('/logout');
        $this->withSession(['login_code' => ['user' => $user->id, 'event' => null]])->post('/login/code', ['code' => $code[1]]);
        $this->assertGuest();
    }

    public function test_code_only_works_in_the_browser_that_asked()
    {
        $this->makeUser();
        $code = $this->requestCode();
        $this->flushSession();

        $this->post('/login/code', ['code' => $code])->assertRedirect('/login/link');
        $this->assertGuest();
    }

    public function test_code_stops_after_five_wrong_guesses()
    {
        $this->makeUser();
        $code = $this->requestCode();

        foreach(range(1, 5) as $i)
        {
            $this->post('/login/code', ['code' => $this->wrong($code)]);
        }

        $this->post('/login/code', ['code' => $code]);
        $this->assertGuest();
    }

    public function test_new_codes_do_not_buy_unlimited_guesses()
    {
        $this->makeUser();

        foreach(range(1, 2) as $round)
        {
            $code = $this->requestCode();

            foreach(range(1, 5) as $i)
            {
                $this->post('/login/code', ['code' => $this->wrong($code)]);
            }
        }

        $this->post('/login/code', ['code' => $this->requestCode()]);
        $this->assertGuest();
    }

    public function test_expired_code_fails_and_unknown_account_looks_the_same()
    {
        $this->makeUser();
        $code = $this->requestCode();
        Carbon::setTestNow(Carbon::now()->addMinutes(31));
        $this->post('/login/code', ['code' => $code]);
        $this->assertGuest();
        Carbon::setTestNow();

        $this->post('/login/link', ['user' => 'nobody'])->assertRedirect('/login/code');
        $this->post('/login/code', ['code' => '123456'])->assertRedirect('/login/code');
        $this->assertGuest();
    }
}
