<?php

/**
 * AnthropicApiException
 *
 * Thrown when a call to the Claude API fails (network, error status,
 * refusal or a reply that is not the JSON we asked for). Callers catch it
 * and leave the description empty, so the built TLDR keeps showing.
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
class AnthropicApiException extends RuntimeException {}
