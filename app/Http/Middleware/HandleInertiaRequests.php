<?php

/**
 * Shares account state, release flags and admin navigation with Inertia.
 * 1. version() and share() provide the common page props.
 * 2. adminToolbar() links verified admins to the current Filament record.
 */

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Websites\WebsiteResource;
use App\Models\User;
use App\Services\Billing\BillingStatus;
use App\Support\ReleaseFlags;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $user = $user instanceof User ? $user : null;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                // Pro unlocks style guide parts and copies (spec 006).
                'is_pro' => $user?->isPro() ?? false,
                // "staff", "pro" or "free" (null for visitors): the top bar
                // shows a Pro badge or a Pricing link from it (spec 009).
                'plan' => BillingStatus::plan($user),
            ],
            // Release flags that are on for this person. React only uses
            // them to hide links; routes enforce them on the server.
            'adminToolbar' => fn () => $this->adminToolbar($request, $user),
            'active_flags' => ReleaseFlags::all($user),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    // Use the bound record so identical page slugs on different sites open the right editor.
    /** @return array<string, mixed>|null */
    private function adminToolbar(Request $request, ?User $user): ?array
    {
        if ($user?->role !== UserRole::Admin || ! $user->hasVerifiedEmail()) {
            return null;
        }

        $edit = match ($request->route()?->getName()) {
            'sites.page' => ['label' => 'Edit page', 'href' => PageResource::getUrl('review', ['record' => $request->route('page')], panel: 'admin')],
            'sites.show', 'sites.style-guide' => ['label' => 'Edit site', 'href' => WebsiteResource::getUrl('edit', ['record' => $request->route('website')], panel: 'admin')],
            default => null,
        };

        return ['dashboard' => route('filament.admin.pages.dashboard'), 'edit' => $edit];
    }
}
