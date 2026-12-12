# UI Garage Design System

The single source for UI rules: tokens, type, spacing, components, states, motion, copy, accessibility and dark mode. Read it before you build or change any page or component. Change rules here, never in copies.

The approved reference designs (12 pages, light and dark) live in the "UI Garage site pages" artifact: https://claude.ai/artifact/DgEoMq2awYF3EBtdMbsRfw . When this file and a design disagree, this file wins. Then fix the design.

## Table of Contents

1. Principles
2. Where things live
3. Design tokens
4. Typography
5. Spacing, radius and layout
6. Components
7. Feedback and states
8. Motion
9. Screenshots and media
10. Copy
11. Accessibility
12. Dark mode
13. Surfaces this file does not cover
14. Checklist before you ship

---

## 1. Principles

- **The screenshots are the product.** Chrome stays quiet: warm neutrals, hairlines, one yellow. Nothing competes with the UI people came to see.
- **Round and friendly.** Every control is a pill. Cards are radius 24, panels and sheets 32. No sharp corners anywhere a person can click.
- **One yellow action per view.** The brand yellow fills the single primary action. Everything else is outline, soft or a text link.
- **Find, don't browse.** Search and the filter bar are the signature. Every page should get a person to the right section in as few steps as possible.
- **Fast and steady.** No layout shift, no spinner where a skeleton fits, motion under 300ms.

## 2. Where things live

| What | Where |
|---|---|
| Tokens and Tailwind theme | `resources/css/app.css` |
| Fonts (General Sans, variable woff2 200-700) | `public/fonts/` |
| Shared UI primitives | `resources/js/components/ui/` |
| App components (cards, filter bar, viewers) | `resources/js/components/` |
| Page layouts | `resources/js/layouts/` |
| Pages (Inertia) | `resources/js/pages/` |
| Admin (review queue, editors) | Filament 5, `app/Filament/` (see section 13) |

## 3. Design tokens

All colours are semantic. A component asks for "surface" or "ink-muted", never for a hex value. `app.css` removes Tailwind's default palette, so `bg-yellow-300` does not compile.

### Colour tokens

| Token | Use | Light | Dark |
|---|---|---|---|
| `bg` | Page background | #fafaf7 | #121210 |
| `surface` | Cards, popovers, inputs | #ffffff | #1b1a17 |
| `surface-muted` | Hover fills, quiet panels | #f1f0ea | #24231f |
| `surface-sunken` | Screenshot wells, skeletons | #e8e6dd | #2e2d28 |
| `ink` | Main text, icons | #16150f | #f5f3ea |
| `ink-muted` | Secondary text | #5c5a52 | #b4b1a6 |
| `ink-subtle` | Meta, captions, placeholders | #6e6b61 | #918e84 |
| `line` | Hairlines, card borders | #e4e2d9 | #34332e |
| `line-strong` | Input borders, dividers that must show | #8c897e | #6f6c64 |
| `brand` | Primary fill, the one yellow | #ffda18 | #ffda18 |
| `brand-hover` | Primary hover | #f5cc00 | #ffe24d |
| `on-brand` | Text on yellow | #16150f | #16150f |
| `brand-soft` / `on-brand-soft` | Active filter tags, highlights | #fff3b0 / #4d3e00 | #3a3412 / #ffe466 |
| `inverse` / `on-inverse` | Tooltips, toasts, dark callouts | #16150f / #ffffff | #2a2924 / #f5f3ea |
| `success` / `success-soft` | Saved, approved | #007a5e / #d6f7ee | #2fe0b4 / #0e3229 |
| `danger` / `danger-soft` | Errors, destructive | #c4281c / #fde3e0 | #ff7a6e / #3a1714 |
| `focus-ring` | Keyboard focus | #16150f | #ffda18 |
| `scrim` | Behind dialogs and sheets | 48% ink | 64% black |

Class names follow Tailwind: `bg-surface`, `text-ink-muted`, `border-line`, `bg-brand`, `text-on-brand`, `ring-focus-ring`.

**Yellow is never text.** `#ffda18` on white fails contrast. Use it as a fill with `text-on-brand`, or use `brand-soft` with `on-brand-soft`.

### Starter-kit aliases

The Laravel starter kit's shadcn components use names like `bg-background`, `text-muted-foreground` and `bg-primary`. `app.css` points those at our tokens (`background` = `bg`, `primary` = `brand`, `muted-foreground` = `ink-muted`, and so on). They exist so the starter screens work. Do not use them in new code.

### Colour filter swatches

`sw-yellow` .. `sw-grey` plus `sw-white` (12 hues, matching the PRD colour buckets) exist only for the colour filter and colour tags on a section. Never use them for UI chrome.

### Shadows

| Token | Use |
|---|---|
| `shadow-rest` | Cards at rest (barely there) |
| `shadow-hover` | Cards on hover (pointer devices only) |
| `shadow-pop` | Popovers, menus, dialogs, sheets |

In dark mode popovers keep a `border-line` hairline too, because the shadow alone loses the edge.

### Adding a token

1. Add the raw value to both the light and dark blocks in `app.css` (`--ug-*`).
2. Map it in `@theme inline` as `--color-*`.
3. Add a row to the table above, with its use.

## 4. Typography

One family: **General Sans** (Fontshare ITF free license), self-hosted as a variable font. The fallback is size-matched, so text does not jump when the font loads.

| Utility | Size / line | Weight | Tracking | Use |
|---|---|---|---|---|
| `text-display-xl` | 80 / 76 | 700 | -0.03em | Home hero only |
| `text-display-l` | 56 / 56 | 700 | -0.03em | Page heroes (Pricing, MCP) |
| `text-h1` | 40 / 44 | 700 | -0.025em | Page titles |
| `text-h2` | 28 / 32 | 700 | -0.02em | Section titles |
| `text-h3` | 20 / 26 | 700 | -0.01em | Card and panel titles |
| `text-body-l` | 18 / 28 | 400 | 0 | Lead paragraphs |
| `text-body` | 16 / 24 | 400 | 0 | Default text |
| `text-small` | 14 / 20 | 400 | 0 | Meta, helper text |
| `text-label` | 14 / 20 | 600 | 0 | Buttons, pills, form labels |
| `text-caption` | 12 / 16 | 600 | 0.01em | Counts, badges, tiny meta |

Rules:
- One `h1` per page. Do not skip heading levels.
- Headlines are sentence case. No all-caps eyebrows above titles.
- Hero sizes step down on small screens: display-xl becomes 64 then 44, display-l becomes 40.
- Numbers in counts and prices use `tabular-nums`.
- Body text measure stays under 70 characters (`max-w-prose` = 42rem).

## 5. Spacing, radius and layout

### Spacing

The base unit is 4px (`--spacing: 4px`). Use these steps only:

| Step | px | Typical use |
|---|---|---|
| 1 | 4 | Icon to text in tight tags |
| 2 | 8 | Gap inside pills and button groups |
| 3 | 12 | Card inner gaps |
| 4 | 16 | Control padding, list gaps |
| 6 | 24 | Card padding, page gutter, grid gap |
| 8 | 32 | Panel padding |
| 12 | 48 | Between page sections (mobile) |
| 16 | 64 | Between page sections (desktop) |
| 24 | 96 | Hero top and bottom |

No `p-5`, `gap-7` or arbitrary `[13px]` values.

### Radius

| Token | px | Use |
|---|---|---|
| `rounded-pill` | 999 | Every control: buttons, pills, tags, inputs, search, tabs, toggles |
| `rounded-xl` | 32 | Panels, dialogs, bottom sheets, pricing plans |
| `rounded-lg` | 24 | Cards (section, website, collection) |
| `rounded-md` | 16 | Screenshot wells inside cards, popovers |
| `rounded-sm` | 12 | Thumbnails, small media |
| `rounded-xs` | 8 | Keyboard hints, code chips |

A child inside a rounded parent uses the parent radius minus the padding, so curves stay parallel.

### Layout

- Page container: `max-w-page` (1600px), gutter 24px, centered.
- Breakpoints: Tailwind defaults (`sm` 640, `md` 768, `lg` 1024, `xl` 1280).
- Gallery grids: 1 column under 640, 2 under 1024, 3 above. Gap 24. Never 4: cards must stay big enough to read the screenshot.
- The public top bar floats 12px below the viewport edge and stays there on scroll. Align the frosted pill with the page gutters. Use a 64px minimum height, borderless translucent page background (`bg-bg/80`) and backdrop blur. Show the soft shadow only while the page is scrolled.
- Grids that hold nowrap content use `grid-cols-[minmax(0,1fr)]`, never an implicit auto column. An auto column grows to fit a nowrap child and breaks 320px screens.

## 6. Components

### Buttons

| Variant | Look | When |
|---|---|---|
| Primary | `bg-brand text-on-brand`, hover `bg-brand-hover` | The one main action of the view |
| Secondary | `bg-surface border border-line text-ink`, hover `bg-surface-muted` | Other actions |
| Soft | `bg-surface-muted text-ink` | Toolbars, low-weight actions |
| Inverse | `bg-inverse text-on-inverse` | On yellow or image backgrounds |
| Text | No fill, no border, underline on hover | "Visit site", "How to connect" |
| Danger | `bg-danger text-on-inverse` | Destructive confirmations only |

All buttons: `rounded-pill`, `text-label`, height 40 (36 small, 48 large, 68 for the hero search), padding 16 horizontal. Press state: `active:scale-[0.97]` over 120ms. Disabled: 50% opacity and `cursor-not-allowed`, and also disabled while a form is `processing`.

One primary per view. If a second action feels just as important, one of them is wrong.

### Pills and filter bar

- Filter pills: `bg-surface border border-line rounded-pill text-label`, label plus a chevron. Active: `bg-brand-soft text-on-brand-soft`, with the count of picked values.
- Each pill opens a searchable popover: values grouped by parent, a count per value, zero-result values hidden.
- Active filters show as removable tags under the bar, plus "Clear all".
- "Search all filters" (Cmd/Ctrl K) opens one palette across every category.
- Colour filter is a swatch grid plus a tone row (light, mid, dark).
- On phones the bar becomes one "Filters" pill (with the number of picks) that opens a bottom sheet (`rounded-t-xl`, 86dvh). The sheet drills in: first a list of categories, each showing what is picked or "Any"; tapping one slides to its values (search box from 9 values, swatch grid for colour). The header has Back and "Clear all", the footer one yellow "Show N pages". Picks apply at once and the sheet stays open. Built in `components/public/filter-sheet.tsx`.
- A pane that has slid out of view gets `inert`, so keyboard and screen readers skip it.

### Pro locks

- Since spec 011 everything on the site is free. Pro is MCP and the agent skill only, so locks (`PaywallPopover`, `ProLock`) appear only on MCP setup and pricing. Never add a lock to browsing, Copy prompt, style guides, downloads or saves.
- Saving needs a free account: guests get a "Sign in to save" link, never a paywall.

### Cards

- Section card: screenshot well (`bg-surface-sunken rounded-md`, fixed aspect ratio) inside a `bg-surface border border-line rounded-lg p-3` card, then title, website name and 2-3 tags.
- Hover (pointer only): lift 2px and `shadow-hover`. Gate with `@media (hover: hover) and (pointer: fine)`, so taps on phones do not stick.
- The whole card is one link. Secondary actions (save to collection) sit on top as icon buttons with their own labels.

### Inputs

- `rounded-pill`, height 40, `bg-surface border border-line-strong`, padding 16.
- Label above the field in `text-label`. Helper text below in `text-small text-ink-muted`.
- Errors: `border-danger`, message below in `text-small text-danger`, field keeps its value.
- Search fields lead with a search icon and end with a `kbd` hint (`rounded-xs bg-surface-muted text-caption`).
- Textareas are the exception: `rounded-md`.

### Popovers, menus and dialogs

- Popovers and menus: `bg-surface border border-line rounded-md shadow-pop`, open from their trigger (transform-origin on the trigger side).
- Dialogs: `rounded-xl`, max width 560, scrim behind. Header, scrolling body, fixed footer with actions on the right, primary last.
- Phones: dialogs and filter popovers become bottom sheets.
- Esc closes. Focus moves in on open and back to the trigger on close.

### Tooltips and toasts

- Dark on both themes: `bg-inverse text-on-inverse rounded-xs text-small`. Short, no actions inside.
- Toasts (Sonner): bottom center on phones, bottom right on desktop, 4 seconds, errors stay until dismissed.

### Tabs

- Segmented pills: `bg-surface-muted rounded-pill p-1`, active tab `bg-surface shadow-rest`.
- On narrow screens the tab row scrolls sideways (`overflow-x-auto whitespace-nowrap`), it never wraps.

### Badges and tags

- `rounded-pill text-caption`, height 24-32.
- Neutral: `bg-surface-muted text-ink-muted`. Brand: `bg-brand-soft text-on-brand-soft`. Status: `success-soft` / `danger-soft` with matching text.
- "Pro" badge: `bg-brand text-on-brand`.

### Icons

- Lucide React, 16px in controls, 20px in headers, stroke 1.75.
- Icon-only buttons are 40x40 pills with an `aria-label`.

## 7. Feedback and states

Every data view handles all four states:

| State | What it shows |
|---|---|
| Loading | Skeleton cards in the real layout (`bg-surface-sunken`, soft pulse). No spinners for page content. |
| Empty | One sentence on why, one action to fix it ("No sections match these filters." + "Clear filters"). |
| Error | Plain sentence, a retry button, the rest of the page still works. |
| Full | The real content. Test with 1 item, a normal page and 10,000+ results. |

- Form submits use `onError` and show field errors inline, other errors as a toast (see `.ai/rules/error-handling.md`).
- Optimistic UI is fine for save-to-collection, with a rollback toast on failure.

## 8. Motion

| Token | Value | Use |
|---|---|---|
| `--ease-out` | cubic-bezier(0.23, 1, 0.32, 1) | Things entering or reacting (popovers, hovers, presses) |
| `--ease-in-out` | cubic-bezier(0.77, 0, 0.175, 1) | Things moving across the screen (sheets, tab indicators) |
| micro | 120ms | Presses, popover open, swatch ring |
| short | 220ms | Sheets, dialogs, page-level reveals |

Rules:
- Nothing in the UI runs longer than 300ms. Hover colour changes are 150ms.
- Animate only `transform` and `opacity`. Never width, height or top.
- Popovers scale from 0.96 and fade, from their trigger. Never from 0.
- Exits are faster than entries.
- Motion must be interruptible: a second click mid-animation reverses it, no queueing.
- Hover effects only on `(hover: hover) and (pointer: fine)`.
- `prefers-reduced-motion`: keep fades, drop movement (handled in `app.css`).
- No motion on things people use hundreds of times a day, such as the filter list rows.

## 9. Screenshots and media

- The full-page master is the source of truth. Sections are positions on it.
- Every screenshot sits in a fixed-ratio well, so nothing shifts while it loads. Set `width` and `height` on every `img`.
- Lazy load below the fold. The first row of cards loads eagerly with `fetchpriority="high"` on the first image.
- Full pages show as stacked WebP tiles of about 4,000px.
- Images on the site carry no mark. Downloads are full resolution with a small "Found on UI Garage" footer for everyone. Copy prompt gets the clean image (it is pasted into an AI chat). MCP gets clean images through signed links.
- Alt text names the section and the site: "Pricing section, Linear".

## 10. Copy

- Short sentences, plain words, sentence case. Write like a person.
- Buttons say what happens: "Save to collection", "Copy link", "Start Pro". Never "Submit" or "Click here".
- No em dashes, no curly quotes.
- Banned words in the UI: robust, streamlined, seamless, comprehensive, nuanced, holistic, realm, landscape, multifaceted, unlock, unleash, elevate, supercharge.
- Numbers: "1,240 sections", "$10/mo", "$50/yr".
- Empty and error messages say what happened and what to do next, in one or two sentences.

## 11. Accessibility

- Contrast: body text at least 4.5:1, large text and icons 3:1. All token pairs above pass in both themes.
- Every control is reachable by keyboard and shows the focus ring (`:focus-visible`, 2px, offset 2).
- Hit targets at least 40x40 (44 on touch).
- Popovers and dialogs trap focus, close on Esc and return focus to the trigger.
- Filters announce result counts in a polite live region ("312 sections").
- Never use colour alone for meaning. Status badges carry a word.
- `lang` on `<html>`, one `h1`, landmarks (`header`, `nav`, `main`, `footer`).

## 12. Dark mode

- The theme is the `dark` class on `<html>`, set by `use-appearance.tsx` (light, dark or system). An inline script in `app.blade.php` sets it before paint, so there is no flash.
- The `dark:` variant follows that class. Use semantic tokens and you rarely need `dark:` at all.
- Brand yellow is the same in both themes. The focus ring turns yellow in dark.
- Screenshots are never tinted or dimmed in dark mode. Their wells use `surface-sunken`.
- Check every new page in both themes before shipping.

## 13. Surfaces this file does not cover

- **Filament admin** (review queue, website and section editors): uses Filament's own components. Set the primary colour to the brand yellow and the font to General Sans in the panel provider. Do not restyle Filament internals.
- **Transactional emails**: plain, single column, system fonts, one yellow button.
- **MCP responses**: text and links only, no styling.
- **Watermark**: a separate spec in the capture pipeline.

## 14. Checklist before you ship

- [ ] Only semantic token classes. No hex, no raw palette, no arbitrary px.
- [ ] One primary (yellow) action in the view.
- [ ] All controls are pills; cards 24, panels 32.
- [ ] Loading, empty, error and full states all exist.
- [ ] No layout shift: images have sizes, wells have ratios, fonts use the fallback.
- [ ] Hover effects gated to pointer devices; motion under 300ms, transform and opacity only.
- [ ] Keyboard pass: tab order, focus ring, Esc closes.
- [ ] Checked at 320, 390, 1024 and 1440 wide, in light and dark.
- [ ] Copy follows section 10.
