<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Alert;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LoginProtectionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        // The per-minute route limit is separate; without it these tests reach the limits checked here.
        $this->withoutMiddleware(ThrottleRequests::class);
        $settings = app(SettingsRepository::class);
        $settings->set('login_max_attempts', 3);
        $settings->set('login_lock_minutes', 15);

        $this->user = User::factory()->create(['email' => 'office@ckb.local', 'phone' => '012345678']);
        $this->user->assignRole(Role::DRIVER->value);
    }

    private function attempt(string $password, string $identifier = 'office@ckb.local', string $ip = '10.0.0.1', string $url = '/api/v1/login'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson($url, ['identifier' => $identifier, 'password' => $password]);
    }

    public function test_login_is_blocked_after_wrong_passwords_and_opens_again_later(): void
    {
        $this->attempt('wrong')->assertUnprocessable();
        $this->attempt('wrong')->assertUnprocessable();
        $this->attempt('wrong')->assertTooManyRequests()->assertJsonPath('code', 'LOGIN_BLOCKED')->assertHeader('Retry-After', '900');
        $this->attempt('password')->assertTooManyRequests();

        $this->travel(16)->minutes();
        $this->attempt('password')->assertOk();
    }

    public function test_email_phone_and_driver_login_share_one_limit(): void
    {
        $this->attempt('wrong');
        $this->attempt('wrong', '012345678');
        $this->attempt('wrong', url: '/api/v1/driver/login')->assertTooManyRequests();
        $this->attempt('password', url: '/api/v1/driver/login')->assertTooManyRequests();
    }

    public function test_correct_login_starts_the_count_again(): void
    {
        foreach (range(1, 3) as $ignored) {
            $this->attempt('wrong');
            $this->attempt('wrong')->assertUnprocessable();
            $this->attempt('password')->assertOk();
        }
    }

    public function test_attacker_does_not_block_the_real_user_at_another_address(): void
    {
        foreach (range(1, 4) as $ignored) {
            $this->attempt('wrong', ip: '10.9.9.9');
        }

        $this->attempt('password', ip: '10.9.9.9')->assertTooManyRequests();
        $this->attempt('password', ip: '10.0.0.1')->assertOk();
    }

    public function test_guessing_one_account_from_many_addresses_is_blocked(): void
    {
        foreach (range(1, 15) as $i) {
            $this->attempt('wrong', ip: "10.1.0.{$i}");
        }

        $this->attempt('password', ip: '10.2.0.1')->assertTooManyRequests();
    }

    public function test_trying_many_accounts_from_one_address_is_blocked(): void
    {
        foreach (range(1, 30) as $i) {
            $this->attempt('wrong', "guess{$i}@ckb.local");
        }

        $this->attempt('password')->assertTooManyRequests();
        $this->attempt('password', ip: '10.0.0.2')->assertOk();
        $this->assertStringContainsString('All logins from address 10.0.0.1', Alert::sole()->message);
    }

    public function test_unknown_accounts_get_the_same_answers_as_real_ones(): void
    {
        foreach (range(1, 4) as $ignored) {
            $real = $this->attempt('wrong');
            $unknown = $this->attempt('wrong', 'nobody@ckb.local', '10.0.0.5');
            $this->assertSame([$real->status(), $real->json()], [$unknown->status(), $unknown->json()]);
        }
    }

    public function test_admins_get_one_alert_per_hour_without_the_typed_text(): void
    {
        foreach (range(1, 2) as $ignored) {
            foreach (range(1, 3) as $alsoIgnored) {
                $this->attempt('secret-guess');
            }
            $this->travel(16)->minutes();
        }

        $alert = Alert::sole();
        $this->assertSame(Role::ADMIN->value, $alert->recipient_role);
        $this->assertStringContainsString('office@ckb.local', $alert->message);
        $this->assertStringNotContainsString('secret-guess', $alert->message);
    }

    public function test_new_password_from_an_admin_removes_the_block(): void
    {
        foreach (range(1, 3) as $ignored) {
            $this->attempt('wrong');
        }
        $admin = User::factory()->create();
        $admin->assignRole(Role::ADMIN->value);
        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/users/{$this->user->id}", ['password' => 'new-password-1'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        $this->attempt('new-password-1')->assertOk();
    }
}
