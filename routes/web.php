<?php

use App\Http\Controllers\Admin\MasterImageController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // Clean HD masters for the review screen. The controller also checks
    // the admin role: auth alone would let any member in.
    Route::get('review-media/pages/{page}/{device}', MasterImageController::class)
        ->whereIn('device', ['desktop', 'tablet', 'mobile'])
        ->name('review.master');
});

require __DIR__.'/settings.php';
