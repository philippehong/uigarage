<?php

/**
 * StyleGuideController
 *
 * The public style guide of one website at /sites/{website}/style-guide
 * (spec 006, US1). Everyone sees the summary, fonts and colours. The
 * type scale, spacing, radius, shadows and buttons are Pro: for anyone
 * else they are not sent at all, only marked locked.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. FREE / PRO   - which parts of the guide each group sees
 * 2. __invoke()   - visibility checks, strip Pro parts, render
 * 3. colors()     - add "sites using this colour" links
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/sites/style-guide.tsx - the page
 * @see specs/006-site-style-guide/contracts/public-routes.md
 */

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Http\Presenters\PageCardPresenter;
use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class StyleGuideController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. FREE / PRO
    // ──────────────────────────────────────────────
    public const PRO_PARTS = ['type_scale', 'spacing', 'radius', 'shadows', 'buttons'];

    // ──────────────────────────────────────────────
    // 2. __invoke()
    // ──────────────────────────────────────────────
    // No guide yet (nothing published, or the first build still queued)
    // is a 404, like a website with no visible page.
    public function __invoke(Request $request, Website $website): Response
    {
        $guide = $website->styleGuide;
        abort_if($website->published_at === null || $guide === null, 404);

        $isPro = (bool) $request->user()?->isPro();
        $data = $guide->data;

        $locked = [];
        foreach (self::PRO_PARTS as $part) {
            if (! $isPro) {
                $data[$part] = null;
                $locked[] = $part;
            }
        }
        $data['colors'] = $this->colors((array) ($data['colors'] ?? []));

        return Inertia::render('sites/style-guide', [
            'website' => [
                'name' => $website->name,
                'domain' => $website->domain,
                'icon' => PageCardPresenter::icon($website),
                'href' => route('sites.show', $website),
            ],
            'guide' => $data,
            'locked' => $locked,
            'is_pro' => $isPro,
            'built_at' => $guide->built_at->toIso8601String(),
            'downloads' => $isPro ? collect(['design-md', 'tailwind', 'css', 'json'])->map(fn (string $format) => [
                'format' => $format,
                'href' => route('sites.style-guide.download', ['website' => $website->slug, 'format' => $format]),
            ])->all() : [],
            'seo' => [
                'title' => "{$website->name} style guide: fonts, colours and type scale",
                'description' => Str::limit((string) ($data['summary'] ?? ''), 160),
                'canonical' => route('sites.style-guide', ['website' => $website->slug]),
                'noindex' => false,
                'image' => null,
                'breadcrumbs' => [
                    ['label' => 'Home', 'href' => route('home')],
                    ['label' => 'Sites', 'href' => route('sites.index')],
                    ['label' => $website->name, 'href' => route('sites.show', $website)],
                    ['label' => 'Style guide', 'href' => null],
                ],
            ],
        ]);
    }

    // ──────────────────────────────────────────────
    // 3. colors()
    // ──────────────────────────────────────────────
    // Each swatch links to every page using the same hue (the existing
    // colour filter), so a designer can jump from one site to others.
    /**
     * @param  array<string, list<array<string, mixed>>>  $colors
     * @return array<string, list<array<string, mixed>>>
     */
    private function colors(array $colors): array
    {
        return array_map(fn (array $list) => array_map(fn (array $color) => [
            ...$color,
            'href' => route('pages.index', ['color' => $color['bucket']]),
        ], $list), $colors);
    }
}
