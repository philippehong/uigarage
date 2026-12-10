<?php

/**
 * HorizonQueuesTest
 *
 * Fails the build when a job is sent to a queue that no Horizon supervisor
 * listens to. That bug left approved pages unpublished: PublishPageJob used
 * the `publish` queue while Horizon only read `default`.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. test_every_named_queue_has_a_horizon_supervisor()
 * 2. namedQueues() - queue names passed to onQueue() under app/
 * ---------------------------------------------------------
 *
 * @see config/horizon.php
 */

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class HorizonQueuesTest extends TestCase
{
    // ──────────────────────────────────────────────
    // 1. Every named queue is listened to
    // ──────────────────────────────────────────────
    public function test_every_named_queue_has_a_horizon_supervisor(): void
    {
        $listened = collect(config('horizon.defaults'))
            ->flatMap(fn (array $supervisor): array => (array) $supervisor['queue'])
            ->all();

        $named = $this->namedQueues();
        $this->assertContains('publish', $named, 'The scan should find PublishPageJob\'s queue.');

        foreach ($named as $queue) {
            $this->assertContains($queue, $listened, "No Horizon supervisor listens to the `{$queue}` queue.");
        }
    }

    // ──────────────────────────────────────────────
    // 2. namedQueues()
    // ──────────────────────────────────────────────
    // Reads the source instead of a list, so a new onQueue('x') is caught
    // without anyone remembering to update this test.
    /**
     * @return list<string>
     */
    private function namedQueues(): array
    {
        $queues = [];

        foreach (File::allFiles(app_path()) as $file) {
            preg_match_all("/onQueue\\(\\s*'([^']+)'\\s*\\)/", $file->getContents(), $matches);
            array_push($queues, ...$matches[1]);
        }

        return array_values(array_unique($queues));
    }
}
