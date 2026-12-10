<?php

/**
 * StationWorkCommand
 *
 * `php artisan station:work` runs on the Mac mini. It asks the server for a
 * website, captures it, sends the results, and repeats. `--once` handles
 * a single website, for testing by hand.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle()  - role and config checks, then the loop
 * ---------------------------------------------------------
 *
 * @see App\Services\StationClient\StationWorker - one cycle
 */

namespace App\Console\Commands;

use App\Exceptions\StationApiException;
use App\Services\StationClient\StationWorker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;

#[Signature('station:work {--once : Handle one website and stop} {--sleep=60 : Seconds to wait when there is no work}')]
#[Description('Pull websites from the server, capture them and send the results (Mac mini station)')]
class StationWorkCommand extends Command
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    // The server must never run this by mistake, so the role is checked
    // first. Network errors pause the loop instead of killing it, because
    // a home connection drops now and then.
    public function handle(StationWorker $worker): int
    {
        if (config('uigarage.role') === 'server') {
            $this->error('This machine runs as the server (UIGARAGE_ROLE=server). The station worker runs on the Mac mini.');

            return self::FAILURE;
        }

        if (! config('uigarage.station.server_url') || ! config('uigarage.station.token')) {
            $this->error('Set STATION_SERVER_URL and STATION_TOKEN in .env first.');

            return self::FAILURE;
        }

        do {
            try {
                $didWork = $worker->runOnce();
                $this->info($didWork ? 'Website done.' : 'No work right now.');
            } catch (StationApiException $e) {
                $this->warn($e->getMessage());
                $didWork = false;
            }

            if ($this->option('once')) {
                break;
            }

            if (! $didWork) {
                Sleep::for((int) $this->option('sleep'))->seconds();
            }
        } while (true);

        return self::SUCCESS;
    }
}
