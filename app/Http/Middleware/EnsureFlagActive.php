<?php

/**
 * EnsureFlagActive (alias `flag`)
 *
 * Route middleware for release flags: `flag:style-guides`. Answers 404
 * when the flag is off, never a redirect, so an unreleased page looks
 * like it does not exist.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - 404 unless the flag is on for the current user
 * ---------------------------------------------------------
 *
 * @see App\Support\ReleaseFlags
 */

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\ReleaseFlags;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFlagActive
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    public function handle(Request $request, Closure $next, string $flag): Response
    {
        $user = $request->user();
        abort_unless(ReleaseFlags::active($flag, $user instanceof User ? $user : null), 404);

        return $next($request);
    }
}
