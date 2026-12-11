<?php

/**
 * StationWorkerTest
 *
 * The Mac mini side: with a faked server and a faked capture script, the
 * worker sends the right calls in the right order.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. test_it_sends_masters_results_and_failures_then_finishes
 * 2. test_a_crashed_script_fails_every_page
 * 3. test_no_work_sends_nothing_else
 * 4. test_the_command_refuses_to_run_on_the_server
 * 5. AI steps - asked with the station's own driver, answers posted back
 * ---------------------------------------------------------
 */

namespace Tests\Feature\StationClient;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class StationWorkerTest extends TestCase
{
    private string $master;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'uigarage.role' => 'station',
            'uigarage.station.server_url' => 'https://ui.test',
            'uigarage.station.token' => 'ugs_test',
            // Off unless a test turns it on: a local .env may set it.
            'uigarage.station.ai_driver' => 'none',
        ]);

        $this->master = tempnam(sys_get_temp_dir(), 'master').'.png';
        file_put_contents($this->master, 'png-bytes');
    }

    // ──────────────────────────────────────────────
    // 1. Happy path
    // ──────────────────────────────────────────────
    public function test_it_sends_masters_results_and_failures_then_finishes(): void
    {
        // Arrange - one claimable website, a script that returns one good
        // page and one blocked page
        Http::fake([
            'ui.test/api/station/next' => Http::response(['website' => ['id' => 7, 'domain' => 'linear.app', 'name' => 'Linear'], 'pages' => [['id' => 1, 'url' => 'https://linear.app/', 'path' => '/']], 'lessons' => ['version' => 1, 'type_by_heading' => [], 'skip_headings' => ['join us at sessions']], 'only_listed' => true, 'skip_paths' => ['/pricing']]),
            'ui.test/api/station/websites/7/pages' => Http::sequence()->push(['id' => 1])->push(['id' => 2], 201),
            'ui.test/api/station/*' => Http::response(['ok' => true]),
        ]);
        Process::fake(['*' => Process::result(output: (string) json_encode(['pages' => [
            ['url' => 'https://linear.app/', 'status' => 'ok', 'masters' => ['desktop' => ['path' => $this->master, 'css_width' => 1440, 'density' => 2]], 'result' => ['sections' => [['position' => 1]]]],
            ['url' => 'https://linear.app/careers', 'status' => 'failed', 'failure' => ['step' => 'capture', 'reason' => 'blocked', 'message' => 'HTTP 403']],
        ]]))]);

        // Act
        $this->artisan('station:work --once')->assertSuccessful();

        // Assert - the calls, in order, with the token
        $urls = collect(Http::recorded())->map(fn ($pair) => $pair[0]->url())->all();
        $this->assertSame([
            'https://ui.test/api/station/next',
            'https://ui.test/api/station/websites/7/pages',
            'https://ui.test/api/station/pages/1/masters/desktop',
            'https://ui.test/api/station/pages/1/result',
            'https://ui.test/api/station/websites/7/pages',
            'https://ui.test/api/station/pages/2/failure',
            'https://ui.test/api/station/websites/7/finish',
        ], $urls);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer ugs_test'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'pages/2/failure') && $request['reason'] === 'blocked');
        Process::assertRan(fn ($process) => str_contains((string) $process->input, '"domain":"linear.app"'));
        // The lessons from the server reach the capture script.
        Process::assertRan(fn ($process) => str_contains((string) $process->input, '"skip_headings":["join us at sessions"]'));
        Process::assertRan(fn ($process) => str_contains((string) $process->input, '"only_listed":true'));
        Process::assertRan(fn ($process) => str_contains((string) $process->input, '"skip_paths":["\\/pricing"]'));
    }

    // ──────────────────────────────────────────────
    // 2. Script crash
    // ──────────────────────────────────────────────
    public function test_a_crashed_script_fails_every_page(): void
    {
        Http::fake([
            'ui.test/api/station/next' => Http::response(['website' => ['id' => 7, 'domain' => 'linear.app', 'name' => 'Linear'], 'pages' => [['id' => 1, 'url' => 'https://linear.app/', 'path' => '/']]]),
            'ui.test/api/station/*' => Http::response(['ok' => true]),
        ]);
        Process::fake(['*' => Process::result(errorOutput: 'Chromium crashed', exitCode: 1)]);

        $this->artisan('station:work --once')->assertSuccessful();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'pages/1/failure') && str_contains((string) $request['message'], 'Chromium crashed'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'websites/7/finish'));
    }

    // ──────────────────────────────────────────────
    // 3. No work
    // ──────────────────────────────────────────────
    public function test_no_work_sends_nothing_else(): void
    {
        Http::fake(['ui.test/api/station/next' => Http::response(null, 204)]);
        Process::fake();

        $this->artisan('station:work --once')->expectsOutput('No work right now.')->assertSuccessful();

        Http::assertSentCount(1);
        Process::assertNothingRan();
    }

    // ──────────────────────────────────────────────
    // 4. Role guard
    // ──────────────────────────────────────────────
    public function test_the_command_refuses_to_run_on_the_server(): void
    {
        config(['uigarage.role' => 'server']);
        Http::fake();

        $this->artisan('station:work --once')->assertFailed();

        Http::assertNothingSent();
    }

    // ──────────────────────────────────────────────
    // 5. AI steps
    // ──────────────────────────────────────────────
    // Website 7 finished with one page; the server has two AI questions.
    private function fakeFinishedWebsite(): void
    {
        Http::fake([
            'ui.test/api/station/next' => Http::response(['website' => ['id' => 7, 'domain' => 'linear.app', 'name' => 'Linear'], 'pages' => [['id' => 1, 'url' => 'https://linear.app/', 'path' => '/']]]),
            'ui.test/api/station/websites/7/pages' => Http::response(['id' => 1]),
            'ui.test/api/station/websites/7/ai-tasks' => Http::response(['tasks' => [
                ['kind' => 'autofill', 'id' => 7, 'system' => 'Tag websites', 'user' => '{"website":"Linear"}', 'schema' => ['type' => 'object']],
                ['kind' => 'type_check', 'id' => 1, 'system' => 'Check types', 'user' => '{"sections":[]}', 'schema' => ['type' => 'object']],
            ]]),
            'ui.test/api/station/*' => Http::response(['ok' => true]),
        ]);
    }

    private function captureOutput(): string
    {
        return (string) json_encode(['pages' => [
            ['url' => 'https://linear.app/', 'status' => 'ok', 'masters' => ['desktop' => ['path' => $this->master, 'css_width' => 1440, 'density' => 2]], 'result' => ['sections' => [['position' => 1]]]],
        ]]);
    }

    public function test_with_an_ai_driver_it_answers_the_servers_questions_after_finishing(): void
    {
        // Arrange - Claude Code on this Mac, the server's own driver off
        config(['uigarage.station.ai_driver' => 'claude-cli', 'uigarage.autofill.driver' => 'none']);
        $this->fakeFinishedWebsite();
        Process::fake([
            '*capture.mjs*' => Process::result($this->captureOutput()),
            '*claude*' => Process::result((string) json_encode(['type' => 'result', 'is_error' => false, 'structured_output' => ['ok' => true]])),
        ]);

        // Act
        $this->artisan('station:work --once')->assertSuccessful();

        // Assert - finish first, then the questions, then both answers
        $urls = collect(Http::recorded())->map(fn ($pair) => $pair[0]->url())->values()->all();
        $this->assertSame([
            'https://ui.test/api/station/websites/7/finish',
            'https://ui.test/api/station/websites/7/ai-tasks',
            'https://ui.test/api/station/websites/7/autofill-answer',
            'https://ui.test/api/station/pages/1/type-check-answer',
        ], array_slice($urls, -4));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'pages/1/type-check-answer')
            && $request['driver'] === 'claude-cli' && $request['answer'] === ['ok' => true]);
        Process::assertRan(fn ($process) => str_contains(implode(' ', (array) $process->command), 'Check types'));
    }

    public function test_a_failed_ai_question_is_skipped_and_the_rest_still_answered(): void
    {
        config(['uigarage.station.ai_driver' => 'claude-cli']);
        $this->fakeFinishedWebsite();
        Process::fake([
            '*capture.mjs*' => Process::result($this->captureOutput()),
            '*Tag websites*' => Process::result('', 'not signed in', 1),
            '*claude*' => Process::result((string) json_encode(['type' => 'result', 'is_error' => false, 'structured_output' => ['sections' => []]])),
        ]);

        $this->artisan('station:work --once')->assertSuccessful();

        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), 'autofill-answer'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'pages/1/type-check-answer'));
    }

    public function test_without_an_ai_driver_it_never_asks_for_ai_steps(): void
    {
        config(['uigarage.station.ai_driver' => 'none']);
        $this->fakeFinishedWebsite();
        Process::fake(['*' => Process::result($this->captureOutput())]);

        $this->artisan('station:work --once')->assertSuccessful();

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'ai-tasks'));
    }
}
