<?php

/**
 * McpHttpTest
 *
 * The parts of MCP an agent and a person reach over HTTP (spec 009, US4):
 * the /mcp door, OAuth discovery, the Allow screen, and /mcp-setup with
 * Disconnect.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. setUp() and helpers - preview flags on, a connected app with tokens
 * 2. /mcp                 - 401 with a pointer to OAuth, 404 when flag off
 * 3. Discovery            - .well-known documents name this server, rate limit
 * 4. Allow screen         - app name, destination host, account, Pro note
 * 5. /mcp-setup           - page props, sign-in required, flag off
 * 6. Disconnect           - own tokens only, refresh tokens too
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Mcp;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;
use Laravel\Pennant\Feature;
use Tests\TestCase;

class McpHttpTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. setUp() and helpers
    // ──────────────────────────────────────────────
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['uigarage.preview_flags' => true]);
        Feature::flushCache();

        // Passport signs and checks tokens with these keys. They are
        // git-ignored, so a fresh clone or CI run makes them once.
        if (! file_exists(storage_path('oauth-private.key'))) {
            Artisan::call('passport:keys');
        }
    }

    private function turnFlagsOff(): void
    {
        config(['uigarage.preview_flags' => false]);
        Feature::flushCache();
    }

    private function claudeClient(): Client
    {
        return Client::factory()->asPublic()->create([
            'name' => 'Claude',
            'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
        ]);
    }

    // One access token plus its refresh token, as Passport stores them
    // after someone presses Allow.
    private function connect(User $user, Client $client): Token
    {
        $token = Token::query()->forceCreate([
            'id' => Str::random(80),
            'user_id' => $user->id,
            'client_id' => $client->getKey(),
            'scopes' => ['mcp:use'],
            'revoked' => false,
            'expires_at' => now()->addHour(),
        ]);
        DB::table('oauth_refresh_tokens')->insert([
            'id' => Str::random(80),
            'access_token_id' => $token->id,
            'revoked' => false,
            'expires_at' => now()->addDays(30),
        ]);

        return $token;
    }

    // ──────────────────────────────────────────────
    // 2. /mcp
    // ──────────────────────────────────────────────
    public function test_mcp_without_a_token_answers_401_pointing_to_oauth(): void
    {
        $response = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']);

        $response->assertUnauthorized();
        $this->assertStringContainsString('oauth-protected-resource', (string) $response->headers->get('WWW-Authenticate'));
    }

    public function test_mcp_answers_a_signed_in_agent(): void
    {
        Passport::actingAs(User::factory()->editor()->create(), ['mcp:use']);

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertOk()
            ->assertJsonFragment(['name' => 'search_pages'])
            ->assertJsonFragment(['name' => 'get_style_guide']);
    }

    public function test_mcp_is_404_when_the_flag_is_off(): void
    {
        $this->turnFlagsOff();
        Passport::actingAs(User::factory()->create(), ['mcp:use']);

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 3. Discovery
    // ──────────────────────────────────────────────
    public function test_discovery_documents_point_to_this_server(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource/mcp')
            ->assertOk()
            ->assertJsonFragment(['resource' => url('/mcp')]);

        $this->getJson('/.well-known/oauth-authorization-server/mcp')
            ->assertOk()
            ->assertJsonFragment(['authorization_endpoint' => route('passport.authorizations.authorize')]);
    }

    public function test_mcp_is_rate_limited_to_120_calls_a_minute(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route) => $route->uri() === 'mcp' && in_array('POST', $route->methods(), true));

        $this->assertContains('throttle:mcp', $route?->gatherMiddleware() ?? []);
        $limit = RateLimiter::limiter('mcp')?->__invoke(Request::create('/mcp', 'POST'));
        $this->assertSame(120, $limit instanceof Limit ? $limit->maxAttempts : null);
    }

    // ──────────────────────────────────────────────
    // 4. Allow screen
    // ──────────────────────────────────────────────
    public function test_the_allow_screen_names_the_app_the_destination_and_the_account(): void
    {
        $client = $this->claudeClient();
        $member = User::factory()->create(['email' => 'ana@example.test']);

        $this->actingAs($member)
            ->get('/oauth/authorize?'.http_build_query([
                'client_id' => $client->getKey(),
                'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
                'response_type' => 'code',
                'scope' => 'mcp:use',
                'state' => 'abc',
                'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', Str::random(64), true)), '+/', '-_'), '='),
                'code_challenge_method' => 'S256',
            ]))
            ->assertOk()
            ->assertSee('Claude')
            ->assertSee('claude.ai')
            ->assertSee('ana@example.test')
            ->assertSee('MCP is a Pro feature');
    }

    // ──────────────────────────────────────────────
    // 5. /mcp-setup
    // ──────────────────────────────────────────────
    public function test_setup_page_shows_the_address_and_connected_apps(): void
    {
        $member = User::factory()->editor()->create();
        $this->connect($member, $this->claudeClient());

        $this->actingAs($member)->get('/mcp-setup')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('mcp/setup')
                ->where('server_url', url('/mcp'))
                ->where('is_pro', true)
                ->has('connections', 1)
                ->where('connections.0.name', 'Claude'));
    }

    public function test_setup_page_needs_sign_in_and_the_flag(): void
    {
        $this->get('/mcp-setup')->assertRedirect('/login');

        $this->turnFlagsOff();
        $this->actingAs(User::factory()->create())->get('/mcp-setup')->assertNotFound();
    }

    // ──────────────────────────────────────────────
    // 6. Disconnect
    // ──────────────────────────────────────────────
    public function test_disconnect_revokes_only_my_tokens_for_that_app(): void
    {
        $client = $this->claudeClient();
        $me = User::factory()->create();
        $someoneElse = User::factory()->create();
        $mine = $this->connect($me, $client);
        $theirs = $this->connect($someoneElse, $client);

        $this->actingAs($me)->from('/mcp-setup')
            ->delete('/mcp-setup/connections/'.$client->getKey())
            ->assertRedirect('/mcp-setup');

        $this->assertTrue((bool) $mine->fresh()?->revoked);
        $this->assertFalse((bool) $theirs->fresh()?->revoked);
        $this->assertSame(1, DB::table('oauth_refresh_tokens')->where('access_token_id', $mine->id)->where('revoked', true)->count());
        $this->assertSame(0, DB::table('oauth_refresh_tokens')->where('access_token_id', $theirs->id)->where('revoked', true)->count());
    }
}
