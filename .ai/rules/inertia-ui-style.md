<!-- rule-meta
description: UI and design-system rules live in DESIGN.md at the repo root. Read it before building or changing any page or component.
globs: ["**/*.tsx"]
alwaysApply: true
-->

# UI and Design System

`DESIGN.md` at the repo root is the single source for UI and design-system rules: tokens, typography, spacing, layout, components, dialogs, states, charts, copy, accessibility and dark mode.

**Read `DESIGN.md` before you build or change any page or component.** Do not copy its rules into other files. Change them there.

Quick reminders, all explained in `DESIGN.md`:

- Use the semantic token utilities only (`bg-surface`, `text-ink-muted`, `bg-brand`). No hex codes, no raw Tailwind palette colours.
- Every control is a pill (`rounded-pill`). Cards use `rounded-lg` (24px), large panels `rounded-xl` (32px).
- One filled primary button per view. The second action is quiet or a text link.
- Hover styles go inside `@media (hover: hover) and (pointer: fine)` (the `hover:` variant does this in Tailwind 4).
