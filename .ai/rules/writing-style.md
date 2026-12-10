<!-- rule-meta
description: Punctuation and typography for all AI-written prose, UI copy, comments, docs, and commit messages
alwaysApply: true
-->

# Rule: Writing Style

## Purpose

Keep AI-written text consistent and easy to read. These rules apply to user-facing copy, documentation, commit messages, PR descriptions, comments, lesson entries, and chat responses.

---

## No Em Dashes

Do **not** use the em dash character (`—`, Unicode U+2014).

Use commas, periods, or parentheses instead.

| Avoid | Use instead |
|-------|-------------|
| `The fix is simple — reinstall inside Sail.` | `The fix is simple: reinstall inside Sail.` |
| `Vite failed — esbuild was missing.` | `Vite failed because esbuild was missing.` |
| `Run npm install — not on the host.` | `Run npm install inside the container, not on the host.` |

A hyphen with spaces (` - `) is acceptable for simple asides when a comma would be awkward, but prefer commas or a colon for most cases.

---

## No Curly Quotes

Do **not** use curly or "smart" quotation marks (`“` `”` `‘` `’`).

Always use straight ASCII quotes:

- Double quotes: `"` (U+0022)
- Single quotes: `'` (U+0027)

This applies in prose, UI strings, and markdown. In code, follow the language or framework convention (e.g. PHP single-quoted strings, JSX double quotes).

---

## Quick Checklist

Before finishing any written output:

- [ ] No `—` em dashes (search for the character if unsure)
- [ ] No curly quotes (`“ ” ‘ ’`)
- [ ] Punctuation reads naturally with commas or colons
