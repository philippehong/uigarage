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
 * 4. public     - public page settings (page size, noindex threshold)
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
        'capture_timeout' => (int) env('STATION_CAPTURE_TIMEOUT', 3600),
        'work_dir' => storage_path('app/station'),
        'max_pages' => (int) env('STATION_MAX_PAGES', 8),
        'claim_timeout_minutes' => (int) env('STATION_CLAIM_TIMEOUT_MINUTES', 120),
        'max_master_kilobytes' => 204800,
    ],

    // ──────────────────────────────────────────────
    // 3. Publishing
    // ──────────────────────────────────────────────
    // Public crops are cut from the private master at publish time. The
    // watermark text is temporary until the logo SVG is redrawn.
    'publishing' => [
        'masters_disk' => 'masters',
        'public_disk' => env('PUBLIC_IMAGES_DISK', 'public'),
        'script' => resource_path('node/publish-images.mjs'),
        'node_binary' => env('NODE_BINARY', 'node'),
        'timeout' => 600,
        'watermark' => 'UI Garage',
        // Spec 004: images shown on the site are clean (no tiled pattern,
        // no corner badge). The brand goes in a footer strip that Copy to
        // AI and downloads add under the image (resources/js/lib/copy-to-ai.ts).
        'badge' => false,
        'sizes' => [
            'thumb' => ['width' => 480, 'pattern' => false],
            'large' => ['width' => 1440, 'pattern' => false],
        ],
        // Page tiles (spec 002): full-width bands of the page at 1x, so a
        // tall page loads progressively and every file stays far under the
        // WebP 16,383 px limit. The card is the top of the page at 4:3.
        'tile_height' => 3000,
        'card_width' => 640,
    ],

    // ──────────────────────────────────────────────
    // 4. Public pages
    // ──────────────────────────────────────────────
    // A list with fewer results than index_threshold is noindex, so search
    // engines never see thousands of thin pages (PRD section 9).
    'public' => [
        'per_page' => 24,
        'index_threshold' => 12,
    ],

];
