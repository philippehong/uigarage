<?php

/**
 * StationApiException
 *
 * Thrown by the station client when the server cannot be reached or answers
 * with an error, so the worker can log it with context and stop cleanly.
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
class StationApiException extends RuntimeException {}
