# Spec 005: Global search

**Status**: Implemented
**Input**: Owner request (2026-12-11): one global search over screenshots
and every filter type, each with its own icon, plus a device switch, shown
as a dialog like Notion or Mobbin. Design approved on the "Global search
dialog" canvas.

A small spec. No plan or tasks file.

## What a person can do

1. **Open it from anywhere.** The search pill in the top bar, the big pill
   in the home hero, Cmd K (Ctrl K), or "/" when not typing in a field.
2. **Search words in screenshots.** Typing shows a first row, "Screenshots
   that say ...", with a count. It matches the page title, the website
   (name, domain, description, industry) and every visible section's title,
   description and captured copy (`structured_data`). One word search at a
   time; a new one replaces the old. Not image upload.
3. **Pick filters of any type as pills.** Website, section type, page type,
   industry (a parent industry includes its children), color, style,
   keyword. OR inside one type, AND across types, like the filter bar.
   Each suggestion shows how many pages it would leave; values that would
   leave none are hidden, and picked values are not offered again.
4. **Browse before typing.** Website tiles, parent industry cards, then
   pills for section types, colors, styles and page types.
5. **Narrow to one type.** The left rail (a chip row on phones) lists one
   type's values, even with nothing typed.
6. **Pick a device.** Desktop, tablet or mobile. Cards then show that
   device's screenshot, or fall back to another device. Pressing the
   picked device again clears it. Remembered in this browser and kept in
   the /pages URL (`?device=`).
7. **Preview, then show results.** A preview pane shows the first three
   pages for the highlighted row. "Show N pages" visits /pages with every
   pill, the word (`?q=`) and the device. A word still in the field counts.
8. **Keyboard.** Up and Down move, Enter adds the row (or shows results
   with no list), Cmd or Ctrl Enter always shows results, Backspace in an
   empty field removes the last pill, Esc closes and returns focus.

## Icons (Lucide, one colour)

| Type | Icon |
|---|---|
| Words in screenshots | ScanText |
| Website | Globe |
| Section type | Rows3 |
| Page type | FileText |
| Industry | Building2 |
| Color | Droplet, a swatch dot in rows and pills |
| Style | Sparkles |
| Keyword | Hash |
| Devices | Monitor, Tablet, Smartphone |

## URLs

- /pages takes `site`, `section` and `keyword` next to `type`, `industry`,
  `style` and `color` (comma lists), plus `q` and `device`. The filter bar
  keeps them in every link and shows the word as a "Says: ..." tag.
- Only published websites, visible sections and approved keywords can be
  used as filters.
- /sites keeps its own name search, now on the list itself, because the
  top bar opens the global search.

## Endpoints (throttle 120 a minute)

- `GET /search/suggest` - `term`, `scope`, the filter params. Returns
  `{groups: [{key, title, items: [{type, value, label, sub, count, swatch}]}], browse}`.
  With no term and no scope, `browse` holds the browse view.
- `GET /search/preview` - the filter params. Returns `{total, items: PageCard[]}`.

## Where

- `App\Services\PublicSite\BrowseFilters` (new filters, `applySearch()`,
  `searchOptions()`), `SearchSuggestions`, `SearchController`,
  `SearchRequest`, `PageCardPresenter` (device).
- `resources/js/components/public/global-search/`: `search-dialog.tsx`,
  `search-provider.tsx` (provider, hotkeys, `SearchTrigger`),
  `filter-icon.tsx`, `search-api.ts`.

## Later

- The word search is a LIKE query. Spec 006 (US3) moves it to a real text
  index (Scout).
- Search by uploaded image.
