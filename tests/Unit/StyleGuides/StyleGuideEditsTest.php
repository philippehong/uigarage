<?php

/**
 * StyleGuideEditsTest
 *
 * Editors' fixes applied to a raw guide: summary, labels, hidden items,
 * main fonts first, brand colour promoted from another role, and clean()
 * dropping edits that change nothing.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. raw()   - a small raw guide
 * 2. Tests   - no edits, every edit kind, clean()
 * ---------------------------------------------------------
 */

namespace Tests\Unit\StyleGuides;

use App\Services\StyleGuides\StyleGuideEdits;
use PHPUnit\Framework\TestCase;

class StyleGuideEditsTest extends TestCase
{
    // ──────────────────────────────────────────────
    // 1. raw()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    private function raw(): array
    {
        $color = fn (string $hex) => ['hex' => $hex, 'share' => 0.1, 'uses' => 1, 'bucket' => 'blue', 'href' => '/pages?color=blue'];
        $button = ['variant' => 'filled', 'background' => '#635BFF', 'color' => '#FFFFFF', 'label' => 'Start now'];

        return [
            'summary' => 'Built summary.',
            'fonts' => [
                ['name' => 'Inter', 'slug' => 'inter'],
                ['name' => 'Sohne-Buch', 'slug' => 'sohne-buch'],
                ['name' => 'Arial', 'slug' => 'arial'],
            ],
            'type_scale' => [['role' => 'h1', 'sample' => 'A'], ['role' => 'body', 'sample' => 'B']],
            'colors' => [
                'brand' => [$color('#FF0000')],
                'text' => [$color('#0A2540')],
                'surface' => [$color('#FFFFFF')],
                'border' => [],
                'accent' => [$color('#635BFF'), $color('#FF0000')],
            ],
            'buttons' => [$button, [...$button, 'label' => 'Accept cookies']],
        ];
    }

    // ──────────────────────────────────────────────
    // 2. Tests
    // ──────────────────────────────────────────────
    public function test_no_edits_leave_the_guide_as_built(): void
    {
        $this->assertSame($this->raw(), (new StyleGuideEdits)->apply($this->raw(), null));
    }

    public function test_every_kind_of_edit_applies(): void
    {
        // Arrange
        $raw = $this->raw();
        $cookieButton = StyleGuideEdits::buttonKey($raw['buttons'][1]);

        // Act
        $data = (new StyleGuideEdits)->apply($raw, [
            'summary' => 'Fixed summary.',
            'brand_color' => '#635bff',
            'fonts' => ['sohne-buch' => ['label' => 'Söhne', 'main' => true], 'arial' => ['hidden' => true]],
            'colors' => ['#ff0000' => ['hidden' => true], '#635BFF' => ['label' => 'Blurple']],
            'type_scale' => ['h1' => ['label' => 'Hero title'], 'body' => ['hidden' => true]],
            'buttons' => [$cookieButton => ['hidden' => true]],
        ]);

        // Assert
        $this->assertSame('Fixed summary.', $data['summary']);
        // Main font first; the real name stays for loading, the label shows.
        $this->assertSame(['sohne-buch', 'inter'], array_column($data['fonts'], 'slug'));
        $this->assertSame('Sohne-Buch', $data['fonts'][0]['name']);
        $this->assertSame('Söhne', $data['fonts'][0]['label']);
        // The red cookie colour is hidden in every role; the accent is promoted.
        $this->assertSame(['#635BFF'], array_column($data['colors']['brand'], 'hex'));
        $this->assertSame('Blurple', $data['colors']['brand'][0]['label']);
        $this->assertSame(['#635BFF'], array_column($data['colors']['accent'], 'hex'));
        $this->assertSame([['role' => 'h1', 'sample' => 'A', 'label' => 'Hero title']], $data['type_scale']);
        $this->assertSame(['Start now'], array_column($data['buttons'], 'label'));
    }

    public function test_a_locked_type_scale_stays_null(): void
    {
        $data = (new StyleGuideEdits)->apply([...$this->raw(), 'type_scale' => null, 'buttons' => null], ['summary' => 'X']);

        $this->assertNull($data['type_scale']);
        $this->assertNull($data['buttons']);
    }

    public function test_clean_drops_edits_that_change_nothing(): void
    {
        $this->assertNull(StyleGuideEdits::clean([
            'summary' => '  ',
            'brand_color' => null,
            'fonts' => ['inter' => ['label' => '', 'hidden' => false, 'main' => false]],
        ]));

        $this->assertSame(
            ['brand_color' => '#635BFF', 'fonts' => ['inter' => ['hidden' => true]]],
            StyleGuideEdits::clean(['brand_color' => '#635bff', 'fonts' => ['inter' => ['key' => 'inter', 'label' => null, 'hidden' => true]]]),
        );
    }
}
