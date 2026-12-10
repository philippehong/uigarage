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

Planned next:
- 003-capture-station: the Mac mini capture script (`station/capture.mjs`) and tagger drivers
- 004-pro-billing: Cashier, Pro $10/mo or $50/yr, watermark vs clean HD
- 005-mcp-access: laravel/mcp + Passport for Pro
