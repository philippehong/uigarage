<?php

/**
 * McpImageLinks
 *
 * Signed image links for MCP answers (spec 009, US4, FR-020). Each link
 * works for 24 hours and names a section or page by id, never a storage
 * path, so the files can move without breaking anything an agent
 * already holds. Section links serve the clean HD file (US5).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. TTL_HOURS  - how long a link works
 * 2. section()  - one section on one device
 * 3. pageCard() - the 4:3 card of a page
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\Mcp\McpImageController - serves the links
 */

namespace App\Mcp\Support;

use App\Enums\Device;
use App\Models\Page;
use App\Models\Section;
use Illuminate\Support\Facades\URL;

class McpImageLinks
{
    // ──────────────────────────────────────────────
    // 1. TTL_HOURS
    // ──────────────────────────────────────────────
    public const TTL_HOURS = 24;

    // ──────────────────────────────────────────────
    // 2. section()
    // ──────────────────────────────────────────────
    // Null when the section was not cut on that device. The link serves
    // the clean HD file (no footer), made on first request.
    public static function section(Section $section, Device $device): ?string
    {
        if ($section->box($device) === null) {
            return null;
        }

        return URL::temporarySignedRoute('mcp.images.section', now()->addHours(self::TTL_HOURS), [
            'section' => $section->id,
            'device' => $device->value,
        ]);
    }

    // ──────────────────────────────────────────────
    // 3. pageCard()
    // ──────────────────────────────────────────────
    public static function pageCard(Page $page): ?string
    {
        if (self::cardPath($page) === null) {
            return null;
        }

        return URL::temporarySignedRoute('mcp.images.page', now()->addHours(self::TTL_HOURS), ['page' => $page->id]);
    }

    // The first device that has a card, desktop first.
    public static function cardPath(Page $page): ?string
    {
        foreach (Device::cases() as $device) {
            $card = $page->imagesFor($device)['card'] ?? null;

            if (is_string($card) && $card !== '') {
                return $card;
            }
        }

        return null;
    }
}
