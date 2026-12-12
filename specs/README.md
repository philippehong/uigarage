# Specs

One folder per feature, made with Spec Kit: `specs/NNN-short-name/` holding
`spec.md`, `plan.md` and `tasks.md`.

Flow: `/speckit-specify` then `/speckit-clarify`, `/speckit-plan`,
`/speckit-tasks`, `/speckit-analyze`, `/speckit-implement`.

Every plan is checked against `.specify/memory/constitution.md`.

Specs:
- 001-first-real-slice (implemented): websites, pages, sections and
  categories in the database; station API and `station:work`; Filament
  review queue and review screen; publish job (watermarked WebP crops);
  public Hub (`/sections`, `/sections/{type}`) and Section pages with SSR.
  It replaced the planned 001 catalog core, 002 review queue and the
  server half of 003.
- 002-page-first-browsing (implemented): pages are the main entry, each
  section has Copy to AI; section search and section pages removed.
- 003-capture-station (implemented, heuristic tagger): the station's
  Playwright script `station/capture.mjs`.
- 004-review-and-page-polish (implemented): approve a whole website,
  reject one section with a reason (`review:lessons`), several styles per
  website, footer bar instead of watermarks, hover-only outlines, titled
  categories, device icons, previous and next page.

- 005-global-search (implemented): Cmd K search dialog with filters and
  a device switch.
- 006-site-style-guide (implemented): style guide per website (DESIGN.md,
  Tailwind, CSS variables; Pro), font capture and Font filter, text
  search, style card per section, font pages, sitemap.xml, phone filter
  sheet.
- 007-section-cut-editor (implemented): drag, split and merge section
  cuts on the review screen.
- 008-learn-from-review-fixes (implemented): review fixes replayed on
  recapture and fed to the AI type check.
- 009-pro-paywall (in progress): Pro billing, saves and MCP.
- 010-page-versions (implemented, internal): every published state of a
  page is kept, with capture dates, masters and cuts.
- 011-free-inspiration-paid-mcp (draft): everything on the site is free,
  Pro is MCP and the agent skill only ($8/mo, $39/yr), plus SEO, AI
  search visibility and links to Cromojo and Raw Studio.
- 012-font-categories-and-styles (in progress): style list in four groups
  without colour words or duplicates; font categories (serif, sans,
  slab, mono, script, display) filled from Google's tags, the CSS
  fallback and AI; /fonts browse by category.

Planned next (numbers given when specified):
- AI tagger drivers for the station (claude-cli, anthropic-api...)
- Pro billing: Cashier, Pro $10/mo or $50/yr, footer bar vs clean HD
- MCP access: laravel/mcp + Passport for Pro (will serve style guides)
