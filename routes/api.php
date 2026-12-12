<?php

/**
 * API routes
 *
 * Station API: the Mac mini pulls work and sends captures here. Every route
 * needs a station token.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Station API - next, register page, upload master, result, failure, finish,
 *    then the AI steps (ai-tasks and their answers)
 * ---------------------------------------------------------
 *
 * @see specs/001-first-real-slice/contracts/station-api.md - the contract
 */

use App\Http\Controllers\Station\MasterUploadController;
use App\Http\Controllers\Station\NextWebsiteController;
use App\Http\Controllers\Station\PageFailureController;
use App\Http\Controllers\Station\PageResultController;
use App\Http\Controllers\Station\RegisterPageController;
use App\Http\Controllers\Station\StationAiController;
use App\Http\Controllers\Station\WebsiteFinishController;
use Illuminate\Support\Facades\Route;

// ──────────────────────────────────────────────
// 1. Station API
// ──────────────────────────────────────────────
Route::prefix('station')->name('station.')->middleware('auth.station')->group(function () {
    Route::post('next', NextWebsiteController::class)->name('next');
    Route::post('websites/{website}/pages', RegisterPageController::class)->name('pages.register');
    Route::post('websites/{website}/finish', WebsiteFinishController::class)->name('websites.finish');
    Route::post('pages/{page}/masters/{device}', MasterUploadController::class)
        ->whereIn('device', ['desktop', 'tablet', 'mobile'])
        ->name('pages.master');
    Route::post('pages/{page}/result', PageResultController::class)->name('pages.result');
    Route::post('pages/{page}/failure', PageFailureController::class)->name('pages.failure');
    // The AI steps after a website, run on the station (StationAiController).
    Route::post('websites/{website}/ai-tasks', [StationAiController::class, 'tasks'])->name('websites.ai-tasks');
    Route::post('websites/{website}/autofill-answer', [StationAiController::class, 'autofillAnswer'])->name('websites.autofill-answer');
    Route::post('pages/{page}/type-check-answer', [StationAiController::class, 'typeCheckAnswer'])->name('pages.type-check-answer');
    Route::post('websites/{website}/font-categories-answer', [StationAiController::class, 'fontCategoriesAnswer'])->name('websites.font-categories-answer');
});
