<?php

namespace App\Services\Alerts;

use App\Enums\Role;
use App\Jobs\SendTelegramMessage;
use App\Models\Alert;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use Illuminate\Database\Eloquent\Model;

/**
 * Raises in-app alerts (alerts table) and fans them out to Telegram when enabled.
 *
 * One alert row is stored per recipient role / user so each audience can read & resolve its own copy.
 */
class AlertService
{
    // Alert types (brief §10)
    public const UPLOAD_ISSUES = 'UPLOAD_ISSUES';

    public const CUSTOMER_MISSING_ZONE = 'CUSTOMER_MISSING_ZONE';

    public const JOBS_UNASSIGNED = 'JOBS_UNASSIGNED';

    public const TRIP_APPROVED = 'TRIP_APPROVED';

    public const STOP_FAILED = 'STOP_FAILED';

    public const JOB_FAILED_REPEATEDLY = 'JOB_FAILED_REPEATEDLY';

    public const INVOICE_NOT_RETURNED = 'INVOICE_NOT_RETURNED';

    public const CASH_DIFFERENCE = 'CASH_DIFFERENCE';

    public const TEMPERATURE_RETURN = 'TEMPERATURE_RETURN';

    public const LOGIN_BLOCKED = 'LOGIN_BLOCKED';

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * @param  list<Role>  $roles
     * @param  list<int>  $userIds
     * @param  list<string>  $extraTelegramChatIds  e.g. a driver's chat id
     * @return list<Alert>
     */
    public function raise(
        string $type,
        string $message,
        ?Model $entity = null,
        array $roles = [],
        array $userIds = [],
        array $extraTelegramChatIds = [],
    ): array {
        $telegram = $this->settings->telegramEnabled();
        $via = $telegram ? ['app', 'telegram'] : ['app'];
        $base = [
            'type' => $type,
            'message' => $message,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity?->getKey(),
            'sent_via' => $via,
            'sent_at' => now(),
        ];

        $alerts = [];
        foreach ($roles as $role) {
            $alerts[] = Alert::create($base + ['recipient_role' => $role->value]);
        }
        foreach (array_unique($userIds) as $uid) {
            $alerts[] = Alert::create($base + ['recipient_user_id' => $uid]);
        }

        if ($telegram) {
            $chatIds = $extraTelegramChatIds;
            if ($roles) {
                $chatIds = array_merge($chatIds, User::role(array_map(fn (Role $r) => $r->value, $roles))
                    ->where('active', true)->whereNotNull('telegram_chat_id')->pluck('telegram_chat_id')->all());
            }
            if ($userIds) {
                $chatIds = array_merge($chatIds, User::whereIn('id', $userIds)->whereNotNull('telegram_chat_id')->pluck('telegram_chat_id')->all());
            }
            foreach (array_unique(array_filter($chatIds)) as $chatId) {
                SendTelegramMessage::dispatch((string) $chatId, $message)->afterCommit();
            }
        }

        return $alerts;
    }
}
