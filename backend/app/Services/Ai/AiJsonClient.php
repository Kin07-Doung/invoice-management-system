<?php

namespace App\Services\Ai;

/** Asks an AI model a question and gets back JSON that follows the given schema. */
interface AiJsonClient
{
    /** Whether the AI helper is set up (API key present and the client library installed). */
    public function isAvailable(): bool;

    /**
     * @param  array<string, mixed>  $schema  JSON Schema the answer must follow
     * @return array<string, mixed>
     *
     * @throws AiUnavailableException when the AI cannot answer
     */
    public function askJson(string $instructions, string $question, array $schema): array;
}
