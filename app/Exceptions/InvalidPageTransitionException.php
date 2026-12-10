<?php

/**
 * InvalidPageTransitionException
 *
 * Thrown when someone tries to move a page to a status it cannot reach from
 * where it is (approving a published page, rejecting a failed one).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Class - a plain RuntimeException subtype
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\PageReviewService
 */

namespace App\Exceptions;

use RuntimeException;

// ──────────────────────────────────────────────
// 1. Class
// ──────────────────────────────────────────────
class InvalidPageTransitionException extends RuntimeException {}
