<!-- rule-meta
description: Project context and business domain knowledge
alwaysApply: true
-->

# Project Context

## About This Project
This is **UI Garage**: a library of real website UI. Pages from live websites are captured in HD, split into sections, tagged, approved by an editor, then published on public SEO pages. Pro members get clean HD images, downloads and MCP access from Claude.

## Key Domain Concepts
- **Website**: a site in the library (for example stripe.com).
- **Page**: one captured URL of a website (home, pricing). The full-page master image is the source of truth.
- **Section**: a position (top and bottom) on a page's master image, such as Hero or Pricing. Section images are crops of the master.
- **Categories**: Device, Name, Industry, Section type, Page type, Color, Keywords, Style.
- **Station**: the Mac mini that runs capture and tagging (`UIGARAGE_ROLE=station`). It pulls work from the server API.
- **Review**: every page is approved in Filament by an Admin or Editor before it is published.
- **Pro**: $10 a month or $50 a year. Clean HD images, downloads, MCP access.

## Tech Stack Summary
- **Backend:** PHP 8.3+, Laravel 13, MySQL, Redis, Horizon
- **Frontend:** React 19 via Inertia 3, TypeScript, Tailwind CSS 4
- **Admin:** Filament 5
- **Billing:** Laravel Cashier (Stripe)
- **MCP:** laravel/mcp with Passport
- **Infrastructure:** Laravel Forge on Hetzner; Sail locally

## Coding Philosophy
- Clarity over cleverness: readable by a junior developer.
- Ship fast, refactor later, but leave clear TODO comments when taking shortcuts.
- Every file is self-documenting with its table of contents and section comments.
