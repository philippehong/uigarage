<?php

/**
 * AutofillException
 *
 * Thrown when the AI command line tool (Claude Code or Codex) fails, times
 * out or answers with something that is not the JSON we asked for. The
 * auto-fill then keeps the free rule-based results and fills nothing else.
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
class AutofillException extends RuntimeException {}
