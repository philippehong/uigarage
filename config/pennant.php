<?php

/**
 * Pennant configuration
 *
 * Release flags (.ai/rules/feature-flags.md). Answers are worked out by
 * each flag class on every request and never stored, so launching a flag
 * is a code change and nobody keeps an old "off" answer.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. default - the array store (per request, nothing saved)
 * 2. stores  - array only
 * ---------------------------------------------------------
 */

return [
    'default' => env('PENNANT_STORE', 'array'),

    'stores' => [
        'array' => [
            'driver' => 'array',
        ],
    ],
];
