<?php

namespace App\Services\Ai;

use Anthropic\Client;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Claude (Anthropic) implementation of the AI helper, using the official PHP SDK.
 * Configured in config/services.php → anthropic (IDMS_ANTHROPIC_API_KEY, IDMS_ANTHROPIC_MODEL; own names so a system-wide ANTHROPIC_API_KEY never overrides .env).
 */
class ClaudeJsonClient implements AiJsonClient
{
    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model,
    ) {}

    public function isAvailable(): bool
    {
        return filled($this->apiKey) && class_exists(Client::class);
    }

    public function askJson(string $instructions, string $question, array $schema): array
    {
        if (! $this->isAvailable()) {
            throw new AiUnavailableException('The AI helper is not set up.');
        }

        try {
            $client = new Client(apiKey: $this->apiKey, requestOptions: [
                'transporter' => new GuzzleClient(['timeout' => 120.0]),
            ]);

            $message = $client->beta->messages->create(
                model: $this->model,
                maxTokens: 16000,
                system: $instructions,
                messages: [['role' => 'user', 'content' => $question]],
                outputConfig: [
                    'effort' => 'low',
                    'format' => ['type' => 'json_schema', 'schema' => $schema],
                ],
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (Throwable $e) {
            Log::warning('AI helper request failed', ['error' => $e->getMessage()]);
            throw new AiUnavailableException('The AI helper could not be reached.', previous: $e);
        }

        if ($message->stopReason !== 'end_turn') {
            Log::warning('AI helper gave no usable answer', ['stop_reason' => $message->stopReason]);
            throw new AiUnavailableException('The AI helper did not give a usable answer.');
        }

        foreach (array_reverse($message->content) as $block) {
            if ($block->type === 'text') {
                $data = json_decode($block->text, true);
                if (is_array($data)) {
                    return $data;
                }
            }
        }

        throw new AiUnavailableException('The AI helper did not give a usable answer.');
    }
}
