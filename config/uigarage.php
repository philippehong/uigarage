<?php

/**
 * UI Garage settings
 *
 * Settings for the capture station, the station API and publishing.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. role       - which half of the app this machine runs
 * 2. station    - station client settings (Mac mini) and API claim rules
 * 3. publishing - disks, image sizes and the image script
 * 3b. autofill  - AI driver for industry, style and page type suggestions
 * 3c. type_check - AI section type check after capture (spec 008)
 * 4. public     - public page settings (page size, noindex threshold)
 * 5. preview_flags - open unreleased features to everyone outside production
 * ---------------------------------------------------------
 *
 * @see specs/001-first-real-slice/contracts/station-api.md
 */

return [

    // ──────────────────────────────────────────────
    // 1. Role
    // ──────────────────────────────────────────────
    // "server" runs the API, review and publishing. "station" runs only the
    // capture worker on the Mac mini. "both" is for local development.
    'role' => env('UIGARAGE_ROLE', 'both'),

    // ──────────────────────────────────────────────
    // 2. Station
    // ──────────────────────────────────────────────
    // server_url and token are only read on the station. The claim timeout
    // decides when a website stuck in "capturing" is handed out again,
    // because the station that took it probably crashed.
    'station' => [
        'server_url' => env('STATION_SERVER_URL'),
        'token' => env('STATION_TOKEN'),
        'capture_command' => env('STATION_CAPTURE_COMMAND', 'node station/capture.mjs'),
        // The station takes every page in a site's main navigation, up to
        // max_pages. 25 pages x 3 devices x about 45 s is about an hour, so
        // the capture timeout (110 min) stays under the claim timeout.
        'capture_timeout' => (int) env('STATION_CAPTURE_TIMEOUT', 6600),
        'work_dir' => storage_path('app/station'),
        'max_pages' => (int) env('STATION_MAX_PAGES', 25),
        'claim_timeout_minutes' => (int) env('STATION_CLAIM_TIMEOUT_MINUTES', 120),
        'max_master_kilobytes' => 204800,
        // The station's own AI driver: after each website it asks the
        // server for the AI steps (auto-fill, section type check), runs
        // them with Claude Code on this Mac and sends the answers back.
        // Separate from autofill.driver because the server, in Docker,
        // has no Claude Code. none, claude-cli or codex-cli.
        'ai_driver' => env('STATION_AI_DRIVER', 'none'),
    ],

    // ──────────────────────────────────────────────
    // 3. Publishing
    // ──────────────────────────────────────────────
    // Public crops are cut from the private master at publish time. Images
    // shown on the site carry no mark. Images people take away (Copy prompt,
    // download: the "large" size) get a footer bar below the picture.
    'publishing' => [
        'masters_disk' => 'masters',
        'public_disk' => env('PUBLIC_IMAGES_DISK', 'public'),
        'script' => resource_path('node/publish-images.mjs'),
        'icon_script' => resource_path('node/fetch-icon.mjs'),
        'meta_script' => resource_path('node/fetch-meta.mjs'),
        'og_image_script' => resource_path('node/fetch-og-image.mjs'),
        'overlaps_script' => resource_path('node/fix-overlaps.mjs'),
        'node_binary' => env('NODE_BINARY', 'node'),
        'timeout' => 600,
        'footer' => 'Found on UI Garage',
        'sizes' => [
            'thumb' => ['width' => 480, 'mark' => 'none'],
            'large' => ['width' => 1440, 'mark' => 'footer'],
        ],
        // Page tiles (spec 002): full-width bands of the page at 1x, so a
        // tall page loads progressively and every file stays far under the
        // AVIF 16,383 px limit. The card is the top of the page at 4:3.
        'tile_height' => 3000,
        'card_width' => 640,
    ],

    // ──────────────────────────────────────────────
    // 3b. Auto-fill
    // ──────────────────────────────────────────────
    // Suggests a website's industries and styles, and page types the rules
    // could not guess (spec 006). Runs the AI through a command line tool
    // signed in to a subscription, so it costs no API money: "claude-cli"
    // (Claude Code) or "codex-cli" (OpenAI Codex). "none" keeps only the
    // free rules: description from meta tags, page types from addresses.
    'autofill' => [
        'driver' => env('UIGARAGE_AUTOFILL_DRIVER', 'none'),
        'claude_binary' => env('CLAUDE_BINARY', 'claude'),
        'claude_model' => env('UIGARAGE_AUTOFILL_CLAUDE_MODEL', 'sonnet'),
        'codex_binary' => env('CODEX_BINARY', 'codex'),
        // Under the job's 85 s and the queue's 90 s retry_after, so a slow
        // answer is cut off rather than started twice.
        'timeout' => (int) env('UIGARAGE_AUTOFILL_TIMEOUT', 75),
    ],

    // ──────────────────────────────────────────────
    // 3c. AI type check (spec 008)
    // ──────────────────────────────────────────────
    // After each capture, the autofill driver's AI checks section types
    // with the editor's closest past fixes as examples. On by default when
    // that driver is set; false turns it off without touching auto-fill.
    'type_check' => [
        'enabled' => (bool) env('UIGARAGE_TYPE_CHECK', true),
    ],

    // ──────────────────────────────────────────────
    // 4. Public pages
    // ──────────────────────────────────────────────
    // A list with fewer results than index_threshold is noindex, so search
    // engines never see thousands of thin pages (PRD section 9).
    'public' => [
        'per_page' => 24,
        'index_threshold' => 12,
        // Industry, style and section type landing pages (spec 011) are
        // worth indexing sooner: a niche with 3 good pages still ranks.
        'landing_index_threshold' => 3,
    ],

    // ──────────────────────────────────────────────
    // 4b. IndexNow (spec 011, US4)
    // ──────────────────────────────────────────────
    // Bing, Yandex and others re-crawl a page within minutes when we tell
    // them it changed. Empty key = off (local, tests, CI). The key is any
    // 8-128 letters and digits; /indexnow-key.txt serves it as proof.
    'indexnow' => [
        'key' => env('INDEXNOW_KEY'),
        'endpoint' => env('INDEXNOW_ENDPOINT', 'https://api.indexnow.org/indexnow'),
    ],

    // ──────────────────────────────────────────────
    // 5. Preview flags (spec 009)
    // ──────────────────────────────────────────────
    // Flags that opt in (Pro billing, saves, MCP) are on for every visitor
    // and member when this is true, so checkout can be tested with a normal
    // account. Staff are already Pro and would never see Checkout. Off in
    // production by default, and off in tests (phpunit.xml) so tests see
    // what production sees unless they turn it on.
    'preview_flags' => (bool) env('UIGARAGE_PREVIEW_FLAGS', env('APP_ENV', 'production') !== 'production'),

];
