# MCP tools (server "UI Garage", read only)

Every tool: if the token owner is not Pro → text "MCP needs UI Garage Pro. Get it at {APP_URL}/pricing". Only published pages and visible sections.

## search_pages
Input: `query` (string, optional, max 200), `page_type` (slug), `industry` (slug), `style` (slug), `font` (slug), `limit` (1-20, default 10).
Output: list of `{site, domain, page, page_type, url (UI Garage), live_url, card_image (signed 24 h), sections: [{slug, type, name}]}`.

## get_page
Input: `site` (slug), `page` (slug).
Output: page meta, industries, styles, fonts, and every section `{slug, type, name, description, image (signed, desktop HD), structured_data: {layout, tokens, text}}`. Full page image as a smaller signed link.

## get_section
Input: `site`, `page`, `section` (slug), `device` (desktop|tablet|mobile, default desktop).
Output: one section with HD signed image and full structured data.

## get_style_guide
Input: `site` (slug), `format` (design-md|tailwind|css|json, default design-md).
Output: the exporter text from `StyleGuideExporter`, or "No style guide yet for this site".

Errors: unknown slug → `Response::error('Not found: ...')`. Rate limit 120/min per person → HTTP 429.
