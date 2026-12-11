<?php

/**
 * HorizonServiceProvider
 *
 * Sets up the Horizon queue dashboard at /horizon and decides who may open it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. boot() - start Horizon (alert routing goes here later)
 * 2. gate() - only verified admins may open /horizon outside local
 * ---------------------------------------------------------
 *
 * @see config/horizon.php                    - queues and supervisors
 * @see tests/Feature/HorizonAccessTest.php   - who gets in
 */

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    // ──────────────────────────────────────────────
    // 1. boot()
    // ──────────────────────────────────────────────
    // TODO: route failure alerts (mail or Slack) once capture and tagging
    // jobs run on the queue.
    public function boot(): void
    {
        parent::boot();
    }

    // ──────────────────────────────────────────────
    // 2. gate()
    // ──────────────────────────────────────────────
    // Horizon shows job payloads and lets you retry or delete jobs, so it is
    // for admins only. Editors review pages in Filament but do not touch the
    // queue. Horizon skips this gate in the local environment.
    protected function gate(): void
    {
        Gate::define('viewHorizon', function (?User $user = null): bool {
            return $user !== null
                && $user->role === UserRole::Admin
                && $user->hasVerifiedEmail();
        });
    }
}
