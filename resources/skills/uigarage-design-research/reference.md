# UI Garage MCP tools

Server address: `{{APP_URL}}/mcp` (OAuth sign-in, UI Garage Pro).

## search_pages

Find real pages by words and categories.

| Input | Type | Notes |
|---|---|---|
| `query` | string | Words from headings, copy or site names, e.g. "pricing toggle". Optional. |
| `page_type` | string | Page type slug: `pricing`, `home`, `about`... |
| `industry` | string | Industry slug: `fintech`, `ai-coding`... |
| `style` | string | Style slug: `minimal`, `bold`... |
| `font` | string | Font slug: `inter`... |
| `limit` | integer | 1 to 20, default 10. |

Returns each page with its site and page slugs, links, a card image and its sections.

## get_page

All sections of one page: type, name, description, a 24-hour HD image link, design tokens and text.

| Input | Type | Notes |
|---|---|---|
| `site` | string | Site slug from search_pages, e.g. `stripe`. Required. |
| `page` | string | Page slug, e.g. `pricing`. Required. |

## get_section

One section on one device, with the full layout tree. Use it to rebuild the section.

| Input | Type | Notes |
|---|---|---|
| `site` | string | Required. |
| `page` | string | Required. |
| `section` | string | Section slug from get_page or search_pages. Required. |
| `device` | string | `desktop` (default), `tablet` or `mobile`. |

## get_style_guide

A site's measured fonts, type scale, colours, spacing, radii and shadows.

| Input | Type | Notes |
|---|---|---|
| `site` | string | Required. |
| `format` | string | `design-md` (default), `tailwind`, `css` or `json`. |
