<!-- rule-meta
description: Laravel backend conventions and patterns
globs: ["**/*.php"]
alwaysApply: false
-->

# Laravel Conventions

## Architecture Patterns
This project uses Laravel with the following conventions. When writing or modifying PHP code, follow these patterns:

### Controllers
- Controllers should be **thin**. They receive the request, delegate to a service or action class, and return a response.
- Use **Form Requests** for all validation — never validate inline in the controller.
- Use **API Resources / Inertia responses** for output — never return raw Eloquent models from controllers.
- Name controller methods using Laravel's resource conventions: `index`, `show`, `store`, `update`, `destroy`.

### Service Classes
- Business logic belongs in service classes under `App\Services\`.
- Services should be injected via constructor injection, not instantiated directly.
- When writing a new service, explain in the class docblock what domain it covers and why it exists as a separate service.

### Models
- Keep models focused on relationships, scopes, accessors/mutators, and casts.
- Business logic should NOT live in models — use services instead.
- Always define `$fillable` or `$guarded`. Prefer `$fillable` for explicitness.
- Use scope methods for reusable query logic (e.g. `scopeActive`, `scopeForSite`).

### Migrations
- Migrations must be reversible — always implement the `down()` method.
- Add a comment at the top of each migration explaining what it does and why the schema change is needed.
- Use descriptive migration names: `create_conversion_events_table`, not `update_table_3`.

### Routing
- Use route model binding wherever possible.
- Group routes logically with middleware and prefixes.
- Name every route — no unnamed routes.

### Error Handling
- Use custom exception classes for domain-specific errors (e.g. `SiteNotFoundException`, `StripeWebhookFailedException`).
- Never catch `\Exception` generically unless re-throwing or logging with context.

## Testing
- **Tests are mandatory** for every controller, service, job, form request, and policy you add or change. See `.ai/rules/testing.md`.
- Feature tests for HTTP/controllers; unit tests for services and isolated logic.
- Every controller action needs happy path + validation + authorization tests.
- Pair Inertia controller changes with frontend Vitest tests when the React page changes.

## Inertia-Specific
- Return Inertia responses from controllers using `Inertia::render()`.
- Pass only the data the page needs — avoid passing entire models with all relationships.
- Use Laravel's `only()` or API Resources to shape the data before passing to Inertia.
- Shared data (auth user, flash messages) should go through `HandleInertiaRequests` middleware.
