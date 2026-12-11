<?php

/**
 * LogStripeWebhook
 *
 * Writes one log line per Stripe webhook Cashier handled, with the event
 * type and ids only (spec 009, FR-006). Never the payload: it holds
 * names, emails and card details.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. handle() - log type, event id and customer id
 * ---------------------------------------------------------
 */

namespace App\Listeners\Billing;

use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Events\WebhookHandled;

class LogStripeWebhook
{
    // ──────────────────────────────────────────────
    // 1. handle()
    // ──────────────────────────────────────────────
    public function handle(WebhookHandled $event): void
    {
        Log::info('Stripe webhook handled', [
            'type' => $event->payload['type'] ?? null,
            'event_id' => $event->payload['id'] ?? null,
            'customer' => $event->payload['data']['object']['customer'] ?? null,
        ]);
    }
}
