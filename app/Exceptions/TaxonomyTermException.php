<?php

/**
 * TaxonomyTermException
 *
 * Thrown when a category value cannot be deleted (the station needs it,
 * a group still has values in it, or a replacement is missing). The
 * message is written for editors and is safe to show in the admin.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Class - a plain RuntimeException subtype
 * ---------------------------------------------------------
 *
 * @see App\Services\Taxonomy\TermDeleter
 */

namespace App\Exceptions;

use RuntimeException;

// ──────────────────────────────────────────────
// 1. Class
// ──────────────────────────────────────────────
class TaxonomyTermException extends RuntimeException {}
