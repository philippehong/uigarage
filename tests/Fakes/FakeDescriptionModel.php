<?php

/**
 * FakeDescriptionModel
 *
 * Stands in for Claude in tests: returns a canned reply (or throws) and
 * remembers what it was sent, so tests never call the real API.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. isConfigured() - set per test
 * 2. complete()     - record the request, return the reply
 * ---------------------------------------------------------
 */

namespace Tests\Fakes;

use App\Exceptions\AnthropicApiException;
use App\Services\Descriptions\DescriptionModel;

class FakeDescriptionModel implements DescriptionModel
{
    /** @var list<array<string, mixed>> the decoded facts of each request */
    public array $requests = [];

    /** @param array<string, mixed> $reply */
    public function __construct(public array $reply = [], public bool $configured = true, public bool $fails = false) {}

    // ──────────────────────────────────────────────
    // 1. isConfigured()
    // ──────────────────────────────────────────────
    public function isConfigured(): bool
    {
        return $this->configured;
    }

    // ──────────────────────────────────────────────
    // 2. complete()
    // ──────────────────────────────────────────────
    public function complete(string $system, string $user, array $schema): array
    {
        /** @var array<string, mixed> $facts */
        $facts = json_decode($user, true);
        $this->requests[] = $facts;

        if ($this->fails) {
            throw new AnthropicApiException('Claude returned an error (529)');
        }

        return $this->reply;
    }
}
