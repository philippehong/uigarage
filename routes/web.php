<?php

use App\Http\Controllers\Admin\MasterImageController;
use App\Http\Controllers\PublicSite\HomeController;
use App\Http\Controllers\PublicSite\PageBrowseController;
use App\Http\Controllers\PublicSite\PageController;
use App\Http\Controllers\PublicSite\SiteBrowseController;
use App\Http\Controllers\PublicSite\WebsiteController;
use Illuminate\Support\Facades\Route;

// Public site (spec 002): pages are the way in. Sections have no URL of
// their own; they are anchors on their page (/sites/acme/home#hero).
Route::get('/', HomeController::class)->name('home');
Route::get('pages', PageBrowseController::class)->name('pages.index');
Route::get('pages/{pageType:slug}', PageBrowseController::class)->name('pages.type');
Route::get('sites', SiteBrowseController::class)->name('sites.index');
Route::get('sites/{website:slug}', WebsiteController::class)->name('sites.show');
Route::get('sites/{website:slug}/{page:slug}', PageController::class)
    ->scopeBindings()
    ->name('sites.page');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // Clean HD masters for the review screen. The controller also checks
    // the admin role: auth alone would let any member in.
    Route::get('review-media/pages/{page}/{device}', MasterImageController::class)
        ->whereIn('device', ['desktop', 'tablet', 'mobile'])
        ->name('review.master');
});

require __DIR__.'/settings.php';
