<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

use App\Helpers;
use App\Models\User;
use App\Models\UserData;

/**
 * The public-name label comes from DISPLAY_NAME_LABEL (config('app.display_name_label')),
 * and an empty name falls back to the username.
 *
 * These tests build models by hand instead of using factory(), which was removed in Laravel 8.
 */
class DisplayNameLabelTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $name, ?string $displayName): User
    {
        $user = new User();
        $user->forceFill([
            'name' => $name,
            'email' => $name . '@example.org',
            'password' => bcrypt('secret-password'),
            'reset_token' => '',
        ])->save();

        $user->data()->create(['burner_name' => $displayName]);

        return $user->fresh();
    }

    public function test_profile_page_uses_the_configured_label()
    {
        config(['app.display_name_label' => 'Weebu Name']);
        $user = $this->makeUser('labeltester', 'Sparkle');

        $response = $this->actingAs($user)->get('/profile');

        $response->assertOk();
        $response->assertSee('Weebu Name');
        $response->assertDontSee('Burner Name');
        $response->assertSee('Sparkle');
    }

    public function test_an_empty_display_name_falls_back_to_the_username()
    {
        $blank = new User(['name' => 'blankname']);
        $blank->setRelation('data', new UserData(['burner_name' => '   ']));

        $missing = new User(['name' => 'nodata']);
        $missing->setRelation('data', null);

        $this->assertSame('blankname', Helpers::displayName($blank));
        $this->assertSame('nodata', Helpers::displayName($missing));
    }
}
