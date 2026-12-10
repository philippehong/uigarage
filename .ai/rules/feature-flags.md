<!-- rule-meta
description: Release flags with Laravel Pennant. Server enforces, React mirrors, flags get deleted after launch.
globs: ["app/Features/**", "routes/**", "resources/js/**"]
alwaysApply: false
-->

# Rule: Feature Flags

## Purpose

New customer-facing features ship dark behind a Laravel Pennant flag, open to staff first, then to everyone, then the flag is deleted. UI Garage has no workspaces, so a flag is checked against the signed-in user (or "guest").

This is a short version of Cromojo's rule. Port the full `ReleaseFlag` system (stages, beta groups, Filament admin) only when a second person needs beta access.

---

## Flag, Entitlement, Permission

| Word | Means | Lives in |
|---|---|---|
| **Flag** | Unreleased or rolling out. Temporary. | `app/Features/*` + Pennant |
| **Entitlement** | What Pro pays for (clean HD, MCP, downloads) | Cashier subscription checks, `pro` middleware |
| **Permission** | Who may do what (Admin, Editor) | Policies, Filament access |

Never use a flag for Pro features or for admin access.

---

## Creating a Flag

1. `php artisan pennant:feature PublicCollections`. One `final` class per flag in `app/Features`, with a kebab-case name, an owner and a remove-by date in its docblock.
2. Resolve it in the class: staff (Admin or Editor role) get `true`, everyone else `false`, until launch.
3. Enforce on the server: every route of the feature gets the flag middleware and answers **404** when off, never a redirect.
4. Mirror in React only to hide links, from the shared `active_flags` prop.
5. MCP tools for a flagged feature check the flag too, and answer "tool not found" when off.
6. Test both states: on (works) and off (404, hidden, job skips).

---

## Never

- Gate only in React. The server always enforces.
- Store answers with `Feature::activate()` for everyone. Launch by changing the class, then delete the flag.
- Add an `*_ENABLED` env var to release a customer feature. Env vars are for ops switches.

---

## Removing a Flag

Once at "everyone" and stable for a week: delete the checks, the class, the `FLAG_NAMES` entry, and update the tests.
