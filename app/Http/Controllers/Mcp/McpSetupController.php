<?php

/**
 * McpSetupController
 *
 * /mcp-setup (spec 009, US4): the server address, how to add it to each
 * agent, and the apps already connected, each with Disconnect.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. show()       - setup page (locked note when not Pro)
 * 2. disconnect() - revoke one connected app
 * ---------------------------------------------------------
 *
 * @see App\Mcp\Support\McpConnections
 * @see resources/js/pages/mcp/setup.tsx
 */

namespace App\Http\Controllers\Mcp;

use App\Http\Controllers\Controller;
use App\Mcp\Support\McpConnections;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class McpSetupController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. show()
    // ──────────────────────────────────────────────
    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('mcp/setup', [
            'server_url' => url('/mcp'),
            'is_pro' => $user->isPro(),
            'connections' => McpConnections::forUser($user),
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. disconnect()
    // ──────────────────────────────────────────────
    // Only ever touches the signed-in person's own tokens, so a crafted
    // client id cannot reach anyone else's connection.
    public function disconnect(Request $request, string $client): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $revoked = McpConnections::disconnect($user, $client);

        Inertia::flash('toast', $revoked > 0
            ? ['type' => 'success', 'message' => 'Disconnected. That app can no longer read UI Garage.']
            : ['type' => 'error', 'message' => 'That app was already disconnected.']);

        return back();
    }
}
