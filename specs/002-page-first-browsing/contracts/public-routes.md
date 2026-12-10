# Public routes contract

| Method | URL | Name | Inertia page | 404 when |
|---|---|---|---|---|
| GET | `/` | `home` | `home` | never |
| GET | `/pages` | `pages.index` | `pages/index` | never (empty state) |
| GET | `/pages/{pageType:slug}` | `pages.type` | `pages/index` | unknown page type |
| GET | `/sites/{website:slug}` | `sites.show` | `sites/show` | website unknown or not published |
| GET | `/sites/{website:slug}/{page:slug}` | `sites.page` | `sites/page` | page not publicly visible, or not of that website |

Query string on `/pages` and `/pages/{type}`: `industry`, `style`, `color`, `page` (pagination). Unknown values are ignored. Any filter query makes the response `noindex`. `/pages/{type}` without filters is indexable when it has at least the configured minimum results (spec 001 rule).

Removed, must return 404: `/sections`, `/sections/{type}`, `/sites/{website}/{page}/{section}`.

Every response carries `seo` (title, description, canonical, noindex, image, breadcrumbs). No prop anywhere contains a master path or a path to a clean image.
