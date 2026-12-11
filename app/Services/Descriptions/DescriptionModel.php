<?php

/**
 * DescriptionModel
 *
 * The one thing DescriptionWriter needs from an AI model: send a system
 * prompt, the facts and a JSON schema, get the decoded JSON back. An
 * interface, so tests swap in a fake and never call the real API.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. isConfigured() - false when no API key is set
 * 2. complete()     - one request, decoded JSON back
 * ---------------------------------------------------------
 *
 * @see App\Services\Descriptions\ClaudeDescriptionModel - the real one
 */

namespace App\Services\Descriptions;

use App\Exceptions\AnthropicApiException;

interface DescriptionModel
{
    // ──────────────────────────────────────────────
    // 1. isConfigured()
    // ──────────────────────────────────────────────
    public function isConfigured(): bool;

    // ──────────────────────────────────────────────
    // 2. complete()
    // ──────────────────────────────────────────────
    /**
     * @param  array<string, mixed>  $schema  JSON schema the reply must match
     * @return array<string, mixed>
     *
     * @throws AnthropicApiException
     */
    public function complete(string $system, string $user, array $schema): array;
}
