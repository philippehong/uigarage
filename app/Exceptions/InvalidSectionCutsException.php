<?php

/**
 * InvalidSectionCutsException
 *
 * Thrown when a set of cut lines sent from the review screen cannot be
 * saved (overlapping sections, a section that is too short, a page that
 * left review). The message is written for the editor and shown as is.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Class - a plain RuntimeException subtype
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\SectionCutService
 */

namespace App\Exceptions;

use RuntimeException;

// ──────────────────────────────────────────────
// 1. Class
// ──────────────────────────────────────────────
class InvalidSectionCutsException extends RuntimeException {}
