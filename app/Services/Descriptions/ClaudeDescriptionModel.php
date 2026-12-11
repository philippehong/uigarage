<?php

/**
 * ClaudeDescriptionModel
 *
 * DescriptionModel backed by the Claude API through the official PHP SDK.
 * Structured outputs (outputConfig format json_schema) make the reply
 * valid JSON for our schema, so there is no text parsing to go wrong.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. isConfigured() - an API key is set in services.anthropic.key
 * 2. complete()     - one request, refusal and error handling
 * 3. client()       - SDK client with a 60 second timeout
 * ---------------------------------------------------------
 *
 * Config: config/services.php (anthropic.key, anthropic.description_model)
 */

namespace App\Services\Descriptions;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Messages\TextBlock;
use App\Exceptions\AnthropicApiException;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;

class ClaudeDescriptionModel implements DescriptionModel
{
    // ──────────────────────────────────────────────
    // 1. isConfigured()
    // ──────────────────────────────────────────────
    public function isConfigured(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    // ──────────────────────────────────────────────
    // 2. complete()
    // ──────────────────────────────────────────────
    // Effort "low": two short sentences need no long thinking, and low
    // effort keeps each website to a few cents.
    public function complete(string $system, string $user, array $schema): array
    {
        $model = (string) config('services.anthropic.description_model');

        try {
            $message = $this->client()->messages->create(
                model: $model,
                maxTokens: 16000,
                system: $system,
                messages: [['role' => 'user', 'content' => $user]],
                outputConfig: [
                    'effort' => 'low',
                    'format' => ['type' => 'json_schema', 'schema' => $schema],
                ],
            );
        } catch (APIStatusException $e) {
            // Never log the key: only the status and the model.
            Log::warning('Claude API returned an error', ['status' => $e->getCode(), 'model' => $model]);
            throw new AnthropicApiException("Claude returned an error ({$e->getCode()})", 0, $e);
        } catch (APIConnectionException $e) {
            Log::error('Claude API connection failed', ['model' => $model, 'error' => $e->getMessage()]);
            throw new AnthropicApiException('Connection to Claude failed', 0, $e);
        }

        // A refusal or a cut-off reply has no usable JSON.
        if ($message->stopReason !== 'end_turn') {
            throw new AnthropicApiException("Claude stopped early ({$message->stopReason})");
        }

        foreach ($message->content as $block) {
            if ($block instanceof TextBlock) {
                $data = json_decode($block->text, true);
                if (is_array($data)) {
                    /** @var array<string, mixed> $data */
                    return $data;
                }
            }
        }

        throw new AnthropicApiException('Claude replied without JSON');
    }

    // ──────────────────────────────────────────────
    // 3. client()
    // ──────────────────────────────────────────────
    // The SDK has no timeout argument of its own: the timeout lives on the
    // Guzzle client it sends through. It retries twice by itself.
    private function client(): Client
    {
        return new Client(
            apiKey: (string) config('services.anthropic.key'),
            requestOptions: [
                'transporter' => new GuzzleClient(['timeout' => 60.0]),
                'maxRetries' => 2,
            ],
        );
    }
}
