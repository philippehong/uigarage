<?php

/**
 * PageMetaException
 *
 * Thrown when the meta or OG image script crashes, prints no JSON, or the
 * image copy cannot be stored. A page with no OG image, or an image that
 * cannot be read, is not an error: the fetchers return false or null.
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
class PageMetaException extends RuntimeException {}
