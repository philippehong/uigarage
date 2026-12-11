# Research: Pro paywall

## 1. Payment flow
- **Decision**: Stripe Checkout (`$user->newSubscription('pro', $priceId)->checkout([...])`) for buying, Customer Portal (`$user->redirectToBillingPortal()`) for changes, invoices and cancelling.
- **Rationale**: No card form to build or secure; SCA, receipts and plan switches come free. Matches the mockup.
- **Alternatives**: Stripe Elements in app (more code, PCI scope); Paddle/Lemon Squeezy (merchant of record, but Cashier Stripe is already installed and Cromojo uses Stripe).

## 2. Who is Pro
- **Decision**: `isPro() = role->canUseAdmin() || subscribed('pro')`, where Cashier's `subscribed()` already covers active, grace period and (with `Cashier::keepPastDueSubscriptionsActive()`) past due.
- **Rationale**: One check, one place (FR-001). Staff never need a card.
- **Alternatives**: A cached `is_pro` column (drifts from Stripe; rejected).

## 3. Fast Pro after payment
- **Decision**: Webhooks keep state current; the Checkout success URL also calls `syncStripeStatus()` on the subscription by session id so the welcome page is right even if the webhook is late.
- **Rationale**: SC-002 (10 s).

## 4. Release flags while testing
- **Decision**: Flags `pro-billing`, `saves`, `mcp`: on for staff; outside production also on for any signed-in account.
- **Rationale**: Pennant uses the array store, so flags can't be switched per account at run time. Staff are already Pro and never see Checkout, so Philippe needs a member account to test buying.

## 5. MCP sign-in
- **Decision**: `laravel/mcp` `Mcp::oauthRoutes()` (discovery + dynamic client registration) with Passport, `Mcp::web('/mcp', UiGarageServer::class)->middleware(['auth:api', 'throttle:mcp'])`. Allow screen from `vendor:publish --tag=mcp-views`, restyled with inline styles to DESIGN.md.
- **Rationale**: Claude, Cursor and ChatGPT all support remote MCP with OAuth; no key to paste (SC-003).
- **Alternatives**: Personal access tokens (copy-paste, leak risk); Sanctum (no OAuth discovery).

## 6. Non-Pro on MCP
- **Decision**: Sign-in allowed; every tool returns `Response::text('MCP needs UI Garage Pro. ...')` with the pricing URL. Tools also check the `mcp` flag for the token's owner.
- **Rationale**: Clear message inside the agent, instead of a failed OAuth the person can't read.

## 7. Image links over MCP
- **Decision**: `URL::temporarySignedRoute('mcp.image', now()->addDay(), [...])` to a controller that streams the clean HD file from storage. No storage paths in responses.
- **Rationale**: FR-020; links work in any agent without auth headers, expire after 24 h.
- **Alternatives**: S3 presigned URLs (no S3 yet, local disks per PR #6).

## 8. Rate limit
- **Decision**: `RateLimiter::for('mcp', fn ($r) => Limit::perMinute(120)->by($r->user()?->id))`.

## 9. Saved state on the page view
- **Decision**: `SavedState::for($user, $page)` runs one query over `collection_items` joined to the user's collections for the page id and its section ids, returns `{page: [collectionIds], sections: {id: [collectionIds]}}`.
- **Rationale**: FR-016, no N+1.

## 10. Clean downloads (US5)
- **Decision**: Download endpoints check `isPro()` server side and serve the HD master crop without the footer; others keep today's footer file. The clean URL is built only inside the Pro branch.
