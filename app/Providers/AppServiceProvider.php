<?php

namespace App\Providers;

use App\Services\Descriptions\ClaudeDescriptionModel;
use App\Services\Descriptions\DescriptionModel;
use Carbon\CarbonImmutable;
use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Descriptions come from Claude; tests bind a fake instead.
        $this->app->bind(DescriptionModel::class, ClaudeDescriptionModel::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->registerFilamentAssets();
    }

    /**
     * The review screen's cut editor (spec 007) is an Alpine component
     * that Filament loads only on pages that use it (x-load). The source
     * lives in resources/js/filament; `php artisan filament:assets` copies
     * it to public/js/app/components, which is committed.
     */
    protected function registerFilamentAssets(): void
    {
        FilamentAsset::register([
            AlpineComponent::make('cut-editor', resource_path('js/filament/cut-editor.js')),
        ], package: 'app');
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
