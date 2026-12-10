<!-- rule-meta
description: Security and validation guardrails. AI MUST follow these rules when writing any code that handles user input, authentication, authorization, database queries, or external data. Violations are treated as bugs.
alwaysApply: true
-->

# Rule: Security & Validation Guardrails

## Purpose

UI Garage handles customer payment data (Stripe), MCP access tokens (Passport) and AI provider keys. Security mistakes here are business-ending. AI MUST follow these guardrails on every piece of code it writes.

---

## 1. Input Validation

### Always Use Form Requests

Every `POST`, `PUT`, `PATCH`, and `DELETE` controller action MUST use a dedicated Form Request class. No inline validation in controllers.

```php
// WRONG — never do this
public function store(Request $request)
{
    $request->validate(['domain' => 'required']);
}

// RIGHT — always do this
public function store(StoreSiteRequest $request)
{
    // Validation already handled by the Form Request
}
```

### Validation Rules

- **Always validate type, format, and bounds.** Not just `required` — add `string`, `max:255`, `url`, `email`, `integer`, `min:0`, etc.
- **Use `exists:` and `unique:` rules** for foreign keys and unique fields.
- **Sanitise user-provided URLs and domains.** Strip protocols, trailing slashes, and whitespace. Validate format.
- **Never trust frontend-provided IDs.** Always verify ownership in the backend (see Authorization below).

---

## 2. Authorization

### Scope Everything to the Authenticated User

Every query that returns user-specific data MUST be scoped to the authenticated user. Never fetch by ID alone.

```php
// WRONG — any user could access any site by guessing the ID
$site = Site::findOrFail($id);

// RIGHT — scoped to the authenticated user
$site = $request->user()->sites()->findOrFail($id);
```

### Use Policies

For any action beyond basic CRUD, use Laravel Policies:
- `view`, `update`, `delete` → always check ownership
- Team/shared resources → check role and permissions
- Admin-only actions → gate behind middleware

### Middleware

- All authenticated routes MUST use `auth` middleware.
- All Stripe webhook routes MUST use signature verification middleware.
- API token routes MUST use `auth:sanctum` or equivalent.

---

## 3. Database Security

### No Raw Queries

Never use `DB::raw()`, `DB::select()`, or raw SQL strings with user input. Use Eloquent or the query builder, which handle parameterisation automatically.

```php
// WRONG — SQL injection risk
DB::select("SELECT * FROM sites WHERE domain = '$domain'");

// RIGHT
Site::where('domain', $domain)->first();
```

### Mass Assignment

- Every model MUST have `$fillable` defined. Never use `$guarded = []`.
- Only include fields the user is allowed to set. Never include `user_id`, `role`, `is_admin`, or similar fields in `$fillable`.

---

## 4. Frontend Security

### Escape Output

Inertia + React handle XSS by default (JSX escapes output). But watch for:
- **`dangerouslySetInnerHTML`** — NEVER use this with user-provided content. If you must render HTML, sanitise with DOMPurify first.
- **URL injection** — Validate any user-provided URLs before rendering them in `href` or `src` attributes.

### Sensitive Data in Props

- Never pass sensitive data (API keys, tokens, full Stripe objects) as Inertia page props.
- Only send what the frontend needs to render. Transform and filter in the controller.

---

## 5. API & Webhook Security

### Stripe Webhooks

- MUST verify the webhook signature using `Stripe-Signature` header.
- MUST use idempotency checks — don't process the same event twice.
- MUST handle events asynchronously (queue jobs) for long-running operations.

### OAuth and API Tokens (Passport for MCP, station token)

- Store tokens encrypted in the database (`encrypted` cast on the model attribute).
- Handle token refresh transparently — never expose refresh tokens to the frontend.
- Log failed token refreshes for debugging but never log the token values.

### External API Calls

- Always set timeouts on HTTP client calls (`Http::timeout(15)`).
- Always wrap in try/catch and handle failures gracefully.
- Rate limit outbound API calls where required (Anthropic and OpenAI batch limits, and our own MCP endpoints per user).

---

## 6. Environment & Secrets

- Never hardcode API keys, secrets, or credentials in code. Always use `.env` and `config()`.
- Never log sensitive values (tokens, keys, passwords, full Stripe responses containing card info).
- Never commit `.env` files. Verify `.gitignore` includes it.

---

## Pre-Commit Mental Checklist

Before finishing any code, verify:

- [ ] All user input is validated via Form Requests
- [ ] All queries are scoped to the authenticated user
- [ ] No raw SQL with user input
- [ ] No sensitive data exposed to the frontend
- [ ] External API calls have timeouts and error handling
- [ ] Webhooks verify signatures
- [ ] No hardcoded secrets
- [ ] No `dangerouslySetInnerHTML` with unescaped user content

**If any box is unchecked, fix it before considering the task done.**
