<?php

/**
 * PageTitleTest
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. pageName() - home, last URL part, locales, ids, repeated brand
 * ---------------------------------------------------------
 */

namespace Tests\Unit\Support;

use App\Support\PageTitle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageTitleTest extends TestCase
{
    // ──────────────────────────────────────────────
    // 1. pageName()
    // ──────────────────────────────────────────────
    /** @return array<string, array{string, string|null, string}> */
    public static function paths(): array
    {
        return [
            'home' => ['/', null, 'Home'],
            'one part' => ['/pricing', 'Pricing', 'Pricing'],
            'last part wins' => ['/features/copilot', null, 'Copilot'],
            'locale dropped' => ['/au/pricing', null, 'Pricing'],
            'long locale dropped' => ['/en-us/about', null, 'About'],
            'locale home' => ['/au', null, 'Au'],
            'dashes become spaces' => ['/plans-and-pricing', null, 'Plans and pricing'],
            'file extension dropped' => ['/about.html', null, 'About'],
            'id falls back to type' => ['/p/x7k2q9', 'Pricing', 'Pricing'],
            'campaign code falls back' => ['/lp/q4-promo', null, 'Page'],
            'brand not repeated' => ['/stripe-connect', null, 'Connect'],
            'query ignored' => ['/pricing?ref=nav', null, 'Pricing'],
        ];
    }

    #[DataProvider('paths')]
    public function test_page_name_comes_from_the_url(string $path, ?string $type, string $expected): void
    {
        $this->assertSame($expected, PageTitle::pageName($path, $type, 'Stripe'));
    }
}
