<?php

/**
 * SearchPagesTool (MCP "search_pages")
 *
 * Finds public pages by words and categories, the same way /pages does
 * (spec 009, US4). Reuses BrowseFilters, so MCP and the site always agree
 * on what matches.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. schema() - query, page_type, industry, style, font, limit
 * 2. handle() - Pro check, filters, newest first, page summaries
 * ---------------------------------------------------------
 *
 * @see App\Services\PublicSite\BrowseFilters
 * @see specs/009-pro-paywall/contracts/mcp-tools.md
 */

namespace App\Mcp\Tools;

use App\Mcp\Support\McpCatalog;
use App\Mcp\Support\ProGate;
use App\Models\Page;
use App\Services\PublicSite\BrowseFilters;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request as HttpRequest;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search_pages')]
#[Description('Search real website pages on UI Garage by words (headings, copy, site names) and categories. Returns each page with its site and page slugs, links, a card image and the list of its sections. Use get_page or get_section next.')]
#[IsReadOnly]
#[IsIdempotent]
class SearchPagesTool extends Tool
{
    private const DEFAULT_LIMIT = 10;

    // ──────────────────────────────────────────────
    // 1. schema()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Words to find, e.g. "pricing toggle" or "stripe". Optional.'),
            'page_type' => $schema->string()->description('Page type slug, e.g. "pricing", "home", "about".'),
            'industry' => $schema->string()->description('Industry slug, e.g. "fintech" or "ai-coding".'),
            'style' => $schema->string()->description('Style slug, e.g. "minimal" or "bold".'),
            'font' => $schema->string()->description('Font slug, e.g. "inter".'),
            'limit' => $schema->integer()->description('How many pages, 1 to 20. Default 10.'),
        ];
    }

    // ──────────────────────────────────────────────
    // 2. handle()
    // ──────────────────────────────────────────────
    public function handle(Request $request): Response
    {
        if ($refusal = ProGate::refuse($request->user())) {
            return $refusal;
        }

        $input = $request->validate([
            'query' => ['nullable', 'string', 'max:200'],
            'page_type' => ['nullable', 'string', 'max:100'],
            'industry' => ['nullable', 'string', 'max:100'],
            'style' => ['nullable', 'string', 'max:100'],
            'font' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        // BrowseFilters reads the same query keys as /pages.
        $filters = BrowseFilters::fromQuery(HttpRequest::create('/pages', 'GET', array_filter([
            'q' => $input['query'] ?? null,
            'type' => $input['page_type'] ?? null,
            'industry' => $input['industry'] ?? null,
            'style' => $input['style'] ?? null,
            'font' => $input['font'] ?? null,
        ])));

        $pages = $filters->apply($filters->baseQuery())
            ->with(['website.industry', 'pageType', 'sections.sectionType'])
            ->orderByDesc('pages.published_at')
            ->orderByDesc('pages.id')
            ->limit((int) ($input['limit'] ?? self::DEFAULT_LIMIT))
            ->get();

        if ($pages->isEmpty()) {
            return Response::text('No pages match. Try fewer words or drop a category.');
        }

        return Response::json([
            'count' => $pages->count(),
            'pages' => $pages->map(fn (Page $page) => McpCatalog::pageSummary($page))->values()->all(),
        ]);
    }
}
