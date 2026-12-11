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
 * 5. test_it_sends_the_site_icon_before_finishing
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
            'ui.test/api/station/next' => Http::response(['website' => ['id' => 7, 'domain' => 'linear.app', 'name' => 'Linear'], 'pages' => [['id' => 1, 'url' => 'https://linear.app/', 'path' => '/']]]),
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
    // 5. Site icon
    // ──────────────────────────────────────────────
    // Spec 004: the icon goes up after the pages and before finish. A
    // refused icon must not stop the website from finishing.
    public function test_it_sends_the_site_icon_before_finishing(): void
    {
        // Arrange
        $icon = tempnam(sys_get_temp_dir(), 'icon').'.png';
        file_put_contents($icon, 'png-bytes');
        Http::fake([
            'ui.test/api/station/next' => Http::response(['website' => ['id' => 7, 'domain' => 'linear.app', 'name' => 'Linear'], 'pages' => []]),
            'ui.test/api/station/websites/7/icon' => Http::response(['message' => 'bad icon'], 422),
            'ui.test/api/station/*' => Http::response(['ok' => true]),
        ]);
        Process::fake(['*' => Process::result(output: (string) json_encode(['pages' => [], 'icon' => $icon]))]);

        // Act
        $this->artisan('station:work --once')->assertSuccessful();

        // Assert
        $urls = collect(Http::recorded())->map(fn ($pair) => $pair[0]->url())->all();
        $this->assertSame([
            'https://ui.test/api/station/next',
            'https://ui.test/api/station/websites/7/icon',
            'https://ui.test/api/station/websites/7/finish',
        ], $urls);
        @unlink($icon);
    }
}
