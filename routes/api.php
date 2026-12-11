<?php

/**
 * API routes
 *
 * Station API: the Mac mini pulls work and sends captures here. Every route
 * needs a station token.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Station API - next, register page, upload master, result, failure, finish
 * ---------------------------------------------------------
 *
 * @see specs/001-first-real-slice/contracts/station-api.md - the contract
 */

use App\Http\Controllers\Station\MasterUploadController;
use App\Http\Controllers\Station\NextWebsiteController;
use App\Http\Controllers\Station\PageFailureController;
use App\Http\Controllers\Station\PageResultController;
use App\Http\Controllers\Station\RegisterPageController;
use App\Http\Controllers\Station\WebsiteFinishController;
use App\Http\Controllers\Station\WebsiteIconController;
use Illuminate\Support\Facades\Route;

// ──────────────────────────────────────────────
// 1. Station API
// ──────────────────────────────────────────────
Route::prefix('station')->name('station.')->middleware('auth.station')->group(function () {
    Route::post('next', NextWebsiteController::class)->name('next');
    Route::post('websites/{website}/pages', RegisterPageController::class)->name('pages.register');
    Route::post('websites/{website}/finish', WebsiteFinishController::class)->name('websites.finish');
    Route::post('websites/{website}/icon', WebsiteIconController::class)->name('websites.icon');
    Route::post('pages/{page}/masters/{device}', MasterUploadController::class)
        ->whereIn('device', ['desktop', 'tablet', 'mobile'])
        ->name('pages.master');
    Route::post('pages/{page}/result', PageResultController::class)->name('pages.result');
    Route::post('pages/{page}/failure', PageFailureController::class)->name('pages.failure');
});
