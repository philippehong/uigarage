<!-- rule-meta
description: Baseline accessibility (a11y) rules for all React components — keyboard navigation, semantic HTML, ARIA attributes, and focus management.
globs: ["**/*.tsx", "**/*.jsx"]
alwaysApply: false
-->

# Rule: Accessibility Baseline

## Purpose

UI Garage is used daily by designers and by AI agents through MCP. Accessibility is not optional — it prevents usability issues, improves keyboard/screen-reader experience, and reduces legal risk. These are minimum standards, not aspirational goals.

---

## Semantic HTML

Use the correct HTML element for the job. Semantic elements provide built-in keyboard handling and screen reader announcements for free:

| Instead of... | Use... | Why |
|---|---|---|
| `<div onClick={...}>` | `<button onClick={...}>` | Buttons are focusable and respond to Enter/Space by default |
| `<div>` wrapping page sections | `<main>`, `<nav>`, `<section>`, `<aside>` | Screen readers use landmarks to navigate |
| `<span>` as a link | `<Link>` (Inertia) or `<a>` | Links communicate navigation intent |
| `<div>` as a list | `<ul>` / `<ol>` + `<li>` | Screen readers announce list length |
| `<b>` or `<i>` for meaning | `<strong>`, `<em>` | Semantic emphasis, not just visual |

---

## Keyboard Navigation

### All Interactive Elements Must Be Keyboard-Accessible

- Every clickable element must be reachable via Tab and activatable via Enter or Space.
- Native `<button>`, `<a>`, `<input>`, `<select>` handle this automatically — don't reinvent with `<div>`.
- If you must use a non-interactive element as a control (rare), add `role="button"`, `tabIndex={0}`, and `onKeyDown` handling for Enter/Space.

### Focus Order

- Tab order must follow the visual layout. Don't use `tabIndex` values greater than 0 — they disrupt natural flow.
- `tabIndex={0}` makes an element focusable in natural DOM order.
- `tabIndex={-1}` makes an element programmatically focusable (for focus management) but not in the tab order.

### Focus Management in Dialogs

- When a dialog opens, focus must move to the first interactive element inside it.
- When a dialog closes, focus must return to the element that triggered it.
- shadcn `AlertDialog` and `Dialog` handle this automatically. If building a custom modal, implement this manually.

---

## Images and Icons

- **Meaningful images** (photos, screenshots, illustrations): add descriptive `alt` text.
- **Decorative images** (backgrounds, visual flourishes): use `alt=""` to tell screen readers to skip them.
- **Icon-only buttons**: add `aria-label` describing the action, not the icon:

```tsx
// Correct — describes what the button does
<Button size="sm" variant="ghost" aria-label="Delete site">
    <TrashIcon className="h-4 w-4" />
</Button>

// Wrong — describes the icon, not the action
<Button size="sm" variant="ghost" aria-label="Trash icon">
    <TrashIcon className="h-4 w-4" />
</Button>
```

---

## Forms

These rules reinforce what `DESIGN.md` already requires:

- Every `<Input>` must have an associated `<Label>`. Use `htmlFor` matching the input's `id`.
- Error messages must be associated with their input via `aria-describedby`:

```tsx
<Label htmlFor="domain">Domain</Label>
<Input
    id="domain"
    aria-describedby={errors.domain ? 'domain-error' : undefined}
    className={errors.domain ? 'border-destructive' : ''}
/>
{errors.domain && (
    <p id="domain-error" className="text-sm text-destructive">{errors.domain}</p>
)}
```

- Required fields should use `aria-required="true"` or the native `required` attribute.
- Disabled fields should use the native `disabled` attribute (not just visual styling).

---

## Color and Contrast

- Text must meet **WCAG AA contrast ratio**: 4.5:1 for normal text, 3:1 for large text (18px+ or 14px+ bold).
- Never use colour as the **only** way to convey information (e.g., red text for errors). Combine with an icon, border, or text label.
- The design tokens in `theme.scss` are designed to meet contrast requirements — use them rather than custom colours.

---

## ARIA Attributes

Use ARIA only when native HTML semantics are insufficient:

- `aria-label` — labels an element when no visible text label exists (icon buttons, search inputs).
- `aria-describedby` — points to an element providing additional description (error messages, help text).
- `aria-live="polite"` — announces dynamic content changes (toast messages, loading states). Sonner handles this for toasts.
- `aria-hidden="true"` — hides decorative elements from screen readers (icons next to text labels).

**Do not** add ARIA that duplicates native semantics. A `<button>` with `role="button"` is redundant.

---

## Quick Checklist

Before finishing a component, verify:

- [ ] All interactive elements are keyboard-reachable and activatable
- [ ] Images have appropriate `alt` text
- [ ] Icon-only buttons have `aria-label`
- [ ] Form inputs have `<Label>` associations
- [ ] Error messages are linked to inputs via `aria-describedby`
- [ ] No information is conveyed by colour alone
