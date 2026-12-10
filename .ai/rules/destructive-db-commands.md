<!-- rule-meta
description: Never run destructive database or Docker commands without explicit user approval. Blocks accidental migrate:fresh on dev DB.
alwaysApply: true
-->

# Rule: Destructive Database and Docker Commands

## Purpose

Local dev data lives in the `uigarage` MySQL database. Accidental `migrate:fresh` or volume wipes are painful and hard to undo. This rule keeps agents and developers from running destructive commands casually.

---

## Never Run Without Explicit User Approval

- `php artisan migrate:fresh`
- `php artisan migrate:refresh`
- `php artisan db:wipe`
- `docker compose down -v` (removes the MySQL and Redis volumes)
- Bootstrapping Laravel via `php -r` and calling destructive Artisan commands

---

## Safe Patterns

| Task | Command |
|------|---------|
| Run tests | `./vendor/bin/sail artisan test` or `php artisan test` (uses the `testing` DB via `phpunit.xml`) |
| Apply migrations on dev | `php artisan migrate` |
| Intentional reset | Ask first, then `php artisan migrate:fresh --seed`, and warn that all dev data will be deleted |

TODO: port Cromojo's `DestructiveDatabaseCommandGuard` and the backup scripts once the app has real data worth protecting.

---

## Agent Checklist

1. Never use `migrate:fresh` to "fix" a test. Use `php artisan test` so PHPUnit targets the `testing` database.
2. If the user asks for a full reset, warn that all dev data will be deleted, then run it.
