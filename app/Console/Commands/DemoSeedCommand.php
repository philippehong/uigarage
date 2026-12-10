<?php

/**
 * DemoSeedCommand
 *
 * `php artisan demo:seed` fills a local database with fake websites so the
 * review screen and the public pages can be tried without the Mac mini.
 * It draws simple full-page masters with GD, publishes three websites
 * through the real review flow, and leaves one waiting in the review queue.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle()          - environment check, admin user, demo websites
 * 2. createAdmin()     - verified admin account to log in with
 * 3. createWebsite()   - website, home page, capture and sections
 * 4. drawMaster()      - the fake full-page screenshot (PNG)
 *    mastersDisk()     - private disk name from config
 *    colour()          - allocate a GD colour or fail
 * ---------------------------------------------------------
 *
 * @see App\Services\Review\PageReviewService - approve() publishes like an editor would
 * @see App\Jobs\PublishPageJob                - makes the public WebP images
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
    public function handle(PageReviewService $review): int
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

            $page = $this->createWebsite($index, $domain, $name, $heroColour);

            // approve() is the same call the Approve button makes, so the
            // public images are built by the real PublishPageJob.
            if ($publish) {
                $review->approve($page, $admin);
            }

            $this->info($publish ? "Published {$domain}" : "Added {$domain} to the review queue");
        }

        $this->newLine();
        $this->line('Log in at /login with demo-admin@example.test / password');
        $this->line('Review queue: /admin   Public pages: /sections');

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
    // page, one desktop capture with the master on the private disk, and
    // one section per band. The page ends in review, like a real capture.
    /**
     * @param  array{int<0, 255>, int<0, 255>, int<0, 255>}  $heroColour
     */
    private function createWebsite(int $index, string $domain, string $name, array $heroColour): Page
    {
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
                'palette' => [['hex' => '#16150f', 'share' => 0.5], ['hex' => '#ffffff', 'share' => 0.3], ['hex' => sprintf('#%02x%02x%02x', ...$heroColour), 'share' => 0.2]],
            ]);
            $section->styles()->attach($styles[($position + $index) % $styles->count()]);
            $section->colorBuckets()->attach($hues[($position + $index) % $hues->count()], ['role' => 'accent']);
            $top += $height;
        }

        $page->forceFill(['status' => PageStatus::InReview, 'submitted_at' => now()])->save();

        return $page->refresh();
    }

    // The private disk for masters, the same one the station API writes to.
    private function mastersDisk(): string
    {
        return (string) config('uigarage.publishing.masters_disk');
    }

    // ──────────────────────────────────────────────
    // 4. drawMaster()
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
