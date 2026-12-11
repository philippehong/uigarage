<?php

/**
 * StyleRulesTest
 *
 * The pure style guide rules (spec 006, research R4-R6) on fixture trees:
 * type scale roles, colour roles, spacing base, radius, buttons and the
 * summary sentence.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. sample()          - a StyleSample from the fixture trees
 * 2. Type scale tests
 * 3. Colour tests
 * 4. Spacing, radius, shadow tests
 * 5. Button and summary tests
 * ---------------------------------------------------------
 */

namespace Tests\Unit\StyleGuides;

use App\Models\Section;
use App\Services\StyleGuides\ButtonStyles;
use App\Services\StyleGuides\ColorRoles;
use App\Services\StyleGuides\SpacingScale;
use App\Services\StyleGuides\StyleSample;
use App\Services\StyleGuides\StyleSummary;
use App\Services\StyleGuides\TypeScale;
use Tests\Concerns\CreatesStyleGuideFixtures;
use Tests\TestCase;

class StyleRulesTest extends TestCase
{
    use CreatesStyleGuideFixtures;

    // ──────────────────────────────────────────────
    // 1. sample()
    // ──────────────────────────────────────────────
    private function sample(): StyleSample
    {
        $sample = new StyleSample;
        foreach ([[1, $this->heroTree()], [2, $this->featuresTree()]] as [$id, $tree]) {
            $section = new Section([
                'page_id' => 1,
                'palette' => [['hex' => '#FFFFFF', 'share' => 0.7], ['hex' => '#635BFF', 'share' => 0.08]],
                'structured_data' => ['layout' => ['tree' => $tree]],
            ]);
            $section->id = $id;
            $sample->addSection($section);
        }

        return $sample;
    }

    // ──────────────────────────────────────────────
    // 2. Type scale tests
    // ──────────────────────────────────────────────
    public function test_type_scale_names_headings_body_eyebrow_and_button(): void
    {
        $roles = collect((new TypeScale)->build([...$this->sample()->textNodes, ...$this->sample()->buttons]))->keyBy('role');

        $this->assertSame(['h1', 'h2', 'h3', 'eyebrow', 'body', 'button'], $roles->keys()->all());
        $this->assertSame(56, $roles['h1']['size']);
        $this->assertSame(-0.02, $roles['h1']['letter_spacing']);
        $this->assertSame(18, $roles['body']['size']);
        $this->assertSame('uppercase', $roles['eyebrow']['case']);
        $this->assertSame(['section_id' => 1, 'box' => ['x' => 100, 'y' => 100, 'w' => 800, 'h' => 140]], $roles['h1']['specimen_from']);
    }

    public function test_next_js_hashed_font_names_are_cleaned(): void
    {
        $tree = $this->heroTree();
        $tree['children'][1]['style']['font'] = '__Inter_a1b2c3';
        $section = new Section(['page_id' => 1, 'structured_data' => ['layout' => ['tree' => $tree]]]);
        $section->id = 1;
        $sample = new StyleSample;
        $sample->addSection($section);

        $h1 = collect((new TypeScale)->build($sample->textNodes))->firstWhere('role', 'h1');
        $this->assertSame('Inter', $h1['font']);
    }

    // ──────────────────────────────────────────────
    // 3. Colour tests
    // ──────────────────────────────────────────────
    public function test_brand_comes_from_the_filled_button(): void
    {
        $colors = (new ColorRoles)->build($this->sample());

        $this->assertSame('#635BFF', $colors['brand'][0]['hex']);
        $this->assertSame('blue', $colors['brand'][0]['bucket']);
        $this->assertSame('#0A2540', $colors['text'][0]['hex']);
        $this->assertSame('#FFFFFF', $colors['surface'][0]['hex']);
        $this->assertSame('#E3E8EE', $colors['border'][0]['hex']);
    }

    public function test_near_duplicate_colours_merge(): void
    {
        $merged = (new ColorRoles)->merge(['#0A2540' => 5, '#0B2641' => 2, '#FFFFFF80' => 9, '#FFFFFF20' => 9]);

        $this->assertCount(2, $merged);
        $this->assertSame(7, $merged[1]['uses']);
    }

    // ──────────────────────────────────────────────
    // 4. Spacing, radius, shadow tests
    // ──────────────────────────────────────────────
    public function test_spacing_finds_an_8_px_base(): void
    {
        $spacing = (new SpacingScale)->spacing($this->sample()->spacing);

        $this->assertSame(8, $spacing['base']);
        $this->assertContains(24, $spacing['steps']);
        $this->assertContains(64, $spacing['steps']);
    }

    public function test_spacing_falls_back_to_4_px(): void
    {
        $this->assertSame(4, (new SpacingScale)->spacing([4 => 6, 12 => 5, 20 => 4, 8 => 1])['base']);
        $this->assertNull((new SpacingScale)->spacing([]));
    }

    public function test_radius_names_the_pill_and_shadows_are_counted(): void
    {
        $sample = $this->sample();
        $radius = (new SpacingScale)->radius($sample->radii);

        $this->assertSame(['value' => 8, 'label' => null, 'uses' => 3], $radius[0]);
        $this->assertSame(['value' => 999, 'label' => 'pill', 'uses' => 2], $radius[1]);
        $this->assertSame([['value' => '0 2px 5px #3C425714', 'uses' => 3]], (new SpacingScale)->shadows($sample->shadows));
    }

    // ──────────────────────────────────────────────
    // 5. Button and summary tests
    // ──────────────────────────────────────────────
    public function test_buttons_are_split_into_filled_and_outline(): void
    {
        $buttons = (new ButtonStyles)->build($this->sample()->buttons);

        $this->assertSame(['filled', 'outline'], array_column($buttons, 'variant'));
        $this->assertSame('#635BFF', $buttons[0]['background']);
        $this->assertSame(999, $buttons[0]['radius']);
        $this->assertSame([10, 18], $buttons[0]['padding']);
        $this->assertSame('1px #E3E8EE', $buttons[1]['border']);
    }

    public function test_summary_reads_like_a_sentence(): void
    {
        $sample = $this->sample();
        $summary = (new StyleSummary)->build(
            'Stripe',
            (new TypeScale)->build($sample->textNodes),
            (new ColorRoles)->build($sample),
            (new ButtonStyles)->build($sample->buttons),
        );

        $this->assertSame('Stripe uses Inter for headings and body text on a white surface, with a blue brand colour (#635BFF) and pill buttons.', $summary);
        $this->assertSame('Acme uses its own type.', (new StyleSummary)->build('Acme', [], [], []));
    }
}
