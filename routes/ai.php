<?php

/**
 * MCP routes (spec 009, US4)
 *
 * The UI Garage MCP server, its OAuth discovery documents and the signed
 * image links its answers carry. Loaded by laravel/mcp's service provider.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. /mcp           - the server, for OAuth tokens only
 * 2. oauthRoutes()  - discovery + dynamic client registration
 * 3. /mcp/images/*  - signed 24-hour image links
 * ---------------------------------------------------------
 *
 * Middleware order matters: auth:api resolves the token owner, throttle
 * counts every request (even refused ones), then the flag answers 404
 * for accounts it is off for.
 */

use App\Http\Controllers\Mcp\McpImageController;
use App\Mcp\Servers\UiGarageServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

// ──────────────────────────────────────────────
// 1. /mcp
// ──────────────────────────────────────────────
Mcp::web('/mcp', UiGarageServer::class)
    ->middleware(['auth:api', 'throttle:mcp', 'flag:mcp'])
    ->name('mcp.server');

// ──────────────────────────────────────────────
// 2. oauthRoutes()
// ──────────────────────────────────────────────
// Lets Claude, ChatGPT and Cursor add UI Garage from a pasted URL: the
// 401 from /mcp points them to these documents, then to Passport.
Mcp::oauthRoutes();

// ──────────────────────────────────────────────
// 3. /mcp/images/*
// ──────────────────────────────────────────────
// No session: an agent fetches these links on its own. The signature is
// the permission, and it expires after 24 hours.
Route::middleware(['signed', 'throttle:mcp-images'])->prefix('mcp/images')->name('mcp.images.')->group(function () {
    Route::get('sections/{section}/{device}', [McpImageController::class, 'section'])->whereNumber('section')->name('section');
    Route::get('pages/{page}', [McpImageController::class, 'page'])->whereNumber('page')->name('page');
});
