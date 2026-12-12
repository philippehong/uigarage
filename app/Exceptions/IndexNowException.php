<?php

/**
 * IndexNowException
 *
 * Thrown when the IndexNow endpoint refuses a ping or cannot be reached,
 * so PingIndexNowJob can retry (spec 011, US4).
 *
 * @see App\Jobs\PingIndexNowJob
 */

namespace App\Exceptions;

use RuntimeException;

class IndexNowException extends RuntimeException {}
