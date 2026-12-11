<?php

/**
 * McpConnections
 *
 * The apps a person has connected to UI Garage over MCP, and how to cut
 * one off (spec 009, US4, FR-021). A connection is an OAuth client that
 * still holds a token for this person.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. forUser()    - one row per connected app, newest first
 * 2. disconnect() - revoke every access and refresh token of one app
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\Mcp\McpSetupController
 */

namespace App\Mcp\Support;

use App\Models\User;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;

class McpConnections
{
    // ──────────────────────────────────────────────
    // 1. forUser()
    // ──────────────────────────────────────────────
    // A token counts while it is not revoked: an expired access token can
    // still be refreshed for 30 days, so the app is still connected.
    /** @return list<array{client_id: string, name: string, connected_at: string|null}> */
    public static function forUser(User $user): array
    {
        return array_values(Token::query()
            ->where('user_id', $user->id)
            ->where('revoked', false)
            ->with('client')
            ->orderByDesc('created_at')
            ->get()
            ->unique('client_id')
            ->map(fn (Token $token) => [
                'client_id' => (string) $token->client_id,
                'name' => (string) ($token->client->name ?? 'Unknown app'),
                'connected_at' => $token->created_at?->toIso8601String(),
            ])
            ->all());
    }

    // ──────────────────────────────────────────────
    // 2. disconnect()
    // ──────────────────────────────────────────────
    // Refresh tokens go too, or the app would quietly sign back in.
    public static function disconnect(User $user, string $clientId): int
    {
        $tokenIds = Token::query()
            ->where('user_id', $user->id)
            ->where('client_id', $clientId)
            ->where('revoked', false)
            ->pluck('id');

        RefreshToken::query()->whereIn('access_token_id', $tokenIds)->update(['revoked' => true]);

        return Token::query()->whereIn('id', $tokenIds)->update(['revoked' => true]);
    }
}
