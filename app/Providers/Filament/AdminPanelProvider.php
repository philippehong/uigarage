<?php

/**
 * AdminPanelProvider
 *
 * Sets up the Filament admin at /admin, where editors and admins review
 * captured pages before anything is published.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. panel() - path, login, brand colour and font, resource discovery, middleware
 * ---------------------------------------------------------
 *
 * @see App\Models\User::canAccessPanel() - who may enter
 * @see DESIGN.md section 13             - Filament keeps its own components
 */

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    // ──────────────────────────────────────────────
    // 1. panel()
    // ──────────────────────────────────────────────
    // We only change what makes the admin feel like UI Garage (yellow brand,
    // General Sans) and leave Filament's own components alone, so upgrades
    // stay easy. Resources and pages are discovered from app/Filament, so a
    // new review screen needs no change here.
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('UI Garage')
            ->colors([
                'primary' => Color::hex('#ffda18'),
                'gray' => Color::Stone,
            ])
            ->font('General Sans', url: asset('fonts/general-sans.css'))
            ->darkMode()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->pages([
                Dashboard::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
