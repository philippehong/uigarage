<?php

/**
 * DemoSeedCommand
 *
 * `php artisan demo:seed` fills a local database with fake websites so the
 * review screen and the public pages can be tried without the Mac mini.
 * It draws simple full-page masters with GD, gives every section a small
 * layout tree and every page its fonts (so the style guide, the Font
 * filter and /fonts have data), publishes three websites through the real
 * review flow, and leaves one waiting in the review queue.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle()          - environment check, admin user, demo websites
 * 2. createAdmin()     - verified admin account to log in with
 * 3. createWebsite()   - website, home page, capture, sections and fonts
 * 4. layoutTree()      - a station-shaped layout tree for one band
 *    card(), text(), button() - tree nodes: cards, text and buttons
 * 5. drawMaster()      - the fake full-page screenshot (PNG)
 *    mastersDisk()     - private disk name from config
 *    colour()          - allocate a GD colour or fail
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\PageReviewService - approve() publishes like an editor would
 * @see App\Jobs\PublishPageJob                - makes the public AVIF images
 * @see App\Jobs\BuildStyleGuideJob            - builds each style guide after publishing
 * @see App\Services\Fonts\PageFonts            - saves the fonts like a real capture
 * @see station/lib/structure.mjs               - the real layout tree shape
 */

namespace App\Console\Commands;

use App\Enums\Device;
use App\Enums\PageStatus;
use App\Enums\UserRole;
use App\Models\Capture;
use App\Models\ColorBucket;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Style;
use App\Models\User;
use App\Models\Website;
use App\Services\Fonts\PageFonts;
use App\Services\Review\PageReviewService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

#[Signature('demo:seed')]
#[Description('Add fake websites for trying UI Garage locally (local environment only)')]
class DemoSeedCommand extends Command
{
    /**
     * Each demo website: domain, name, hero colour (RGB), and whether it
     * is published (true) or left in the review queue (false).
     *
     * @var list<array{0: string, 1: string, 2: array{int<0, 255>, int<0, 255>, int<0, 255>}, 3: bool}>
     */
    private const WEBSITES = [
        ['acme.test', 'Acme', [255, 218, 24], true],
        ['northwind.test', 'Northwind', [64, 120, 255], true],
        ['globex.test', 'Globex', [40, 180, 120], true],
        ['initech.test', 'Initech', [150, 90, 230], false],
    ];

    /**
     * The fonts each demo website uses, in the same order as WEBSITES:
     * heading font and body font, each with where its files come from.
     * Different pairs give the Font filter and /fonts something to show.
     *
     * @var list<array{heading: array{0: string, 1: string}, body: array{0: string, 1: string}}>
     */
    private const FONTS = [
        ['heading' => ['Inter', 'google'], 'body' => ['Inter', 'google']],
        ['heading' => ['Manrope', 'google'], 'body' => ['Inter', 'google']],
        ['heading' => ['General Sans', 'fontshare'], 'body' => ['Satoshi', 'fontshare']],
        ['heading' => ['IBM Plex Sans', 'google'], 'body' => ['IBM Plex Sans', 'google']],
    ];

    // Text colours used in the layout trees: near-black ink, a muted grey
    // for body copy, and white for text on the dark footer.
    private const INK = '#16150F';

    private const MUTED = '#5B5A52';

    private const WHITE = '#FFFFFF';

    /**
     * The sections drawn on every master: section type slug and height in
     * CSS pixels. The slugs come from TaxonomySeeder.
     *
     * @var list<array{0: string, 1: positive-int}>
     */
    private const BANDS = [
        ['navbar', 80], ['hero', 720], ['logo-cloud', 200], ['features-grid', 900],
        ['pricing-table', 900], ['faq', 700], ['footer', 500],
    ];

    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    // Fake data must never reach production, so the command refuses to
    // run anywhere but local. It skips websites that already exist, so
    // running it twice is safe.
    public function handle(PageReviewService $review, PageFonts $pageFonts): int
    {
        if (! app()->environment('local')) {
            $this->error('demo:seed only runs when APP_ENV=local.');

            return self::FAILURE;
        }

        if (SectionType::query()->doesntExist()) {
            $this->error('The category lists are empty. Run `php artisan db:seed` first.');

            return self::FAILURE;
        }

        $admin = $this->createAdmin();

        foreach (self::WEBSITES as $index => [$domain, $name, $heroColour, $publish]) {
            if (Website::query()->where('domain', $domain)->exists()) {
                $this->line("Skipped {$domain}: it already exists.");

                continue;
            }

            $page = $this->createWebsite($index, $domain, $name, $heroColour, $pageFonts);

            // approve() is the same call the Approve button makes, so the
            // public images are built by the real PublishPageJob, which
            // then queues BuildStyleGuideJob for the website's guide.
            if ($publish) {
                $review->approve($page, $admin);
            }

            $this->info($publish ? "Published {$domain}" : "Added {$domain} to the review queue");
        }

        $this->newLine();
        $this->line('Log in at /login with demo-admin@example.test / password');
        $this->line('Review queue: /admin   Public pages: /pages   Fonts: /fonts');
        $this->line('Style guides are built by the queue: keep Horizon running.');

        return self::SUCCESS;
    }

    // ──────────────────────────────────────────────
    // 2. createAdmin()
    // ──────────────────────────────────────────────
    // `role` and `email_verified_at` are not fillable on purpose, so they
    // are set with forceFill. /admin needs both.
    private function createAdmin(): User
    {
        $admin = User::query()->firstOrCreate(
            ['email' => 'demo-admin@example.test'],
            ['name' => 'Demo Admin', 'password' => Hash::make('password')],
        );

        $admin->forceFill(['role' => UserRole::Admin, 'email_verified_at' => now()])->save();

        return $admin;
    }

    // ──────────────────────────────────────────────
    // 3. createWebsite()
    // ──────────────────────────────────────────────
    // Builds the same rows the station API would: a website, its home
    // page, one desktop capture with the master on the private disk, one
    // section per band with its layout tree, and the page's fonts. The
    // page ends in review, like a real capture.
    /**
     * @param  array{int<0, 255>, int<0, 255>, int<0, 255>}  $heroColour
     */
    private function createWebsite(int $index, string $domain, string $name, array $heroColour, PageFonts $pageFonts): Page
    {
        $fonts = self::FONTS[$index % count(self::FONTS)];
        $heroHex = sprintf('#%02X%02X%02X', ...$heroColour);

        $industries = Industry::query()->whereNotNull('parent_id')->orderBy('id')->limit(4)->get();
        $styles = Style::query()->orderBy('id')->limit(3)->get();
        $hues = ColorBucket::query()->where('kind', 'hue')->orderBy('id')->limit(5)->get();

        $website = Website::queueFromDomain($domain, $name);
        $website->forceFill(['industry_id' => $industries[$index % $industries->count()]->id])->save();

        $page = Page::query()->create([
            'website_id' => $website->id,
            'url' => "https://{$domain}/",
            'path' => '/',
            'slug' => 'home',
            'title' => "{$name} home",
            'page_type_id' => PageType::query()->where('slug', 'home')->value('id'),
        ]);

        // The master is drawn at 2x, like a real desktop capture.
        $cssHeight = array_sum(array_column(self::BANDS, 1));
        $path = "sites/{$website->id}/pages/{$page->id}/captures/desktop/master.png";
        Storage::disk($this->mastersDisk())->put($path, $this->drawMaster($name, $heroColour, $cssHeight));

        Capture::query()->create([
            'page_id' => $page->id, 'device' => Device::Desktop, 'master_path' => $path,
            'width' => 2880, 'height' => $cssHeight * 2, 'css_width' => 1440, 'density' => 2,
            'file_size' => Storage::disk($this->mastersDisk())->size($path), 'browser_version' => 'demo', 'captured_at' => now(),
        ]);

        $top = 0;
        foreach (self::BANDS as $position => [$slug, $height]) {
            $section = Section::query()->create([
                'page_id' => $page->id,
                'position' => $position,
                'slug' => $slug,
                'section_type_id' => SectionType::query()->where('slug', $slug)->value('id'),
                'description' => "{$name} {$slug} section. Demo data drawn by demo:seed.",
                'boxes' => ['desktop' => ['x' => 0, 'y' => $top, 'width' => 1440, 'height' => $height]],
                'palette' => [['hex' => '#16150f', 'share' => 0.5], ['hex' => '#ffffff', 'share' => 0.3], ['hex' => strtolower($heroHex), 'share' => 0.2]],
                // The origin tells the specimen cutter where the tree's
                // boxes sit on the master, like a real capture.
                'structured_data' => ['layout' => [
                    'origin' => ['x' => 0, 'y' => $top],
                    'size' => ['width' => 1440, 'height' => $height],
                    'tree' => $this->layoutTree($slug, $height, $name, $heroHex, $fonts['heading'][0], $fonts['body'][0]),
                ]],
            ]);
            $section->styles()->attach($styles[($position + $index) % $styles->count()]);
            $section->colorBuckets()->attach($hues[($position + $index) % $hues->count()], ['role' => 'accent']);
            $top += $height;
        }

        // The same call the station result makes, so the Font filter,
        // /fonts and the style guide read the fonts from the usual place.
        $pageFonts->save($page, [
            ['family' => $fonts['heading'][0], 'role' => 'heading', 'weights' => [600, 700], 'uses' => 8, 'source' => $fonts['heading'][1]],
            ['family' => $fonts['body'][0], 'role' => 'body', 'weights' => [400], 'uses' => 14, 'source' => $fonts['body'][1]],
            ['family' => $fonts['body'][0], 'role' => 'button', 'weights' => [500], 'uses' => 6, 'source' => $fonts['body'][1]],
        ]);

        $page->forceFill(['status' => PageStatus::InReview, 'submitted_at' => now()])->save();

        return $page->refresh();
    }

    // ──────────────────────────────────────────────
    // 4. layoutTree()
    // ──────────────────────────────────────────────
    // A small tree shaped like station/lib/structure.mjs output, so the
    // style guide finds headings, body text, buttons, surfaces, radius
    // and spacing. Boxes are in CSS pixels from the top of the section.
    /** @return array<string, mixed> */
    private function layoutTree(string $slug, int $height, string $name, string $heroHex, string $headingFont, string $bodyFont): array
    {
        $children = match ($slug) {
            'navbar' => [
                $this->text('text', $name, $headingFont, 20, 700, self::INK, [120, 28, 160, 24]),
                $this->button('Get started', $bodyFont, self::WHITE, self::INK, [1200, 20, 120, 40]),
            ],
            'hero' => [
                $this->text('text', 'NEW IN 2026', $bodyFont, 12, 600, self::INK, [120, 120, 140, 16], ['transform' => 'uppercase', 'tracking' => 1.2]),
                $this->text('heading', "{$name} helps teams ship faster", $headingFont, 56, 700, self::INK, [120, 160, 800, 140], ['tracking' => -1.12]) + ['level' => 1],
                $this->text('text', 'Demo copy drawn by demo:seed, so the style guide has a body size to measure.', $bodyFont, 18, 400, self::INK, [120, 320, 600, 60]),
                $this->button('Start free', $bodyFont, self::WHITE, self::INK, [120, 420, 140, 44]),
                $this->button('Book a demo', $bodyFont, self::INK, null, [280, 420, 150, 44], '1px #16150F'),
            ],
            'logo-cloud' => [
                $this->text('text', 'Trusted by teams everywhere', $bodyFont, 14, 500, self::MUTED, [120, 40, 300, 20]),
            ],
            'features-grid', 'pricing-table' => [
                $this->text('heading', $slug === 'features-grid' ? 'Everything in one place' : 'Simple pricing', $headingFont, 40, 700, self::INK, [120, 40, 700, 48], ['tracking' => -0.5]) + ['level' => 2],
                $this->card(120, $slug === 'features-grid' ? 'Fast setup' : 'Starter', $headingFont, $bodyFont, $heroHex),
                $this->card(540, $slug === 'features-grid' ? 'Clear reports' : 'Team', $headingFont, $bodyFont, $heroHex),
                $this->card(960, $slug === 'features-grid' ? 'Safe by default' : 'Business', $headingFont, $bodyFont, $heroHex),
            ],
            'faq' => [
                $this->text('heading', 'Questions', $headingFont, 40, 700, self::INK, [120, 40, 700, 48], ['tracking' => -0.5]) + ['level' => 2],
                $this->text('heading', 'Is this real data?', $headingFont, 20, 600, self::INK, [120, 140, 600, 28]) + ['level' => 3],
                $this->text('text', 'No. demo:seed draws it so you can try the site locally.', $bodyFont, 16, 400, self::MUTED, [120, 180, 600, 48]),
            ],
            default => [
                $this->text('text', "© {$name}. Demo footer.", $bodyFont, 14, 400, self::WHITE, [120, 80, 400, 20]),
            ],
        };

        // Bands drawn on white get a white surface, the rest their own.
        $background = match ($slug) {
            'hero', 'pricing-table' => $heroHex,
            'logo-cloud', 'faq' => '#F6F6F3',
            'footer' => self::INK,
            default => self::WHITE,
        };

        return [
            'type' => 'box',
            'box' => ['x' => 0, 'y' => 0, 'w' => 1440, 'h' => $height],
            'background' => $background,
            'padding' => [40, 120, 40, 120],
            'layout' => ['display' => 'flex', 'gap' => 24],
            'children' => $children,
        ];
    }

    // One feature or pricing card: a white box with a title and a line of
    // body copy, rounded like the cards drawn on the master.
    /** @return array<string, mixed> */
    private function card(int $x, string $title, string $headingFont, string $bodyFont, string $heroHex): array
    {
        return [
            'type' => 'box',
            'box' => ['x' => $x, 'y' => 160, 'w' => 360, 'h' => 400],
            'background' => self::WHITE,
            'border' => '1px #E4E2D9',
            'radius' => 16,
            'shadow' => '0 1px 2px #16150F14',
            'padding' => [32, 32, 32, 32],
            'layout' => ['display' => 'flex', 'gap' => 16],
            'children' => [
                $this->text('heading', $title, $headingFont, 22, 600, self::INK, [$x + 32, 192, 296, 30]) + ['level' => 3],
                $this->text('text', 'A short line of demo copy for this card.', $bodyFont, 16, 400, self::MUTED, [$x + 32, 236, 296, 48]),
                ['type' => 'box', 'box' => ['x' => $x + 32, 'y' => 300, 'w' => 40, 'h' => 4], 'background' => $heroHex],
            ],
        ];
    }

    // A text leaf. $box is [x, y, w, h]; $extra adds transform or tracking.
    /**
     * @param  array{int, int, int, int}  $box
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function text(string $type, string $text, string $font, int $size, int $weight, string $color, array $box, array $extra = []): array
    {
        return [
            'type' => $type,
            'text' => $text,
            'box' => ['x' => $box[0], 'y' => $box[1], 'w' => $box[2], 'h' => $box[3]],
            'style' => ['font' => $font, 'size' => $size, 'weight' => $weight, 'lineHeight' => (int) round($size * 1.3), 'tracking' => 0, 'color' => $color, ...$extra],
        ];
    }

    // A pill button. A filled one has a background; an outline one a border.
    /**
     * @param  array{int, int, int, int}  $box
     * @return array<string, mixed>
     */
    private function button(string $label, string $font, string $color, ?string $background, array $box, ?string $border = null): array
    {
        $style = ['font' => $font, 'size' => 15, 'weight' => 500, 'lineHeight' => 20, 'tracking' => 0, 'color' => $color, 'radius' => 9999, 'padding' => [12, 20, 12, 20]];
        if ($background !== null) {
            $style['background'] = $background;
        }
        if ($border !== null) {
            $style['border'] = $border;
        }

        return [
            'type' => 'button',
            'text' => $label,
            'box' => ['x' => $box[0], 'y' => $box[1], 'w' => $box[2], 'h' => $box[3]],
            'style' => $style,
        ];
    }

    // The private disk for masters, the same one the station API writes to.
    private function mastersDisk(): string
    {
        return (string) config('uigarage.publishing.masters_disk');
    }

    // ──────────────────────────────────────────────
    // 5. drawMaster()
    // ──────────────────────────────────────────────
    // A plain stand-in for a screenshot: one coloured band per section
    // with its name and three cards, so crops are easy to check by eye.
    /**
     * @param  array{int<0, 255>, int<0, 255>, int<0, 255>}  $heroColour
     * @param  positive-int  $cssHeight
     */
    private function drawMaster(string $name, array $heroColour, int $cssHeight): string
    {
        $scale = 2;
        $image = imagecreatetruecolor(1440 * $scale, $cssHeight * $scale);

        $ink = $this->colour($image, [22, 21, 15]);
        $white = $this->colour($image, [255, 255, 255]);
        $soft = $this->colour($image, [246, 246, 243]);
        $line = $this->colour($image, [228, 226, 217]);
        $hero = $this->colour($image, $heroColour);

        $fills = ['navbar' => $white, 'hero' => $hero, 'logo-cloud' => $soft, 'features-grid' => $white,
            'pricing-table' => $hero, 'faq' => $soft, 'footer' => $ink];

        $top = 0;
        foreach (self::BANDS as [$slug, $height]) {
            $y1 = $top * $scale;
            $y2 = ($top + $height) * $scale - 1;
            imagefilledrectangle($image, 0, $y1, 1440 * $scale, $y2, $fills[$slug]);

            // GD's built-in font is tiny, so the label is drawn on a small
            // image and scaled up to stay readable in the crops.
            $label = strtoupper("{$name} {$slug}");
            $text = imagecreatetruecolor(max(1, imagefontwidth(5) * strlen($label)), max(1, imagefontheight(5)));
            imagefill($text, 0, 0, $fills[$slug]);
            imagestring($text, 5, 0, 0, $label, $slug === 'footer' ? $white : $ink);
            imagecopyresized($image, $text, 120 * $scale, $y1 + 24 * $scale, 0, 0, imagesx($text) * 4, imagesy($text) * 4, imagesx($text), imagesy($text));
            imagedestroy($text);

            if ($height > 300) {
                for ($card = 0; $card < 3; $card++) {
                    $x1 = (120 + $card * 420) * $scale;
                    imagefilledrectangle($image, $x1, $y1 + 160 * $scale, $x1 + 360 * $scale, $y2 - 80 * $scale, $slug === 'footer' ? $ink : $white);
                    imagerectangle($image, $x1, $y1 + 160 * $scale, $x1 + 360 * $scale, $y2 - 80 * $scale, $line);
                }
            }

            $top += $height;
        }

        ob_start();
        imagepng($image);
        imagedestroy($image);

        return (string) ob_get_clean();
    }

    // GD answers false when it runs out of palette slots. That cannot
    // happen on a true-colour image, but failing loudly beats a black band.
    /**
     * @param  array{int<0, 255>, int<0, 255>, int<0, 255>}  $rgb
     */
    private function colour(\GdImage $image, array $rgb): int
    {
        $colour = imagecolorallocate($image, ...$rgb);

        if ($colour === false) {
            throw new \RuntimeException('Could not allocate a colour for the demo master.');
        }

        return $colour;
    }
}
