<?php

/**
 * FontNameTest
 *
 * One font, many spellings (spec 006, research R3).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. normalise() - Next.js hashes, variable files, weight words, quotes
 * 2. isSystem()  - generic and OS families
 * 3. isIconFont()- icon fonts are skipped
 * ---------------------------------------------------------
 */

namespace Tests\Unit\Support;

use App\Support\Fonts\FontName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FontNameTest extends TestCase
{
    // ──────────────────────────────────────────────
    // 1. normalise()
    // ──────────────────────────────────────────────
    /** @return array<string, array{string, string|null}> */
    public static function names(): array
    {
        return [
            'plain' => ['Inter', 'Inter'],
            'quoted' => ['"Inter"', 'Inter'],
            'variable suffix' => ['Inter var', 'Inter'],
            'variable joined' => ['InterVariable', 'Inter'],
            'next.js hash' => ['__Inter_a1b2c3', 'Inter'],
            'next.js two words' => ['__DM_Sans_9f8e7d', 'DM Sans'],
            'next.js fallback' => ['__Inter_Fallback_a1b2c3', null],
            'weight word' => ['Inter SemiBold', 'Inter'],
            'two weight words' => ['Graphik Bold Italic', 'Graphik'],
            'display kept' => ['DM Serif Display', 'DM Serif Display'],
            'mono kept' => ['JetBrains Mono', 'JetBrains Mono'],
            'empty' => ['  ', null],
        ];
    }

    #[DataProvider('names')]
    public function test_names_are_normalised(string $raw, ?string $expected): void
    {
        $this->assertSame($expected, FontName::normalise($raw));
    }

    public function test_slugs_are_ascii(): void
    {
        $this->assertSame('sohne', FontName::slug('Söhne'));
        $this->assertSame('dm-serif-display', FontName::slug('DM Serif Display'));
    }

    // ──────────────────────────────────────────────
    // 2. isSystem()
    // ──────────────────────────────────────────────
    public function test_system_fonts_are_recognised(): void
    {
        foreach (['system-ui', '-apple-system', 'Arial', 'Helvetica Neue', 'sans-serif'] as $name) {
            $this->assertTrue(FontName::isSystem($name), $name);
        }
        $this->assertFalse(FontName::isSystem('Inter'));
    }

    // ──────────────────────────────────────────────
    // 3. isIconFont()
    // ──────────────────────────────────────────────
    public function test_icon_fonts_are_recognised(): void
    {
        $this->assertTrue(FontName::isIconFont('Font Awesome 6 Free'));
        $this->assertTrue(FontName::isIconFont('Material Icons'));
        $this->assertFalse(FontName::isIconFont('Inter'));
    }
}
