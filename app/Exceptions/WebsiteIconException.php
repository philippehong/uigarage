<?php

/**
 * WebsiteIconException
 *
 * Thrown when the icon script crashes or its output cannot be stored. A
 * site that simply has no readable icon is not an error: the fetcher
 * returns false and the site shows a letter instead.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Class - a plain RuntimeException subtype
 * ---------------------------------------------------------
 */

namespace App\Exceptions;

use RuntimeException;

// ──────────────────────────────────────────────
// 1. Class
// ──────────────────────────────────────────────
class WebsiteIconException extends RuntimeException {}
