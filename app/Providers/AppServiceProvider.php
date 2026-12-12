<?php

namespace App\Providers;

use App\Services\Billing\BillingGateway;
use App\Services\Billing\StripeBillingGateway;
use App\Services\Descriptions\ClaudeDescriptionModel;
use App\Services\Descriptions\DescriptionModel;
use Carbon\CarbonImmutable;
use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Cashier\Cashier;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Descriptions come from Claude; tests bind a fake instead.
        $this->app->bind(DescriptionModel::class, ClaudeDescriptionModel::class);

        // Billing goes to Stripe; tests bind a fake (spec 009).
        $this->app->bind(BillingGateway::class, StripeBillingGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->registerFilamentAssets();

        // A failed renewal keeps Pro while Stripe retries the card, so one
        // expired card does not lock someone out mid-project (spec 009).
        Cashier::keepPastDueSubscriptionsActive();

        $this->configureRateLimits();
    }

    /**
     * MCP traffic gets its own buckets (spec 009, US4): 120 tool calls a
     * minute per person, and 600 image fetches a minute per person or IP,
     * since one get-page answer can hold a dozen image links. Free
     * downloads get a per-IP bucket (spec 011).
     */
    protected function configureRateLimits(): void
    {
        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute(120)->by('mcp:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('mcp-images', fn (Request $request) => Limit::perMinute(600)->by('mcp-images:'.$request->ip()));

        // Free downloads and Copy prompt images (spec 011, FR-002): enough
        // for a person browsing, too few to copy the whole library.
        RateLimiter::for('downloads', fn (Request $request) => [
            Limit::perMinute(60)->by('downloads-minute:'.$request->ip()),
            Limit::perDay(1000)->by('downloads-day:'.$request->ip()),
        ]);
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
