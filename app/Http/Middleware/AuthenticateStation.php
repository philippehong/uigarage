<?php

/**
 * AuthenticateStation
 *
 * Signs in a capture station from its bearer token on every station API
 * call. Unknown or revoked tokens get 401 and nothing else runs.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - read token, find station, record last seen, share it
 * 2. station() - helper for controllers to read the signed-in station
 * ---------------------------------------------------------
 *
 * @see App\Models\Station::findByToken() - the lookup
 * @see routes/api.php                    - routes using alias "auth.station"
 */

namespace App\Http\Middleware;

use App\Models\Station;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateStation
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $station = $token ? Station::findByToken($token) : null;

        if ($station === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // last_seen_at lets the admin spot a station that went quiet. We
        // update it without touching updated_at, so it stays cheap.
        $station->forceFill(['last_seen_at' => now()])->saveQuietly();

        $request->attributes->set('station', $station);

        return $next($request);
    }

    // ──────────────────────────────────────────────
    // 2. station()
    // ──────────────────────────────────────────────
    public static function station(Request $request): Station
    {
        $station = $request->attributes->get('station');

        abort_unless($station instanceof Station, 401);

        return $station;
    }
}
