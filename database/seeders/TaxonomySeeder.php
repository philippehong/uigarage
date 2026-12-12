<?php

/**
 * TaxonomySeeder
 *
 * Loads the starting value lists from PRD section 5: section types in
 * groups, page types, industries in two levels, styles, colour buckets and
 * the starting keyword vocabulary.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. run()              - seed every list
 * 2. Value lists        - the PRD section 5 data
 * 3. upsertBySlug()     - insert only what is missing, keep editor renames
 * ---------------------------------------------------------
 *
 * Safe to run again: rows are matched by slug and existing rows are never
 * changed, so an editor who renamed "Bento grid" keeps their name.
 */

namespace Database\Seeders;

use App\Enums\ColorBucketKind;
use App\Enums\KeywordStatus;
use App\Models\ColorBucket;
use App\Models\Industry;
use App\Models\Keyword;
use App\Models\PageType;
use App\Models\SectionType;
use App\Models\SectionTypeGroup;
use App\Models\Style;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class TaxonomySeeder extends Seeder
{
    // ──────────────────────────────────────────────
    // 1. run()
    // ──────────────────────────────────────────────
    public function run(): void
    {
        // Section types: a group, then its types. A type slug is global
        // (/sections/hero), so "Hero" the group and "Hero" the type use
        // different tables and never clash.
        foreach (self::SECTION_TYPES as $groupPosition => [$groupName, $types]) {
            /** @var SectionTypeGroup $group */
            $group = $this->upsertBySlug(SectionTypeGroup::class, $groupName, ['position' => $groupPosition]);

            foreach ($types as $typePosition => $typeName) {
                $this->upsertBySlug(SectionType::class, $typeName, [
                    'section_type_group_id' => $group->id,
                    'position' => $typePosition,
                ]);
            }
        }

        foreach (self::PAGE_TYPES as $position => $name) {
            $this->upsertBySlug(PageType::class, $name, ['position' => $position]);
        }

        // Industries: parents have no parent_id. Child slugs are prefixed
        // only when they would clash with a parent ("AI" vs "AI agents" is
        // fine, so no prefix is needed today).
        foreach (self::INDUSTRIES as $parentPosition => [$parentName, $children]) {
            /** @var Industry $parent */
            $parent = $this->upsertBySlug(Industry::class, $parentName, ['position' => $parentPosition]);

            foreach ($children as $childPosition => $childName) {
                $this->upsertBySlug(Industry::class, $childName, [
                    'parent_id' => $parent->id,
                    'position' => $childPosition,
                ]);
            }
        }

        $position = 0;
        foreach (self::STYLES as $group => $names) {
            foreach ($names as $name) {
                $this->upsertBySlug(Style::class, $name, ['position' => $position++, 'group' => $group]);
            }
        }

        foreach (self::HUES as $position => [$name, $swatch]) {
            $this->upsertBySlug(ColorBucket::class, $name, [
                'kind' => ColorBucketKind::Hue,
                'swatch' => $swatch,
                'position' => $position,
            ]);
        }

        foreach (self::TONES as $position => $name) {
            $this->upsertBySlug(ColorBucket::class, $name, [
                'kind' => ColorBucketKind::Tone,
                'position' => $position,
            ]);
        }

        foreach (self::KEYWORDS as $name) {
            $this->upsertBySlug(Keyword::class, $name, ['status' => KeywordStatus::Approved]);
        }
    }

    // ──────────────────────────────────────────────
    // 2. Value lists (PRD section 5, draft v1)
    // ──────────────────────────────────────────────
    /** @var list<array{0: string, 1: list<string>}> */
    public const SECTION_TYPES = [
        ['Navigation', ['Navbar', 'Mega menu', 'Announcement bar', 'Sidebar', 'Mobile menu']],
        ['Hero', ['Hero']],
        ['Social proof', ['Logo cloud', 'Testimonials', 'Reviews and ratings', 'Case study', 'Stats and metrics', 'Press and awards', 'Security and compliance badges']],
        ['Product', ['Features grid', 'Feature highlight', 'Bento grid', 'How it works', 'Product showcase', 'Integrations', 'Use cases', 'Benefits', 'Code snippet and API example', 'Interactive demo and product tour', 'Tabbed features']],
        ['Pricing', ['Pricing table', 'Plan comparison', 'Pricing calculator']],
        ['Comparison', ['Comparison table', 'Before and after']],
        ['Conversion', ['CTA banner', 'Newsletter signup', 'Contact form', 'Demo request', 'Waitlist', 'Lead magnet', 'App download badges', 'Sticky CTA bar']],
        ['Content', ['Blog list', 'Article body', 'Resources', 'Changelog', 'Video', 'Gallery', 'Leaderboard and ranked list', 'Resource cards', 'Category and topic grid', 'Filter and sort bar', 'Table of contents', 'Related articles', 'Author bio', 'Events list']],
        ['Company', ['About and story', 'Team', 'Careers', 'Values', 'Timeline', 'Locations', 'Job listings']],
        ['E-commerce', ['Product grid', 'Product detail', 'Cart', 'Checkout', 'Collection banner', 'Product reviews']],
        ['Support', ['FAQ', 'Help center search', 'Contact details']],
        ['App and auth', ['Login', 'Signup', 'Onboarding step', 'Empty state', 'Error page', 'Cookie banner', 'Modal']],
        ['Footer', ['Footer']],
    ];

    /** @var list<string> */
    public const PAGE_TYPES = [
        'Home', 'Landing page', 'Product and features', 'Pricing', 'About', 'Team', 'Careers', 'Customers',
        'Case study', 'Blog index', 'Blog post', 'Contact', 'Docs', 'Changelog', 'Integrations',
        'Comparison (vs)', 'Use case', 'Login', 'Signup', 'Onboarding', 'Product page (shop)',
        'Collection (shop)', 'Cart', 'Checkout', 'Waitlist and coming soon', 'Event and webinar',
        'Download', 'Legal', '404',
        // Added 2026-12-11 (Philippe approved the whole list). Existing
        // databases get them from the add_more_page_and_section_types migration.
        'Leaderboard and rankings', 'Resources hub', 'Directory and showcase', 'Solutions',
        'Enterprise', 'Security and trust center', 'Partners', 'Community and forum',
        'Help center', 'Press and newsroom', 'Book a demo', 'Free tool', 'Roadmap', 'Status page',
    ];

    /** @var list<array{0: string, 1: list<string>}> */
    public const INDUSTRIES = [
        // The last seven SaaS values, the last three AI values and
        // "E-commerce platforms" came in 2026-12-11: the library is heavy on
        // tech sites (Stripe, GitHub, Linear), so software gets finer values.
        // Existing databases get them from the add_more_industries migration.
        ['SaaS and software', ['Developer tools', 'Productivity', 'Collaboration', 'Design tools', 'Marketing tools', 'Sales and CRM', 'HR and recruiting', 'Analytics and data', 'Security', 'Customer support', 'No-code and automation', 'Communication', 'Project management', 'Cloud and hosting', 'Databases and backend', 'Monitoring and observability', 'Website builders', 'Email and newsletters', 'Forms and scheduling']],
        ['AI', ['AI assistants', 'AI image and video', 'AI writing', 'AI agents', 'AI infrastructure', 'AI coding', 'AI models and labs', 'AI search']],
        ['Fintech and finance', ['Payments', 'Banking', 'Investing and trading', 'Crypto and Web3', 'Insurance', 'Accounting and tax', 'Lending']],
        ['E-commerce and retail', ['Fashion and apparel', 'Beauty', 'Home and furniture', 'Food and beverage', 'Electronics', 'Marketplace', 'DTC brand', 'E-commerce platforms']],
        ['Health and wellness', ['Healthcare', 'Mental health', 'Fitness', 'Nutrition', 'Medtech']],
        ['Education', ['Online courses', 'Edtech', 'Schools and universities', 'Language learning']],
        ['Media and entertainment', ['News and publishing', 'Music and audio', 'Video and streaming', 'Gaming', 'Podcasts']],
        ['Travel and hospitality', ['Travel booking', 'Hotels', 'Restaurants', 'Events']],
        ['Real estate and architecture', ['Real estate', 'Proptech', 'Architecture', 'Interior design']],
        ['Agencies and services', ['Design agency', 'Marketing agency', 'Development studio', 'Consulting', 'Legal']],
        ['Transport and mobility', ['Automotive', 'Electric vehicles', 'Logistics', 'Mobility']],
        ['Energy and climate', ['Climate tech', 'Energy']],
        ['Hardware', ['Consumer electronics', 'Robotics', 'Smart home']],
        ['Community and social', ['Social network', 'Community', 'Dating']],
        ['Nonprofit and government', ['Nonprofit', 'Government', 'Public services']],
        ['Personal', ['Portfolio', 'Personal site', 'Creator']],
    ];

    // Styles sit in four groups so the Style filter is easy to scan
    // (Philippe, 2026-12-12). Colour words (Dark mode, Pastel...) are not
    // styles: the Color filter covers them. Keys are Style::GROUPS.
    /** @var array<string, list<string>> */
    public const STYLES = [
        'mood' => [
            'Minimal', 'Bold', 'Playful', 'Elegant', 'Luxury', 'Friendly', 'Warm', 'Organic',
            'Corporate', 'Enterprise', 'Tech', 'Futuristic', 'Cinematic', 'Maximalist',
        ],
        'era' => [
            'Retro', 'Y2K', 'Art deco', 'Swiss grid', 'Brutalist', 'Neo-brutalism', 'Scandinavian', 'Cyberpunk',
        ],
        'technique' => [
            'Illustrated', 'Hand-drawn', 'Photography-led', 'Typographic', '3D', 'Glassmorphism',
            'Neumorphism', 'Claymorphism', 'Skeuomorphic', 'Geometric', 'Grainy', 'Collage', 'Pixel',
            'Neon', 'Motion-led',
        ],
        'layout' => ['Editorial', 'Spacious', 'Dense', 'Data-heavy'],
    ];

    // Each hue carries the DESIGN.md swatch token used to draw it in the
    // colour filter (bg-sw-blue and so on).
    /** @var list<array{0: string, 1: string}> */
    public const HUES = [
        ['Red', 'sw-red'], ['Orange', 'sw-orange'], ['Yellow', 'sw-yellow'], ['Green', 'sw-green'],
        ['Teal', 'sw-teal'], ['Blue', 'sw-blue'], ['Purple', 'sw-purple'], ['Pink', 'sw-pink'],
        ['Brown', 'sw-brown'], ['Gray', 'sw-grey'], ['Black', 'sw-black'], ['White', 'sw-white'],
    ];

    /** @var list<string> */
    public const TONES = ['Light', 'Dark', 'Pastel', 'Vibrant', 'Muted', 'Monochrome', 'Gradient'];

    /** @var list<string> */
    public const KEYWORDS = [
        'bento grid', 'monthly yearly toggle', 'sticky header', 'video background', 'marquee', 'carousel',
        'tabs', 'accordion', 'cards', 'split layout', 'full-bleed image', 'product screenshot', 'illustration',
        '3d render', 'animation', 'gradient text', 'badge', 'countdown', 'dark hero', 'centered hero',
        'hero with form', 'avatar stack', 'star rating', 'code snippet', 'map', 'chart', 'quote',
        'highlighted plan',
    ];

    // ──────────────────────────────────────────────
    // 3. upsertBySlug()
    // ──────────────────────────────────────────────
    // Looks the value up by slug and creates it only if missing.
    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  array<string, mixed>  $extra
     * @return TModel
     */
    private function upsertBySlug(string $modelClass, string $name, array $extra = []): Model
    {
        $slug = self::slugFor($name);

        return $modelClass::query()->firstOrCreate(['slug' => $slug], ['name' => $name, ...$extra]);
    }

    // "3D" becomes "3d", "Comparison (vs)" becomes "comparison-vs", "404"
    // stays "404". Keywords keep spaces in their name but get a slug too.
    public static function slugFor(string $name): string
    {
        return Str::slug($name);
    }
}
