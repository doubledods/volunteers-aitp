<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AccountChangedAlertTest extends TestCase
{
    use RefreshDatabase;

    private $sam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['mail.default' => 'array', 'mail.driver' => 'array', 'mail.admin_alert_email' => 'info@example.org']);
        Mail::purge();

        foreach(['admin', 'volunteer'] as $role)
        {
            Role::firstOrCreate(['name' => $role]);
        }

        $boss = User::create(['name' => 'boss', 'email' => 'boss@example.org', 'password' => bcrypt('correct-horse')]);
        UserRole::assign($boss, 'admin');
        $this->sam = User::create(['name' => 'sam', 'email' => 'sam@example.org', 'password' => bcrypt('correct-horse')])->fresh();
        UserRole::assign($this->sam, 'volunteer');
    }

    private function sent()
    {
        return Mail::mailer()->getSymfonyTransport()->messages()->map->getOriginalMessage();
    }

    private function edit($data)
    {
        return $this->actingAs($this->sam)->post('/profile/edit', array_merge(['type' => 'account', 'name' => 'sam', 'email' => 'sam@example.org', 'current_password' => 'correct-horse'], $data))->assertSessionHasNoErrors();
    }

    public function test_changing_your_email_alerts_the_coordinator()
    {
        $this->edit(['email' => 'new@example.org']);

        $this->assertSame('new@example.org', $this->sam->fresh()->email);
        $this->assertCount(1, $this->sent());
        $mail = $this->sent()->first();
        $this->assertSame('info@example.org', $mail->getTo()[0]->getAddress());
        $this->assertSame('Email changed: sam <sam@example.org>', $mail->getSubject());
        $this->assertStringContainsString('sam@example.org &rarr; <b>new@example.org</b>', $mail->getHtmlBody());
        $this->assertStringContainsString('A volunteer changed their account', $mail->getHtmlBody());
        $this->assertStringContainsString('User ID: <b>' . $this->sam->id . '</b>', $mail->getHtmlBody());
        $this->assertStringNotContainsString('Username: sam &rarr;', $mail->getHtmlBody());
    }

    public function test_changing_both_sends_one_email()
    {
        $this->edit(['name' => 'sammy', 'email' => 'new@example.org']);

        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('changed: sam <sam@example.org>', $this->sent()->first()->getSubject());
        $this->assertStringContainsString('sam &rarr; <b>sammy</b>', $this->sent()->first()->getHtmlBody());
    }

    public function test_an_admin_changing_it_says_who()
    {
        $this->actingAs(User::where('name', 'boss')->first())->post('/user/' . $this->sam->id . '/update', ['name' => 'sammy', 'email' => 'sam@example.org']);

        $this->assertCount(1, $this->sent());
        $this->assertSame('Username changed: sam <sam@example.org>', $this->sent()->first()->getSubject());
        $this->assertStringContainsString('An admin (boss)', $this->sent()->first()->getHtmlBody());
    }

    public function test_other_changes_stay_quiet()
    {
        $this->edit([]);
        $this->actingAs($this->sam)->post('/profile/edit', ['type' => 'data', 'burner_name' => 'Sammy', 'full_name' => 'Sam Example']);
        $this->sam->update(['password' => bcrypt('something-else')]);
        User::create(['name' => 'new', 'email' => 'n@example.org', 'password' => 'x']);

        $this->assertCount(0, $this->sent());
    }

    public function test_a_mail_problem_does_not_stop_the_change()
    {
        config(['app.debug' => false]);
        Mail::shouldReceive('send')->once()->andThrow(new \Exception('SMTP down'));

        $this->edit(['email' => 'new@example.org'])->assertRedirect('/profile');
        $this->assertSame('new@example.org', $this->sam->fresh()->email);
    }
}
