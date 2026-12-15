<?php

namespace App\Jobs;

use App\Services\Alerts\TelegramClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendTelegramMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(public string $chatId, public string $text) {}

    public function handle(TelegramClient $client): void
    {
        $client->send($this->chatId, $this->text);
    }
}
