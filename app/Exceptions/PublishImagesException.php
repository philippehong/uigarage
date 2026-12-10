<?php

/**
 * PublishImagesException
 *
 * Thrown when the public images of a page cannot be built or stored. The
 * publish job catches it, keeps the page approved and saves the reason.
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
class PublishImagesException extends RuntimeException {}
