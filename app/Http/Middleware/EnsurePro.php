<?php

/**
 * EnsurePro (alias `pro`)
 *
 * Route middleware for what Pro pays for (style guide downloads, style
 * card copies). Answers 403 for visitors and free accounts.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - 403 unless User::isPro()
 * ---------------------------------------------------------
 *
 * @see App\Models\User::isPro() - the one Pro check
 */

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePro
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPro(), 403);

        return $next($request);
    }
}
