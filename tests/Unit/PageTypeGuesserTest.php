<?php

/**
 * PageTypeGuesserTest
 *
 * The free page type rules (spec 006): the address first, then the
 * page's own title, OG title and h1.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Address  - home variants, pricing, legal, comparison
 * 2. Text     - first title part only, whole words
 * 3. Order    - the address wins over the title
 * ---------------------------------------------------------
 */

namespace Tests\Unit;

use App\Support\PageTypeGuesser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageTypeGuesserTest extends TestCase
{
    // ──────────────────────────────────────────────
    // 1. Address
    // ──────────────────────────────────────────────
    /** @return array<string, array{string, string|null}> */
    public static function paths(): array
    {
        return [
            'root' => ['/', 'home'],
            'linear homepage' => ['/homepage', 'home'],
            'index file' => ['/index.html', 'home'],
            'pricing with slash' => ['/pricing/', 'pricing'],
            'plans' => ['/Plans', 'pricing'],
            'case study' => ['/customers/vercel', 'case-study'],
            'privacy' => ['/privacy', 'legal'],
            'comparison' => ['/compare/jira', 'comparison-vs'],
            'unknown' => ['/method', null],
        ];
    }

    #[DataProvider('paths')]
    public function test_it_reads_the_address(string $path, ?string $expected): void
    {
        $this->assertSame($expected, PageTypeGuesser::fromPath($path));
    }

    // ──────────────────────────────────────────────
    // 2. Text
    // ──────────────────────────────────────────────
    /** @return array<string, array{string|null, string|null}> */
    public static function texts(): array
    {
        return [
            'pricing title' => ['Pricing | Linear', 'pricing'],
            'careers' => ['Careers at Stripe', 'careers'],
            'customer stories' => ['Customer stories - GitHub', 'customers'],
            'changelog' => ['Changelog · Linear', 'changelog'],
            'versus' => ['Linear vs Jira', 'comparison-vs'],
            'brand after the bar is ignored' => ['Plan and build products | Pricing tools', null],
            'slogan only' => ['Linear - The system for product development', null],
            'empty' => [null, null],
        ];
    }

    #[DataProvider('texts')]
    public function test_it_reads_the_first_part_of_a_title(?string $text, ?string $expected): void
    {
        $this->assertSame($expected, PageTypeGuesser::fromText($text));
    }

    // ──────────────────────────────────────────────
    // 3. Order
    // ──────────────────────────────────────────────
    public function test_the_address_wins_and_texts_are_tried_in_order(): void
    {
        $this->assertSame('home', PageTypeGuesser::guess('/', 'Pricing | Acme'));
        $this->assertSame('careers', PageTypeGuesser::guess('/method', null, 'Join our team', 'Pricing'));
        $this->assertNull(PageTypeGuesser::guess('/method', 'Method', null, 'How we work'));
    }
}
