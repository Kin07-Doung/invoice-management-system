<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class IdleTimeoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->withHeader('Referer', 'http://localhost:5173/');
        app(SettingsRepository::class)->set('session_timeout_minutes', 60);
    }

    private function login(): void
    {
        $user = User::factory()->create(['email' => 'office@ckb.local']);
        $user->assignRole(Role::ADMIN->value);
        $this->submitLogin();
    }

    private function submitLogin(): void
    {
        Auth::shouldUse('web'); // earlier requests in the same test leave sanctum as the default guard
        $this->postJson('/api/v1/login', ['identifier' => 'office@ckb.local', 'password' => 'password'])
            ->assertOk()->assertHeader('X-Session-Timeout', '60');
    }

    private function getMe(int $idleSeconds)
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson('/api/v1/me', ['X-Idle-Seconds' => (string) $idleSeconds]);
    }

    public function test_session_ends_after_the_configured_time_and_user_can_log_in_again(): void
    {
        $this->login();

        $this->travel(59)->minutes();
        $this->getMe(59 * 60)->assertOk();
        $this->travel(1)->minutes();
        $this->getMe(60 * 60)->assertUnauthorized()->assertJsonPath('code', 'SESSION_EXPIRED');
        $this->getMe(0)->assertUnauthorized();

        $this->submitLogin();
        $this->getMe(0)->assertOk();
    }

    public function test_background_requests_do_not_keep_an_idle_session_alive(): void
    {
        $this->login();

        foreach ([20, 40] as $minutes) {
            $this->travel(20)->minutes();
            $this->getMe($minutes * 60)->assertOk();
        }
        $this->travel(20)->minutes();
        $this->getMe(60 * 60)->assertUnauthorized();
    }

    public function test_activity_extends_the_session(): void
    {
        $this->login();

        $this->travel(50)->minutes();
        $this->getMe(0)->assertOk();
        $this->travel(50)->minutes();
        $this->getMe(50 * 60)->assertOk();
    }

    public function test_driver_tokens_are_not_affected(): void
    {
        $driver = User::factory()->create();
        $driver->assignRole(Role::DRIVER->value);
        $this->withToken($driver->createToken('driver-app')->plainTextToken);

        $this->travel(5)->hours();
        $this->getMe(5 * 3600)->assertOk();
    }

    public function test_only_a_time_within_the_allowed_range_is_saved(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::ADMIN->value);
        $this->actingAs($admin, 'sanctum');

        $this->putJson('/api/v1/settings', ['values' => ['session_timeout_minutes' => 120]])
            ->assertOk()->assertJsonPath('data.values.session_timeout_minutes', 120);
        foreach ([0, 481, null, 'abc'] as $invalid) {
            $this->putJson('/api/v1/settings', ['values' => ['session_timeout_minutes' => $invalid]])->assertUnprocessable();
        }
    }
}
