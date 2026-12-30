<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_registering_with_the_invite_code_ends_on_the_event_page()
    {
        $this->withoutVite();
        config(['mail.default' => 'array', 'mail.driver' => 'array', 'app.register_invite' => 'test-code']);

        foreach(['admin', 'volunteer'] as $role)
        {
            Role::firstOrCreate(['name' => $role]);
        }

        $event = new Event();
        $event->forceFill(['name' => 'Test', 'start_date' => Carbon::now()->addDays(9)->toDateString(), 'end_date' => Carbon::now()->addDays(9)->toDateString()])->save();

        $this->post('/register', ['name' => 'samlee', 'email' => 'sam@example.org', 'invite' => 'test-code', 'password' => 'correct-horse', 'password_confirmation' => 'correct-horse'])->assertRedirect('/profile/data/edit');

        // A mistake doesn't use up the redirect
        $this->post('/profile/edit', ['type' => 'data', 'full_name' => ''])->assertSessionHasErrors('full_name');
        $this->post('/profile/edit', ['type' => 'data', 'full_name' => 'Sam Lee'])->assertRedirect('/event/' . $event->id);
        $this->get('/event/' . $event->id)->assertOk()->assertSee('Now pick a shift');
        $this->assertSame('Sam Lee', User::where('name', 'samlee')->first()->data->full_name);

        // Later edits go back to the profile as usual
        $this->post('/profile/edit', ['type' => 'data', 'full_name' => 'Sam B Lee'])->assertRedirect('/profile');
    }
}
