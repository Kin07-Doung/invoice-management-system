<?php

namespace App\Services\Auth;

use App\Enums\Role;
use App\Models\User;
use App\Services\Alerts\AlertService;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Checks a password and blocks password guessing. Wrong passwords are counted three ways:
 *  - one account from one address: a person or script guessing one password (limit from Settings);
 *  - one account from all addresses: the same attack spread over many computers;
 *  - one address on all accounts: one common password tried on every account.
 *
 * The first limit is the lowest, so an attacker normally blocks only their own address and the real user
 * can still log in. Accounts that do not exist are treated the same, so an answer never shows which ones do.
 */
class LoginGuard
{
    private const COUNT_FOR_SECONDS = 3600;

    private const ACCOUNT_LIMIT_FACTOR = 5;

    private const ADDRESS_LIMIT_FACTOR = 10;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly AlertService $alerts,
    ) {}

    /** @throws HttpResponseException (429) while the account or address is blocked */
    public function passwordMatches(?User $user, string $identifier, string $password, string $ip): bool
    {
        $limits = $this->limits($user, $identifier, $ip);
        foreach (array_keys($limits) as $key) {
            $this->ensureNotBlocked($key);
        }

        // Count before checking, so many requests at the same moment cannot pass the limit together.
        $counts = [];
        foreach (array_keys($limits) as $key) {
            $counts[$key] = RateLimiter::hit($key, self::COUNT_FOR_SECONDS);
        }

        $matches = Hash::check($password, $user->password ?? $this->dummyHash()) && $user !== null;
        $ownKey = array_key_first($limits);
        if ($matches && $counts[$ownKey] <= $limits[$ownKey]) {
            RateLimiter::clear($ownKey);
            foreach (array_slice(array_keys($limits), 1) as $key) {
                RateLimiter::decrement($key, self::COUNT_FOR_SECONDS);
            }

            return true;
        }

        foreach ($limits as $key => $limit) {
            if ($counts[$key] >= $limit) {
                $this->block($key, $counts[$key], $user, $ip);
            }
        }
        $this->ensureNotBlocked($ownKey);

        return false;
    }

    /**
     * @return array<string, int> counter key => wrong passwords allowed; the strictest one first
     */
    private function limits(?User $user, string $identifier, string $ip): array
    {
        // The password is part of the key, so an admin who sets a new password also removes the block.
        $account = $user !== null
            ? 'user:'.$user->id.':'.substr(hash('sha256', $user->password), 0, 16)
            : 'unknown:'.hash('sha256', Str::lower($identifier));
        $max = $this->settings->loginMaxAttempts();

        return [
            "login:{$account}:{$ip}" => $max,
            "login:{$account}" => $max * self::ACCOUNT_LIMIT_FACTOR,
            "login:address:{$ip}" => $max * self::ADDRESS_LIMIT_FACTOR,
        ];
    }

    private function ensureNotBlocked(string $key): void
    {
        $seconds = (int) Cache::get("{$key}:blocked-until", 0) - now()->getTimestamp();
        if ($seconds <= 0) {
            return;
        }

        $minutes = (int) ceil($seconds / 60);
        throw new HttpResponseException(response()->json([
            'message' => "Too many wrong passwords. Please try again in {$minutes} minute(s), or ask an admin to set a new password.",
            'code' => 'LOGIN_BLOCKED',
        ], 429, ['Retry-After' => (string) $seconds]));
    }

    private function block(string $key, int $count, ?User $user, string $ip): void
    {
        $minutes = $this->settings->loginLockMinutes();
        $until = now()->addMinutes($minutes);
        Cache::put("{$key}:blocked-until", $until->getTimestamp(), $until);
        RateLimiter::clear($key);
        Log::warning('Login blocked after repeated wrong passwords.', ['user_id' => $user?->id, 'ip' => $ip, 'attempts' => $count]);

        $isAddress = str_starts_with($key, 'login:address:');
        if ($user === null && ! $isAddress) {
            return; // a guessed account name that does not exist: logged, but not worth an alert
        }

        $subject = $isAddress ? "All logins from address {$ip} were" : "Login for {$user->email} was";
        RateLimiter::attempt("{$key}:alert", 1, fn () => $this->alerts->raise(
            AlertService::LOGIN_BLOCKED,
            "{$subject} blocked for {$minutes} minute(s) after {$count} wrong passwords (last from {$ip}).",
            entity: $isAddress ? null : $user,
            roles: [Role::ADMIN],
        ), self::COUNT_FOR_SECONDS);
    }

    /** Unknown accounts take as long to check as real ones. */
    private function dummyHash(): string
    {
        return Cache::rememberForever('login:dummy-hash', fn (): string => Hash::make(Str::random(40)));
    }
}
