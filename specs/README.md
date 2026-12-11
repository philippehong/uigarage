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
- 004-review-feedback (in progress): approve a whole website, reject a
  section with a reason (`review:lessons`), many styles per website, no
  on-screen watermark, page view polish.

Planned next:
- AI tagger drivers for the station (claude-cli, anthropic-api...)
- 005-pro-billing: Cashier, Pro $10/mo or $50/yr, footer mark vs clean HD
- 006-mcp-access: laravel/mcp + Passport for Pro
