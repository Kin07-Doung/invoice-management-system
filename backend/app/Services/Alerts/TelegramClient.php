<?php

namespace App\Services\Alerts;

use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Thin wrapper around the Telegram Bot API sendMessage call. */
class TelegramClient
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function send(string $chatId, string $text, ?string $token = null): void
    {
        $token ??= $this->settings->telegramToken();
        if (! $token) {
            throw new RuntimeException('Telegram bot token is not configured.');
        }

        Http::timeout(10)->retry(2, 500)
            ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => mb_substr($text, 0, 4000),
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ])->throw();
    }
}
