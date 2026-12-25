<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use App\Services\Ai\AiJsonClient;
use App\Services\Ai\ClaudeJsonClient;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AiJsonClient::class, fn () => new ClaudeJsonClient(
            config('services.anthropic.key'),
            (string) config('services.anthropic.model'),
        ));
    }

    public function boot(): void
    {
        // Admins implicitly hold every permission (spatie checks go through the Gate).
        Gate::before(function (User $user, string $ability) {
            return $user->hasRole(Role::ADMIN->value) ? true : null;
        });
    }
}
