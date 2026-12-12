<?php

use App\Http\Controllers\Admin\MasterImageController;
use App\Http\Controllers\Billing\CheckoutController;
use App\Http\Controllers\Billing\PricingController;
use App\Http\Controllers\Billing\WelcomeController;
use App\Http\Controllers\Downloads\CleanDownloadController;
use App\Http\Controllers\Mcp\McpSetupController;
use App\Http\Controllers\Mcp\SkillDownloadController;
use App\Http\Controllers\PublicSite\FontController;
use App\Http\Controllers\PublicSite\FontIndexController;
use App\Http\Controllers\PublicSite\HomeController;
use App\Http\Controllers\PublicSite\LandingPageController;
use App\Http\Controllers\PublicSite\PageBrowseController;
use App\Http\Controllers\PublicSite\PageController;
use App\Http\Controllers\PublicSite\PageMarkdownController;
use App\Http\Controllers\PublicSite\SearchController;
use App\Http\Controllers\PublicSite\SectionTypeController;
use App\Http\Controllers\PublicSite\SiteBrowseController;
use App\Http\Controllers\PublicSite\SitemapController;
use App\Http\Controllers\PublicSite\StyleGuideController;
use App\Http\Controllers\PublicSite\StyleGuideDownloadController;
use App\Http\Controllers\PublicSite\WebsiteController;
use App\Http\Controllers\Saves\CollectionController;
use App\Http\Controllers\Saves\CollectionItemController;
use Illuminate\Support\Facades\Route;

// Public site (spec 002): pages are the way in. Sections have no URL of
// their own; they are anchors on their page (/sites/acme/home#hero).
Route::get('/', HomeController::class)->name('home');

// Search engines: the sitemap of indexable pages, and robots.txt that
// names it (spec 006 T039). public/robots.txt was removed for this.
Route::get('sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('robots.txt', [SitemapController::class, 'robots'])->name('robots');
// For AI answer engines (spec 011, US5).
Route::get('llms.txt', [SitemapController::class, 'llms'])->name('llms');
// The IndexNow key file, proof that pings come from us (spec 011).
Route::get('indexnow-key.txt', [SitemapController::class, 'indexNowKey'])->name('indexnow.key');
Route::get('pages', PageBrowseController::class)->name('pages.index');
Route::get('pages/{pageType:slug}', PageBrowseController::class)->name('pages.type');
Route::get('sites', SiteBrowseController::class)->name('sites.index');
// Landing pages for search (spec 011, US4): one filter, one clean URL.
Route::get('industries/{industry:slug}', [LandingPageController::class, 'industry'])->name('industries.show');
// Styles merged or removed in the 2026-12-12 tidy (spec 012) keep their
// old links working: merged ones go to the style that took over.
foreach (['clean' => '/styles/minimal', 'vintage' => '/styles/retro', 'startup' => '/styles/tech'] as $oldStyle => $target) {
    Route::permanentRedirect("styles/{$oldStyle}", $target);
}
foreach (['modern', 'dark-mode', 'monochrome', 'pastel', 'colorful', 'gradient'] as $oldStyle) {
    Route::permanentRedirect("styles/{$oldStyle}", '/pages');
}
Route::get('styles/{style:slug}', [LandingPageController::class, 'style'])->name('styles.show');
// Section type pages (spec 011, US7): "pricing table examples" and the like.
Route::get('sections', [SectionTypeController::class, 'index'])->name('sections.index');
Route::get('sections/{sectionType:slug}', [SectionTypeController::class, 'show'])->name('sections.show');
// Sites using one font (spec 006, US5). System fonts and fonts only on
// sites in review answer 404 in the controller.
// Browse fonts by category (spec 012). Before {font} so "category" is
// never read as a font slug.
Route::get('fonts', [FontIndexController::class, 'index'])->name('fonts.index');
Route::get('fonts/category/{category}', [FontIndexController::class, 'category'])
    ->where('category', '[a-z-]+')
    ->name('fonts.category');
Route::get('fonts/{font:slug}', FontController::class)->name('fonts.show');
Route::get('sites/{website:slug}', WebsiteController::class)->name('sites.show');

// Site style guide (spec 006). Declared before the page route, or
// "style-guide" would be read as a page slug. Staff only until launch.
Route::middleware('flag:style-guides')->group(function () {
    Route::get('sites/{website:slug}/style-guide', StyleGuideController::class)->name('sites.style-guide');
    Route::get('sites/{website:slug}/style-guide/{format}', StyleGuideDownloadController::class)
        ->middleware('throttle:downloads')
        ->whereIn('format', ['design-md', 'tailwind', 'css', 'json'])
        ->name('sites.style-guide.download');
});
// The Markdown twin for AI crawlers and agents (spec 011, FR-022).
// Declared first: the page route would read "pricing.md" as a slug.
Route::get('sites/{website:slug}/{page:slug}.md', PageMarkdownController::class)
    ->scopeBindings()
    ->name('sites.page.markdown');
Route::get('sites/{website:slug}/{page:slug}', PageController::class)
    ->scopeBindings()
    ->name('sites.page');

// Pro (spec 009, US1). Pricing is public once the flag is on. Buying
// needs a verified account; Checkout itself is hosted by Stripe.
Route::middleware('flag:pro-billing')->group(function () {
    Route::get('pricing', PricingController::class)->name('pricing');
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::post('pro/checkout', CheckoutController::class)->name('pro.checkout');
        Route::get('pro/welcome', WelcomeController::class)->name('pro.welcome');
    });
});

// Image downloads, free for everyone since spec 011 (Philippe, 2026-12-12).
// `section` is the full-resolution crop with the "Found on UI Garage"
// credit; `section-clean` has no credit and feeds Copy prompt; `page` is
// the full-page master. Throttled per IP (60 a minute, 1,000 a day, see
// AppServiceProvider) because the first request for a section makes a
// file, and to slow down bulk scraping.
Route::middleware('throttle:downloads')->prefix('downloads')->name('downloads.')->group(function () {
    Route::get('sections/{section}/{device}', [CleanDownloadController::class, 'section'])->whereNumber('section')->name('section');
    Route::get('sections/{section}/{device}/clean', [CleanDownloadController::class, 'cleanSection'])->whereNumber('section')->name('section-clean');
    Route::get('pages/{page}/{device}', [CleanDownloadController::class, 'page'])->whereNumber('page')->name('page');
});

// "Account" in the top bar. A stable address, whatever the first tab is.
Route::middleware('auth')->get('account', fn () => redirect('/settings/profile'))->name('account');

// Saves (spec 009, US3). Free for every member since spec 011: reading
// needs an account, changes need a verified email.
// Collections are private: the controllers answer 404 for anyone else's.
Route::middleware(['auth', 'flag:saves'])->prefix('saved')->name('saved.')->group(function () {
    Route::get('/', [CollectionController::class, 'index'])->name('index');
    Route::get('{collection}', [CollectionController::class, 'show'])->whereNumber('collection')->name('show');
    Route::middleware(['verified', 'throttle:60,1'])->group(function () {
        Route::post('/', [CollectionController::class, 'store'])->name('store');
        Route::patch('{collection}', [CollectionController::class, 'update'])->whereNumber('collection')->name('update');
        Route::delete('{collection}', [CollectionController::class, 'destroy'])->whereNumber('collection')->name('destroy');
        Route::post('{collection}/items', [CollectionItemController::class, 'store'])->whereNumber('collection')->name('items.store');
        Route::delete('{collection}/items', [CollectionItemController::class, 'destroy'])->whereNumber('collection')->name('items.destroy');
    });
});

// MCP setup (spec 009, US4). Anyone signed in can read how to connect and
// cut off a connected app; the tools themselves answer only for Pro.
Route::middleware(['auth', 'flag:mcp'])->prefix('mcp-setup')->name('mcp-setup.')->group(function () {
    Route::get('/', [McpSetupController::class, 'show'])->name('show');
    // The agent skill zip (spec 011, US3). Pro only, like the tools.
    Route::get('skill', SkillDownloadController::class)
        ->middleware(['pro', 'throttle:30,1'])
        ->name('skill');
    Route::delete('connections/{client}', [McpSetupController::class, 'disconnect'])
        ->middleware('throttle:30,1')
        ->where('client', '[A-Za-z0-9-]{1,80}')
        ->name('disconnect');
});

// Global search dialog (spec 005): JSON the dialog calls while a person
// types. Rate limited because every keystroke can call it.
Route::middleware('throttle:120,1')->prefix('search')->name('search.')->group(function () {
    Route::get('suggest', [SearchController::class, 'suggest'])->name('suggest');
    Route::get('preview', [SearchController::class, 'preview'])->name('preview');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // Sign-in lands here (Fortify home). The starter dashboard is gone, so
    // people go back to the site; Account is one click away in the top bar.
    Route::redirect('dashboard', '/')->name('dashboard');

    // Clean HD masters for the review screen. The controller also checks
    // the admin role: auth alone would let any member in.
    Route::get('review-media/pages/{page}/{device}', MasterImageController::class)
        ->whereIn('device', ['desktop', 'tablet', 'mobile'])
        ->name('review.master');
});

require __DIR__.'/settings.php';
