<?php

/**
 * CaptureRunnerException
 *
 * Thrown when the capture script crashes or prints something that is not
 * the JSON the contract promises.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Class - a plain RuntimeException subtype
 * ---------------------------------------------------------
 *
 * @see specs/001-first-real-slice/contracts/station-capture-runner.md
 */

namespace App\Exceptions;

use RuntimeException;

// ──────────────────────────────────────────────
// 1. Class
// ──────────────────────────────────────────────
class CaptureRunnerException extends RuntimeException {}
