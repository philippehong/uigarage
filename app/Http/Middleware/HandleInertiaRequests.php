<?php

namespace App\Http\Middleware;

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
            'active_flags' => ReleaseFlags::all($user),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
