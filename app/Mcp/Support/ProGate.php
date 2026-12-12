<?php

/**
 * ProGate
 *
 * The one check every MCP tool runs first (spec 009, US4, FR-019). Anyone
 * may connect, but only Pro members (staff included) get answers. Others
 * get a plain sentence with the pricing link, which their agent can pass
 * on, instead of an error.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. refuse() - null when the person may use the tools, else the answer
 * ---------------------------------------------------------
 *
 * @see App\Mcp\Tools\* - every tool calls refuse() before reading
 */

namespace App\Mcp\Support;

use App\Features\Mcp;
use App\Models\User;
use App\Support\Billing\ProPlans;
use App\Support\ReleaseFlags;
use Laravel\Mcp\Response;

class ProGate
{
    // ──────────────────────────────────────────────
    // 1. refuse()
    // ──────────────────────────────────────────────
    // The route already answers 404 when the flag is off; checking again
    // here keeps a tool safe if it is ever mounted somewhere else.
    public static function refuse(mixed $user): ?Response
    {
        if (! $user instanceof User) {
            return Response::error('Sign in to UI Garage to use these tools.');
        }

        if (! ReleaseFlags::active(Mcp::NAME, $user)) {
            return Response::error('UI Garage MCP is not available on this account yet.');
        }

        if (! $user->isPro()) {
            $prices = ProPlans::forDisplay();

            return Response::text("MCP needs UI Garage Pro: \${$prices['monthly']} a month or \${$prices['yearly']} a year. Everything on the website stays free. Get Pro at ".url('/pricing'));
        }

        return null;
    }
}
