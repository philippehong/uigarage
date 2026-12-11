<?php

/**
 * UiGarageServer
 *
 * The UI Garage MCP server (spec 009, US4): four read-only tools that let
 * Claude, Cursor and other agents search real website pages and pull
 * sections, structured data and style guides. Pro only; see ProGate.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Identity     - name, version, instructions for the agent
 * 2. $tools       - search_pages, get_page, get_section, get_style_guide
 * ---------------------------------------------------------
 *
 * @see routes/ai.php - mounted at /mcp behind auth:api, throttle:mcp, flag:mcp
 * @see specs/009-pro-paywall/contracts/mcp-tools.md
 */

namespace App\Mcp\Servers;

use App\Mcp\Tools\GetPageTool;
use App\Mcp\Tools\GetSectionTool;
use App\Mcp\Tools\GetStyleGuideTool;
use App\Mcp\Tools\SearchPagesTool;
use Laravel\Mcp\Server;

class UiGarageServer extends Server
{
    // ──────────────────────────────────────────────
    // 1. Identity
    // ──────────────────────────────────────────────
    protected string $name = 'UI Garage';

    // 1.0.0: first release. Bump on any renamed or removed field.
    protected string $version = '1.0.0';

    protected string $instructions = <<<'MARKDOWN'
        UI Garage is a library of real website pages, split into sections
        (navbar, hero, pricing, footer...) and tagged by page type, industry,
        style and font. Every page was reviewed by a person before it went
        public.

        How to use it:
        1. search_pages finds pages by words and categories. Each result has a
           site slug, a page slug and its sections.
        2. get_page returns every section of one page with an HD image link,
           design tokens and text.
        3. get_section returns one section on one device with the full layout
           tree. Use it to rebuild that section in the user's own code.
        4. get_style_guide returns a site's measured fonts, colours and spacing
           as DESIGN.md, Tailwind, CSS or JSON.

        Image links work for 24 hours. Fetch them again after that.
        Screenshots belong to the websites shown: use them as reference, and
        never copy logos, photos or brand names into the user's product.
        MARKDOWN;

    // ──────────────────────────────────────────────
    // 2. $tools
    // ──────────────────────────────────────────────
    protected array $tools = [
        SearchPagesTool::class,
        GetPageTool::class,
        GetSectionTool::class,
        GetStyleGuideTool::class,
    ];
}
