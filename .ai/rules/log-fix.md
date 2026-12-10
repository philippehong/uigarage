<!-- rule-meta
description: After solving any bug or debugging session, AI MUST log the fix to the appropriate lessons-learned file. This is NON-NEGOTIABLE.
alwaysApply: true
-->

# Rule: Log Every Fix

## When This Applies
After ANY of the following:
- A bug is identified and fixed
- An unexpected behaviour is explained and resolved
- A workaround is found for a library/framework limitation
- A configuration issue is solved
- A "gotcha" is discovered (something that was confusing or non-obvious)

## Where To Log

Route the entry to the correct file based on the domain:

| Domain | File |
|--------|------|
| Laravel, PHP, Eloquent, migrations, queues | `.ai/rules/lessons-laravel.md` |
| React, hooks, state, TypeScript, frontend logic | `.ai/rules/lessons-react.md` |
| Inertia.js, page props, shared data, routing bridge | `.ai/rules/lessons-inertia.md` |
| Tailwind CSS, styling, responsive | `.ai/rules/lessons-tailwind.md` |
| Filament admin panel (/admin): pages, tables, actions, Filament views and tests | `.ai/rules/lessons-filament.md` |
| Stripe, webhooks, payments, Cashier | `.ai/rules/lessons-stripe.md` |
| Capture (Playwright), Anthropic, OpenAI, MCP, OAuth, external APIs | `.ai/rules/lessons-apis.md` |
| Docker, Sail, Hetzner, Forge, deployment, servers | `.ai/rules/lessons-infra.md` |
| Anything else / cross-cutting / tooling | `.ai/rules/lessons-general.md` |

If a fix spans multiple domains (e.g. an Inertia issue caused by a Laravel controller), log it in the file that matches the **root cause**, and add a short cross-reference note in the other file.

## Entry Format

```
### [Short descriptive title]
- **Problem:** [Exact error message or symptom — be specific]
- **Root Cause:** [Why it happened]
- **Fix:** [What was changed]
- **Files Affected:** [File paths]
- **Date:** [YYYY-MM-DD]
```

## Rules

1. **Be specific.** Include the actual error message, not just "it didn't work."
2. **Explain the root cause.** The fix is useless without understanding *why* it broke.
3. **Include file paths.** Future-you needs to know where to look.
4. **Route to the right file.** Use the table above.
5. **Don't skip this step.** If it took more than 2 minutes to figure out, log it.
6. **Always ask first:** "Want me to log this fix in `.ai/rules/lessons-[category].md`?"
