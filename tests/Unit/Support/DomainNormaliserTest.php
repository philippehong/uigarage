<?php

/**
 * DomainNormaliserTest
 *
 * What editors type versus the domain we store.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. test_it_cleans_common_inputs     - protocol, www, path, case, port
 * 2. test_it_keeps_real_subdomains
 * 3. test_it_flags_invalid_domains
 * ---------------------------------------------------------
 */

namespace Tests\Unit\Support;

use App\Support\DomainNormaliser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DomainNormaliserTest extends TestCase
{
    // ──────────────────────────────────────────────
    // 1. Common inputs
    // ──────────────────────────────────────────────
    /** @return array<string, array{string, string}> */
    public static function inputs(): array
    {
        return [
            'full url' => ['https://www.Linear.app/pricing?x=1', 'linear.app'],
            'bare' => ['linear.app', 'linear.app'],
            'bare with path' => ['stripe.com/pricing', 'stripe.com'],
            'spaces and port' => ['  http://Stripe.com:8080/  ', 'stripe.com'],
            'trailing dot' => ['notion.so.', 'notion.so'],
        ];
    }

    #[DataProvider('inputs')]
    public function test_it_cleans_common_inputs(string $input, string $expected): void
    {
        $this->assertSame($expected, DomainNormaliser::normalise($input));
    }

    // ──────────────────────────────────────────────
    // 2. Subdomains
    // ──────────────────────────────────────────────
    public function test_it_keeps_real_subdomains(): void
    {
        $this->assertSame('docs.stripe.com', DomainNormaliser::normalise('https://docs.stripe.com'));
    }

    // ──────────────────────────────────────────────
    // 3. Invalid
    // ──────────────────────────────────────────────
    public function test_it_flags_invalid_domains(): void
    {
        $this->assertTrue(DomainNormaliser::isValid('linear.app'));
        $this->assertFalse(DomainNormaliser::isValid('linear'));
        $this->assertFalse(DomainNormaliser::isValid('192.168.1.1'));
        $this->assertFalse(DomainNormaliser::isValid(''));
    }
}
