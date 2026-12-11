# Public routes

All behind `flag:style-guides` (404 when off).

| Method | URL | Name | Who | Notes |
|---|---|---|---|---|
| GET | `/sites/{website}/style-guide` | `sites.style-guide` | everyone | Pro parts sent only when `isPro()`; others get `locked: true` and no values for those parts |
| GET | `/sites/{website}/style-guide/{format}` | `sites.style-guide.download` | `pro` | format in `design-md`, `tailwind`, `css`, `json`; 403 for others |
| GET | `/fonts/{font:slug}` | `fonts.show` | everyone | 404 for system fonts and fonts with no published website; noindex under 3 websites |
| GET | `/search/suggest?q=` | existing (spec 005) | everyone | gains a `fonts` group (item type `font`, Lucide `Type` icon) and its `words` group reads the Scout index |
| GET | `/search/preview` and `/pages?q=` | existing (spec 005) | everyone | the `q` match moves from spec 005's LIKE placeholder to the Scout section index; results stay page cards, each linking to the first matching section anchor |

Filters: `/pages?font={slug}` and `/sites?font={slug}` join the existing query-string filters (noindex rules from spec 002).

Locked parts are never sent to non-Pro users. The blurred preview uses a fixed placeholder, not the real values.

## Spec 005 contract (as announced by the search thread, confirm on merge)

- `GET /search/suggest` returns groups `{key, title, items[]}`, item `{type, value, label, sub, count, swatch}`.
- `GET /search/preview` returns `{total, items: PageCard[]}`.
- React: `resources/js/components/public/global-search/` (`search-dialog.tsx`, `filter-icon.tsx`).
- Filter types are enforced in `App\Services\PublicSite\BrowseFilters`. A Font filter = a new category there + an entry in the type list.
- Spec 005's `q` is a LIKE placeholder over titles, descriptions and `structured_data.copy`. US3 replaces it.
