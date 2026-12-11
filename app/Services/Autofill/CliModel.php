<?php

/**
 * CliModel
 *
 * Asks an AI through a command line tool signed in to Philippe's
 * subscription, so auto-fill costs no API money (spec 006). Two drivers:
 * "claude-cli" (Claude Code, `claude -p` with a JSON schema) and
 * "codex-cli" (OpenAI Codex, `codex exec` with an output schema). "none"
 * turns the AI off. Same shape as DescriptionModel: system prompt, user
 * text and JSON schema in, decoded JSON out.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. isConfigured() - false when the driver is "none" or unknown
 *    withDriver()   - a copy that uses another driver (the station's own)
 * 2. complete()     - pick the driver, run it, return the JSON
 * 3. claude()       - claude -p --output-format json --json-schema
 * 4. codex()        - codex exec --output-schema --output-last-message
 * 5. decode()       - text to array, or AutofillException
 * ---------------------------------------------------------
 *
 * @see App\Services\Autofill\WebsiteAutofill - the only caller
 * @see config/uigarage.php "autofill"
 */

namespace App\Services\Autofill;

use App\Exceptions\AutofillException;
use Illuminate\Support\Facades\Process;

class CliModel
{
    private const DRIVERS = ['claude-cli', 'codex-cli'];

    // Set by withDriver(). The station uses its own driver setting
    // (STATION_AI_DRIVER), so the server can keep the AI off while the
    // station, which has Claude Code installed, runs it.
    private ?string $driverOverride = null;

    // ──────────────────────────────────────────────
    // 1. isConfigured()
    // ──────────────────────────────────────────────
    public function isConfigured(): bool
    {
        return in_array($this->driver(), self::DRIVERS, true);
    }

    public function driver(): string
    {
        return $this->driverOverride ?? (string) config('uigarage.autofill.driver', 'none');
    }

    // Example: app(CliModel::class)->withDriver('claude-cli')->isConfigured() is true.
    public function withDriver(string $driver): static
    {
        $copy = clone $this;
        $copy->driverOverride = $driver;

        return $copy;
    }

    // ──────────────────────────────────────────────
    // 2. complete()
    // ──────────────────────────────────────────────
    /**
     * @param  array<string, mixed>  $schema  JSON schema the reply must match
     * @return array<string, mixed>
     *
     * @throws AutofillException
     */
    public function complete(string $system, string $user, array $schema): array
    {
        return match ($this->driver()) {
            'claude-cli' => $this->claude($system, $user, $schema),
            'codex-cli' => $this->codex($system, $user, $schema),
            default => throw new AutofillException('Auto-fill AI is off (UIGARAGE_AUTOFILL_DRIVER=none).'),
        };
    }

    // ──────────────────────────────────────────────
    // 3. claude()
    // ──────────────────────────────────────────────
    // No tools: the model only reads the facts we send. With --json-schema
    // the reply's "structured_output" holds the checked JSON; older builds
    // put it in "result" as text, so both are read.
    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function claude(string $system, string $user, array $schema): array
    {
        $result = Process::path(base_path())
            ->timeout((int) config('uigarage.autofill.timeout', 75))
            ->input($user)
            ->run([
                (string) config('uigarage.autofill.claude_binary'),
                '-p',
                '--output-format', 'json',
                '--json-schema', (string) json_encode($schema),
                '--system-prompt', $system,
                '--model', (string) config('uigarage.autofill.claude_model'),
                '--tools', '',
            ]);

        if ($result->failed()) {
            throw new AutofillException('claude failed: '.mb_substr($result->errorOutput() ?: $result->output(), 0, 500));
        }

        $envelope = json_decode($result->output(), true);

        if (! is_array($envelope) || ($envelope['is_error'] ?? false) === true) {
            throw new AutofillException('claude answered with an error or no JSON.');
        }

        if (is_array($envelope['structured_output'] ?? null)) {
            return $envelope['structured_output'];
        }

        return $this->decode((string) ($envelope['result'] ?? ''));
    }

    // ──────────────────────────────────────────────
    // 4. codex()
    // ──────────────────────────────────────────────
    // Codex reads the schema from a file and writes its last message to
    // another, which is cleaner than parsing its progress output.
    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function codex(string $system, string $user, array $schema): array
    {
        $schemaFile = tempnam(sys_get_temp_dir(), 'ug-schema-').'.json';
        $answerFile = tempnam(sys_get_temp_dir(), 'ug-answer-').'.txt';
        file_put_contents($schemaFile, (string) json_encode($schema));

        try {
            $result = Process::path(base_path())
                ->timeout((int) config('uigarage.autofill.timeout', 75))
                ->input($system."\n\n".$user)
                ->run([
                    (string) config('uigarage.autofill.codex_binary'),
                    'exec',
                    '--skip-git-repo-check',
                    '--sandbox', 'read-only',
                    '--output-schema', $schemaFile,
                    '--output-last-message', $answerFile,
                    '-',
                ]);

            if ($result->failed()) {
                throw new AutofillException('codex failed: '.mb_substr($result->errorOutput() ?: $result->output(), 0, 500));
            }

            $answer = is_file($answerFile) ? (string) file_get_contents($answerFile) : '';

            return $this->decode($answer !== '' ? $answer : $result->output());
        } finally {
            @unlink($schemaFile);
            @unlink($answerFile);
        }
    }

    // ──────────────────────────────────────────────
    // 5. decode()
    // ──────────────────────────────────────────────
    // A model sometimes wraps JSON in a ```json fence; that is removed.
    /** @return array<string, mixed> */
    private function decode(string $text): array
    {
        $clean = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($text)));
        $decoded = json_decode($clean, true);

        if (! is_array($decoded)) {
            throw new AutofillException('The AI answer is not JSON.');
        }

        return $decoded;
    }
}
