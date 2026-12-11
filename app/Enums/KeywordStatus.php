<?php

/**
 * KeywordStatus
 *
 * Approved keywords are public. Pending ones were suggested by the AI and
 * wait for an editor, so the public list stays clean.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Cases - approved, pending
 * ---------------------------------------------------------
 */

namespace App\Enums;

enum KeywordStatus: string
{
    // ──────────────────────────────────────────────
    // 1. Cases
    // ──────────────────────────────────────────────
    case Approved = 'approved';
    case Pending = 'pending';
}
