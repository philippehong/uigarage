<?php

use App\Http\Controllers\Admin\MasterImageController;
use App\Http\Controllers\PublicSite\SectionController;
use App\Http\Controllers\PublicSite\SectionHubController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// Public gallery (spec 001). Slugs are the public URL, ids never show.
Route::get('sections', SectionHubController::class)->name('sections.index');
Route::get('sections/{type:slug}', SectionHubController::class)->name('sections.type');
Route::get('sites/{website:slug}/{page:slug}/{section:slug}', SectionController::class)
    ->scopeBindings()
    ->name('sections.show');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // Clean HD masters for the review screen. The controller also checks
    // the admin role: auth alone would let any member in.
    Route::get('review-media/pages/{page}/{device}', MasterImageController::class)
        ->whereIn('device', ['desktop', 'tablet', 'mobile'])
        ->name('review.master');
});

require __DIR__.'/settings.php';
