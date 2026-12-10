<!-- rule-meta
description: Code commenting standards, table of contents, and general code style
globs: ["**/*.php", "**/*.tsx", "**/*.jsx", "**/*.ts", "**/*.js"]
alwaysApply: true
-->

# Coding Standards

## Table of Contents (MANDATORY)
Every file must start with a comment block that acts as a table of contents. This should list:
- The file's purpose (one sentence)
- Each section, function, or component in the file with a brief description
- Any important dependencies or relationships to other files

### PHP Example
```php
<?php

/**
 * SubscriptionController
 *
 * Handles subscription lifecycle for UI Garage users.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. index()          — List all subscriptions for the authenticated user
 * 2. store()          — Create a new subscription via Stripe Checkout
 * 3. update()         — Change plan or billing cycle
 * 4. destroy()        — Cancel a subscription (soft cancel at period end)
 * 5. webhookHandler() — Process incoming Stripe webhook events
 * ---------------------------------------------------------
 *
 * @see App\Services\StripeService  — Stripe API wrapper used here
 * @see App\Models\Subscription     — Eloquent model for subscriptions
 */
```

### React/TypeScript Example
```tsx
/**
 * ConversionHealthTable
 *
 * Displays a per-site table of monitored forms and their health status.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types & Interfaces   — Props, form health data shape
 * 2. ConversionHealthTable — Main component
 * 3. StatusBadge           — Inline status indicator
 * 4. RevenueImpact         — Revenue impact callout cell
 * 5. Helpers               — Formatting and sorting utilities
 * ---------------------------------------------------------
 *
 * Dependencies: shadcn/ui Table, Badge components
 * Data source: /api/sites/{siteId}/conversion-health
 */
```

## Section Comments (MANDATORY)
- Every logical section of code must have a comment explaining **what** it does and **why**.
- Group related lines under a section comment. Don't comment every single line — comment logical blocks.
- Use `// ──────────────────` dividers between major sections for visual separation.

### Example
```php
// ──────────────────────────────────────────────
// 1. Validate and Normalise Input
// ──────────────────────────────────────────────
// We use a Form Request for validation, but we also normalise the URL
// here because submissions and the capture station may store URLs in different formats
// (trailing slash, www vs non-www). Normalising early prevents
// mismatches downstream.
$validated = $request->validated();
$validated['url'] = UrlNormaliser::normalise($validated['url']);
```

## Inline Comments (MANDATORY)
- Use inline comments sparingly — only when the **why** isn't obvious from the code.
- Explain the meaning of each line of code like you were explaining someone who doesn't know how to code. 
- Never comment what the code literally does (e.g. `// increment counter` above `$counter++`). Instead, explain why the increment matters in context.

## General Style 
- Prefer clarity over cleverness. If a more verbose approach is easier to understand, use it.
- Name variables and functions descriptively enough that they reduce the need for comments.
- Keep functions short and single-purpose. If a function needs more than 3 section comments, it's probably doing too much — consider extracting.
