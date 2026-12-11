<?php

/**
 * GetPageTool (MCP "get_page")
 *
 * One public page with every visible section: type, name, description,
 * a signed HD image link, design tokens and text (spec 009, US4).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. schema() - site, page
 * 2. handle() - Pro check, lookup, page detail
 * ---------------------------------------------------------
 *
 * @see App\Mcp\Support\McpCatalog::pageDetail()
 */

namespace App\Mcp\Tools;

use App\Mcp\Support\McpCatalog;
use App\Mcp\Support\ProGate;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_page')]
#[Description('Get one UI Garage page with all its sections: type, name, description, a 24-hour HD image link, design tokens and text. Pass the site and page slugs from search_pages.')]
#[IsReadOnly]
#[IsIdempotent]
class GetPageTool extends Tool
{
    // ──────────────────────────────────────────────
    // 1. schema()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'site' => $schema->string()->description('Site slug, e.g. "stripe".')->required(),
            'page' => $schema->string()->description('Page slug, e.g. "pricing".')->required(),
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
            'site' => ['required', 'string', 'max:100'],
            'page' => ['required', 'string', 'max:200'],
        ]);

        $website = McpCatalog::website($input['site']);
        $page = $website ? McpCatalog::page($website, $input['page']) : null;

        if ($page === null) {
            return Response::error("Not found: {$input['site']}/{$input['page']}. Use search_pages to find slugs.");
        }

        return Response::json(McpCatalog::pageDetail($page));
    }
}
