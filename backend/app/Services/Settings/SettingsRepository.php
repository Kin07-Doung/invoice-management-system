<?php

namespace App\Services\Settings;

use App\Enums\DeliveryType;
use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;

/**
 * Typed access to the `settings` table with in-memory caching per request.
 * Every business rule default from brief §13 lives in DEFAULTS and is overridable in Settings.
 */
class SettingsRepository
{
    public const DEFAULTS = [
        'cutoff_time.F' => '15:00',
        'cutoff_time.C' => '15:00',
        'cutoff_time.N' => '15:00',
        'allow_normal_on_chill' => false,
        'default_max_stops' => 20,
        'invoice_return_alert_time' => '18:00',
        'failed_attempt_alert_threshold' => 3,
        'plan_auto_run' => true,
        'working_days' => [1, 2, 3, 4, 5, 6], // ISO weekdays, Mon–Sat
        'depot_lat' => 11.5564,             // Phnom Penh default (change to CKB warehouse)
        'depot_lng' => 104.9282,
        'telegram_bot_token' => null,       // stored encrypted
        'telegram_enabled' => false,
        'session_timeout_minutes' => 120,
        'login_max_attempts' => 5,
        'login_lock_minutes' => 15,
    ];

    /** Allowed [min, max] of whole-number settings. The session timeout's upper limit matches SESSION_LIFETIME. */
    public const INTEGER_RANGES = [
        'session_timeout_minutes' => [5, 480],
        'login_max_attempts' => [3, 20],
        'login_lock_minutes' => [1, 1440],
    ];

    /** Keys that are stored encrypted and never returned in plain text by the API. */
    public const SECRET_KEYS = ['telegram_bot_token'];

    public const DESCRIPTIONS = [
        'cutoff_time.F' => 'Cut-off time for Frozen (HH:MM, Phnom Penh)',
        'cutoff_time.C' => 'Cut-off time for Chill (HH:MM)',
        'cutoff_time.N' => 'Cut-off time for Normal (HH:MM)',
        'allow_normal_on_chill' => 'Allow Normal goods on Chill trucks when space is available',
        'default_max_stops' => 'Default max stops per trip',
        'invoice_return_alert_time' => 'Alert if signed invoice copy not returned by (HH:MM)',
        'failed_attempt_alert_threshold' => 'Alert when a job has failed this many times',
        'plan_auto_run' => 'Plan trips automatically at each cut-off',
        'working_days' => 'Working weekdays (1=Mon … 7=Sun)',
        'depot_lat' => 'Warehouse latitude (route start)',
        'depot_lng' => 'Warehouse longitude (route start)',
        'telegram_bot_token' => 'Telegram bot token',
        'telegram_enabled' => 'Send alerts to Telegram',
        'session_timeout_minutes' => 'Office users must log in again after this long without activity',
        'login_max_attempts' => 'Wrong passwords allowed before login is blocked',
        'login_lock_minutes' => 'How long login stays blocked',
    ];

    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();
        if (array_key_exists($key, $all) && $all[$key] !== null) {
            return $all[$key];
        }

        return $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public function set(string $key, mixed $value, ?int $userId = null): void
    {
        if (in_array($key, self::SECRET_KEYS, true) && $value !== null && $value !== '') {
            $value = Crypt::encryptString((string) $value);
        }
        Setting::updateOrCreate(['key' => $key], [
            'value' => $value,
            'description' => self::DESCRIPTIONS[$key] ?? null,
            'updated_by' => $userId,
        ]);
        $this->flush();
    }

    public function secret(string $key): ?string
    {
        $raw = $this->all()[$key] ?? null;
        if (! $raw) {
            return null;
        }
        try {
            return Crypt::decryptString($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed> stored values merged over defaults */
    public function all(): array
    {
        if ($this->cache === null) {
            $this->cache = self::DEFAULTS;
            foreach (Setting::query()->get(['key', 'value']) as $s) {
                $this->cache[$s->key] = $s->value;
            }
        }

        return $this->cache;
    }

    /** Values for the Settings page (secrets masked); internal keys such as column layouts are left out. */
    public function publicValues(): array
    {
        $all = array_intersect_key($this->all(), self::DEFAULTS);
        foreach (self::SECRET_KEYS as $k) {
            $all[$k] = empty($all[$k]) ? null : '********';
        }

        return $all;
    }

    public function flush(): void
    {
        $this->cache = null;
    }

    // ---- typed getters -------------------------------------------------------

    public function cutoffTime(DeliveryType $type): string
    {
        return (string) $this->get('cutoff_time.'.$type->value);
    }

    public function allowNormalOnChill(): bool
    {
        return (bool) $this->get('allow_normal_on_chill');
    }

    public function defaultMaxStops(): int
    {
        return (int) $this->get('default_max_stops');
    }

    /** @return list<int> */
    public function workingDays(): array
    {
        return array_map('intval', (array) $this->get('working_days'));
    }

    public function failedAttemptThreshold(): int
    {
        return (int) $this->get('failed_attempt_alert_threshold');
    }

    public function invoiceReturnAlertTime(): string
    {
        return (string) $this->get('invoice_return_alert_time');
    }

    public function sessionTimeoutMinutes(): int
    {
        return (int) $this->get('session_timeout_minutes');
    }

    public function loginMaxAttempts(): int
    {
        return (int) $this->get('login_max_attempts');
    }

    public function loginLockMinutes(): int
    {
        return (int) $this->get('login_lock_minutes');
    }

    /** @return array{0: float, 1: float} */
    public function depot(): array
    {
        return [(float) $this->get('depot_lat'), (float) $this->get('depot_lng')];
    }

    public function telegramToken(): ?string
    {
        return $this->secret('telegram_bot_token') ?: (config('services.telegram.bot_token') ?: null);
    }

    public function telegramEnabled(): bool
    {
        return (bool) $this->get('telegram_enabled') && $this->telegramToken() !== null;
    }
}
