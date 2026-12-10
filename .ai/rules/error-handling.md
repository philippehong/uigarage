<!-- rule-meta
description: Standardized error handling patterns for backend API calls, frontend form submissions, and React component failures.
alwaysApply: true
-->

# Rule: Error Handling Patterns

## Purpose

Every external call can fail. Every form submission can be rejected. Every component can crash. This rule defines how errors are caught, surfaced, and recovered from — so the user never sees a white screen or a silent failure.

---

## Backend (PHP / Laravel)

### External API Calls (Anthropic, OpenAI, Stripe, R2 storage)

Every outbound HTTP call MUST follow this pattern:

```php
try {
    $response = Http::timeout(15)
        ->retry(2, 100)
        ->withToken($token)
        ->get($url);

    if ($response->failed()) {
        Log::warning('Anthropic API returned error', [
            'status' => $response->status(),
            'page_id' => $page->id,
            'url' => $url,
        ]);

        throw new AnthropicApiException("Anthropic returned {$response->status()}");
    }

    return $response->json();
} catch (ConnectionException $e) {
    Log::error('Anthropic API connection failed', [
        'page_id' => $page->id,
        'error' => $e->getMessage(),
    ]);

    throw new AnthropicApiException('Connection to Anthropic failed', 0, $e);
}
```

**Rules:**
- Always set `->timeout(15)` — never allow unbounded HTTP calls.
- Always set `->retry(2, 100)` for transient failures (adjust count/delay per API).
- Catch **specific** exceptions (`ConnectionException`, `RequestException`), not bare `\Exception`.
- Log **context** (which site, which user, which endpoint) but **never log tokens, keys, or credentials**.
- Throw a **domain-specific exception** (`AnthropicApiException`, `StripeApiException`, `StorageException`) so callers can handle it meaningfully.

### Controller Error Responses

Controllers should catch domain exceptions and return appropriate responses:

```php
try {
    $result = $this->tagger->tagPage($page);
} catch (AnthropicApiException $e) {
    return back()->with('error', 'Unable to tag this page. Please try again.');
}
```

- Never expose raw exception messages to the user — they may contain internal details.
- Use flash messages (`with('error', ...)`) for Inertia pages so the Sonner toast pattern handles display.
- For API endpoints, return structured JSON: `response()->json(['error' => 'message'], 500)`.

### Queue Job Failures

Jobs that call external APIs MUST:
- Set `$tries` and `$backoff` properties.
- Implement `failed()` to log the failure with context.
- Never silently swallow exceptions — if the job can't retry, it should log and alert.

---

## Frontend (React / TypeScript)

### Form Submissions with `useForm()`

Every `useForm()` submission MUST handle both success and error states:

```tsx
const { post, processing, errors } = useForm({ domain: '' });

const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();

    post(route('sites.store'), {
        onSuccess: () => {
            toast.success('Site created successfully.');
        },
        onError: (errors) => {
            // Field-level errors are shown inline via `errors.fieldName`
            // Show a generic toast only for non-field errors
            if (errors[0]) {
                toast.error(errors[0]);
            }
        },
    });
};
```

**Rules:**
- Always provide `onError` — never assume submissions succeed.
- Disable submit buttons while `processing` is true to prevent double-submission.
- Display field-level errors inline below the input (see `DESIGN.md`).
- Use Sonner `toast.error()` for non-field errors.

### Flash Messages

Every page with form submissions must handle server flash messages:

```tsx
useEffect(() => {
    if (flash?.success) toast.success(flash.success);
    if (flash?.error) toast.error(flash.error);
}, [flash]);
```

### Data Loading States

When a page receives data from Inertia props, handle the possibility of empty or missing data:

```tsx
// Don't assume data exists
{sites.length > 0 ? (
    <SiteTable sites={sites} />
) : (
    <EmptyState message="No sites yet." />
)}
```

### React Error Boundaries

For pages with complex rendering logic (charts, tables with dynamic data, third-party widgets), wrap content in an error boundary so a single component crash doesn't white-screen the entire app.

If no error boundary component exists yet, create one at `resources/js/Components/ErrorBoundary.tsx` using React's `componentDidCatch` lifecycle or a library like `react-error-boundary`.

---

## What NOT To Do

| Anti-Pattern | Why It's Bad | Do This Instead |
|---|---|---|
| `catch (\Exception $e) { }` (empty catch) | Silently swallows all errors, impossible to debug | Catch specific types, log with context |
| `catch (e) { console.log(e) }` | Error vanishes in production, user sees nothing | Show a toast or fallback UI |
| `as any` to silence a type error | Hides the real bug, will crash at runtime | Fix the type, use `unknown` + narrowing |
| Raw exception message in UI | Exposes internals ("SQLSTATE[23000]: Integrity constraint...") | Return a user-friendly message |
| No timeout on HTTP calls | A slow third-party API blocks the entire request/job | Always set `->timeout(15)` |
