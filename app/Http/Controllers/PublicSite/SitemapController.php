<?php

/**
 * SitemapController
 *
 * Serves /sitemap.xml and /robots.txt (spec 006 T039). The sitemap lists
 * every indexable public URL; robots.txt points crawlers at it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. sitemap() - the XML, cached for an hour
 * 2. robots()  - allow public paths for all and named AI crawlers
 * 2b. llms()   - /llms.txt, cached for an hour
 * 3. indexNowKey() - the IndexNow key as plain text, 404 when off
 * ---------------------------------------------------------
 *
 * @see App\Services\PublicSite\SitemapUrls - which URLs are listed
 * @see resources/views/sitemap.blade.php   - the XML template
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Services\AiSearch\LlmsTxt;
use App\Services\PublicSite\SitemapUrls;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    // How long the sitemap is kept. Crawlers read it a few times a day,
    // and building it walks every public page.
    private const CACHE_SECONDS = 3600;

    // ──────────────────────────────────────────────
    // 1. sitemap()
    // ──────────────────────────────────────────────
    public function sitemap(SitemapUrls $urls): Response
    {
        $xml = Cache::remember('sitemap.xml', self::CACHE_SECONDS, fn (): string => view('sitemap', ['entries' => $urls->all()])->render());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    // ──────────────────────────────────────────────
    // 2. robots()
    // ──────────────────────────────────────────────
    // A route instead of public/robots.txt, because the sitemap line needs
    // the full address, which differs per environment (APP_URL). AI
    // crawlers are named on purpose (spec 011, FR-023): some hosts block
    // them by default, and being quoted in AI answers is the goal.
    public const AI_CRAWLERS = ['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot-Extended'];

    // Private or useless to a crawler: admin, account, saves, downloads.
    public const PRIVATE_PATHS = ['/admin', '/horizon', '/settings', '/saved', '/downloads', '/mcp', '/pro', '/login', '/register'];

    public function robots(): Response
    {
        $lines = ['User-agent: *'];
        foreach (self::AI_CRAWLERS as $bot) {
            $lines[] = "User-agent: {$bot}";
        }
        $lines[] = 'Allow: /';
        foreach (self::PRIVATE_PATHS as $path) {
            $lines[] = "Disallow: {$path}";
        }
        $lines = [...$lines, '', 'Sitemap: '.route('sitemap'), '# LLMs: '.route('llms')];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    // ──────────────────────────────────────────────
    // 2b. llms()
    // ──────────────────────────────────────────────
    // /llms.txt for AI answer engines, cached like the sitemap and
    // cleared with it when a page goes live (PublicUrlsChanged).
    public function llms(LlmsTxt $llms): Response
    {
        $text = Cache::remember('llms.txt', self::CACHE_SECONDS, fn (): string => $llms->build());

        return response($text, 200, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }

    // ──────────────────────────────────────────────
    // 3. indexNowKey()
    // ──────────────────────────────────────────────
    // IndexNow checks this file holds the key we send (spec 011).
    public function indexNowKey(): Response
    {
        $key = (string) config('uigarage.indexnow.key');
        abort_if($key === '', 404);

        return response($key, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
