<?php

/**
 * PassportServiceProvider
 *
 * Configures the OAuth server that lets Claude, Cursor and other MCP
 * clients sign in to UI Garage (spec 009, US4). Passport itself is
 * registered by package discovery; this provider holds our policy.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. register() - turn off the device grant before Passport boots
 * 2. boot()     - token lifetimes, the MCP scope, the Allow screen
 * 3. destination() - the host the sign-in code is sent to
 * ---------------------------------------------------------
 *
 * @see resources/views/mcp/authorize.blade.php - the Allow screen
 * @see routes/ai.php - the MCP endpoint and OAuth discovery routes
 */

namespace App\Providers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;

class PassportServiceProvider extends ServiceProvider
{
    // ──────────────────────────────────────────────
    // 1. register()
    // ──────────────────────────────────────────────
    // Only the authorization code grant is used. The device grant would add
    // a second consent screen we never designed. Passport reads this flag in
    // its own boot(), which runs before ours, so it must be set here.
    public function register(): void
    {
        Passport::$deviceCodeGrantEnabled = false;
    }

    // ──────────────────────────────────────────────
    // 2. boot()
    // ──────────────────────────────────────────────
    // Access tokens last one hour, so a leaked one is useful for an hour at
    // most; clients refresh them on their own. Refresh tokens last 30 days
    // and rotate on use, so an idle connection still reconnects quietly.
    // A client that asks for no scope gets mcp:use, the read access the
    // Allow screen describes.
    public function boot(): void
    {
        Passport::tokensExpireIn(now()->addHour());
        Passport::refreshTokensExpireIn(now()->addDays(30));
        Passport::tokensCan([Registrar::OAUTH_SCOPE => 'Read UI Garage pages, sections and style guides']);
        Passport::defaultScopes([Registrar::OAUTH_SCOPE]);

        Passport::authorizationView(function (array $parameters): HttpResponse {
            /** @var Client $client */
            $client = $parameters['client'];
            /** @var Request $request */
            $request = $parameters['request'];
            $user = $parameters['user'];
            $state = $request->query('state');

            return response()->view('mcp.authorize', [
                // The name is the client's own claim; the destination host
                // is where the code really goes, so both are shown.
                'clientName' => (string) $client->name,
                'destination' => self::destination($request, $client),
                'email' => $user instanceof User ? $user->email : null,
                'isPro' => $user instanceof User && $user->isPro(),
                'authToken' => (string) $parameters['authToken'],
                'state' => is_string($state) ? $state : null,
                'clientId' => (string) $client->getKey(),
            ]);
        });
    }

    // ──────────────────────────────────────────────
    // 3. destination()
    // ──────────────────────────────────────────────
    // The request may leave redirect_uri out; the server then uses the
    // client's single registered address. A private scheme such as
    // cursor://callback has no host, so the whole address is shown.
    private static function destination(Request $request, Client $client): string
    {
        $requested = $request->query('redirect_uri');
        $registered = $client->getAttribute('redirect_uris');
        $registered = is_array($registered) ? array_values(array_filter($registered, 'is_string')) : [];
        $target = is_string($requested) ? $requested : (count($registered) === 1 ? $registered[0] : '');
        $host = parse_url($target, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : $target;
    }
}
