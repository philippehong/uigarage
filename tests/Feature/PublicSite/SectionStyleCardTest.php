<?php

/**
 * SectionStyleCardTest
 *
 * The Style card of each section on the page view (spec 006, US4): who
 * sees it, what it shows, what Pro members can copy, and what is left
 * out.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Visibility - flag off hides it, no tokens hides it
 * 2. Values     - most used first, sizes largest first, bad values dropped
 * 3. Pro        - CSS and Tailwind texts for Pro, none for others
 * ---------------------------------------------------------
 */

namespace Tests\Feature\PublicSite;

use App\Features\StyleGuides;
use App\Models\Page;
use App\Models\User;
use App\Services\StyleGuides\SectionStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class SectionStyleCardTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    // Tokens as station/lib/layout.mjs tallyTokens() writes them.
    /** @return array<string, list<array{value: mixed, uses: int}>> */
    private function tokens(): array
    {
        return [
            'fonts' => [['value' => 'Inter', 'uses' => 9], ['value' => 'JetBrains Mono', 'uses' => 2]],
            'sizes' => [['value' => 16, 'uses' => 8], ['value' => 48, 'uses' => 1], ['value' => 14, 'uses' => 4]],
            'weights' => [['value' => 400, 'uses' => 8], ['value' => 700, 'uses' => 2]],
            'textColors' => [['value' => '#0A2540', 'uses' => 7], ['value' => 'red; background:url(x)', 'uses' => 1]],
            'surfaces' => [['value' => '#ffffff', 'uses' => 3]],
            'radii' => [['value' => 8, 'uses' => 4], ['value' => 9999, 'uses' => 1]],
            'shadows' => [['value' => '0 1px 2px #00000014', 'uses' => 2]],
            'gaps' => [['value' => 24, 'uses' => 5]],
            'paddings' => [['value' => '16 24 16 24', 'uses' => 2]],
        ];
    }

    private function pageWithStyledSection(): Page
    {
        $page = $this->publishedPage();
        $this->publishedSection($page, ['structured_data' => ['tokens' => $this->tokens()]]);

        return $page;
    }

    private function url(Page $page): string
    {
        return "/sites/{$page->website->slug}/{$page->slug}";
    }

    // ──────────────────────────────────────────────
    // 1. Visibility
    // ──────────────────────────────────────────────
    public function test_the_card_is_hidden_while_the_flag_is_off(): void
    {
        $page = $this->pageWithStyledSection();

        $this->actingAs(User::factory()->create())
            ->get($this->url($page))
            ->assertInertia(fn (Assert $view) => $view->where('page.sections.0.style', null));
    }

    public function test_a_section_without_tokens_has_no_card(): void
    {
        $page = $this->publishedPage();
        $this->publishedSection($page, ['structured_data' => ['copy' => ['headings' => ['Hello']]]]);

        $this->actingAs(User::factory()->admin()->create())
            ->get($this->url($page))
            ->assertInertia(fn (Assert $view) => $view->where('page.sections.0.style', null));
    }

    // ──────────────────────────────────────────────
    // 2. Values
    // ──────────────────────────────────────────────
    public function test_the_card_shows_clean_values_most_used_first(): void
    {
        // Arrange: the flag open to visitors (launch state)
        Feature::for(null)->activate(StyleGuides::class);
        $page = $this->pageWithStyledSection();

        // Act + Assert
        $this->get($this->url($page))->assertInertia(fn (Assert $view) => $view
            ->where('page.sections.0.style.fonts', ['Inter', 'JetBrains Mono'])
            ->where('page.sections.0.style.sizes', [48, 16, 14])
            ->where('page.sections.0.style.weights', [400, 700])
            ->where('page.sections.0.style.colors', ['#0a2540'])
            ->where('page.sections.0.style.surfaces', ['#ffffff'])
            ->where('page.sections.0.style.radii', [8, 9999])
            ->where('page.sections.0.style.gaps', [24])
            ->where('page.sections.0.style.shadows', ['0 1px 2px #00000014'])
            ->has('page.sections.0.style.exports.css')
            ->has('page.sections.0.style.exports.tailwind'));
    }

    public function test_a_shadow_that_could_break_out_of_css_is_dropped(): void
    {
        $section = $this->publishedSection($this->publishedPage(), ['structured_data' => ['tokens' => [
            'shadows' => [['value' => '0 0 1px red; } body { display:none', 'uses' => 1]],
            'sizes' => [['value' => 16, 'uses' => 1]],
        ]]]);

        $style = SectionStyle::present($section, true);

        $this->assertSame([], $style['shadows'] ?? null);
    }

    // ──────────────────────────────────────────────
    // 3. Pro
    // ──────────────────────────────────────────────
    public function test_pro_members_get_css_and_tailwind_with_the_values(): void
    {
        $page = $this->pageWithStyledSection();

        $this->actingAs(User::factory()->admin()->create())
            ->get($this->url($page))
            ->assertInertia(fn (Assert $view) => $view
                ->where('page.sections.0.style.exports.css', fn (string $css) => str_starts_with(explode("\n", $css)[1], ':root {')
                    && str_contains($css, '--font-1: "Inter", ui-sans-serif, system-ui, sans-serif;')
                    && str_contains($css, '--text-1: 3rem;')
                    && str_contains($css, '--color-text-1: #0a2540;')
                    && str_contains($css, '--radius-2: 9999px;'))
                ->where('page.sections.0.style.exports.tailwind', fn (string $theme) => str_contains($theme, '@theme {')
                    && str_contains($theme, '--spacing-1: 1.5rem;')));
    }
}
