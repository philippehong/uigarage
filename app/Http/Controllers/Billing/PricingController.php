<?php

/**
 * PricingController
 *
 * The public pricing page (spec 009, FR-003): Free vs Pro, monthly or
 * yearly, and the FAQ. The buy button's target depends on who is looking.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. __invoke() - plans, amounts, the viewer's plan and head tags
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/pricing.tsx
 */

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Billing\BillingStatus;
use App\Support\Billing\ProPlans;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PricingController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. __invoke()
    // ──────────────────────────────────────────────
    // `viewer` decides the button: "guest" signs up first, "free" starts
    // Checkout, "pro" and "staff" go to Billing instead of buying twice.
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('pricing', [
            'prices' => ProPlans::forDisplay(),
            'viewer' => BillingStatus::plan($user instanceof User ? $user : null) ?? 'guest',
            'seo' => [
                'title' => 'Pricing',
                'description' => 'Browse UI Garage free. Pro adds MCP for Claude and other agents, style guide downloads, saves and clean HD images.',
                'canonical' => route('pricing'),
                'noindex' => false,
                'image' => null,
                'breadcrumbs' => [
                    ['label' => 'Home', 'href' => route('home')],
                    ['label' => 'Pricing', 'href' => null],
                ],
            ],
        ]);
    }
}
