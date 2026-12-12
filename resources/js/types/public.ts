/**
 * Public site types
 *
 * Shapes of the props the public pages receive. They mirror the PHP
 * presenters, so a change there must change here too.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Seo          - head tags and breadcrumbs
 * 2. PageCard     - one page card, the website ref and the site card
 * 3. Browse       - filters, options and the paginated list
 * 4. PageDetail   - the page view, its tiles and sections
 * 5. CopyPayload  - the Copy prompt JSON (version 1)
 * 6. Saves        - Save popover state, collections and saved items
 * ---------------------------------------------------------
 *
 * Data source: App\Http\Presenters\*, App\Http\Controllers\PublicSite\*
 */

// ──────────────────────────────────────────────
// 1. Seo
// ──────────────────────────────────────────────
export type Crumb = { label: string; href: string | null };

export type Seo = {
    title: string;
    description: string;
    canonical: string;
    noindex: boolean;
    image: string | null;
    breadcrumbs: Crumb[];
    // Landing pages (spec 011) name themselves; other lists build it.
    heading?: string;
    lede?: string;
    // Extra JSON-LD items (spec 011, US4), e.g. ImageObjects of a page.
    images?: { url: string; caption: string }[];
    // The page's Markdown twin (spec 011, US5), page views only.
    markdown?: string;
};

// ──────────────────────────────────────────────
// 2. PageCard
// ──────────────────────────────────────────────
export type PublicImage = { src: string; width: number; height: number };

export type WebsiteRef = {
    name: string;
    domain: string;
    url: string;
    icon: string | null;
};

export type PageCard = {
    id: number;
    url: string;
    // Path on the live site, "/" for the home page.
    path: string;
    title: string;
    type: { name: string; slug: string } | null;
    website: WebsiteRef;
    industry: string | null;
    image: PublicImage | null;
    alt: string;
    // Set when the list has a section filter (words, section type, color,
    // keyword): the first section that matched, which `url` opens on, a
    // quote for a word search, and how many sections matched.
    match?: PageMatch | null;
};

export type PageMatch = {
    // Null when a word search found the page by its title alone.
    section: string | null;
    snippet: string | null;
    count: number;
    reason: 'sections' | 'title';
};

// Sent to the page view when it is opened from a filtered list: every
// section that matched, what the filter was, and the way back.
export type PageMatches = {
    label: string;
    sections: { slug: string; snippet: string | null }[];
    back: string;
};

// The order of the /pages list.
export type BrowseSort = 'newest' | 'az';

// One website card on the home page (SiteCardPresenter).
export type SiteCard = WebsiteRef & {
    id: number;
    industry: string | null;
    pageCount: number;
    image: PublicImage | null;
    alt: string;
};

// ──────────────────────────────────────────────
// 3. Browse
// ──────────────────────────────────────────────
export type FilterKey = 'industry' | 'style' | 'color';

export type FilterOption = {
    slug: string;
    name: string;
    count: number;
    group?: string | null;
    swatch?: string | null;
};

// Every category can hold several values (spec 004). An empty list means
// the category is not filtered. Website, section type and keyword come
// from the global search (spec 005) and are optional, so older fixtures
// and the /sites list still type-check.
export type ActiveValue = { slug: string; name: string };

// Font (spec 006) is optional too: older fixtures have no font list.
export type SearchFilterKey = 'site' | 'section' | 'keyword' | 'font';

export type ActiveFilters = Record<FilterKey | 'type', ActiveValue[]> &
    Partial<Record<SearchFilterKey, ActiveValue[]>>;

// The capture device a list shows. Null means each page's default.
export type Device = 'desktop' | 'tablet' | 'mobile';

// Which list a filter link points at: /pages or /sites.
export type BrowseTarget = 'pages' | 'sites' | 'sections';

export type BrowseFilters = {
    active: ActiveFilters;
    options: {
        industries: FilterOption[];
        styles: FilterOption[];
        colors: FilterOption[];
        // Fonts found by the capture, grouped by source (spec 006).
        fonts: FilterOption[];
        // Section types, grouped by parent. Optional so older fixtures
        // still type-check; missing reads as none.
        sections?: FilterOption[];
    };
    types: FilterOption[];
};

// One page of results, the same shape for pages and sites.
export type Paginated<T> = {
    items: T[];
    total: number;
    currentPage: number;
    lastPage: number;
    prevUrl: string | null;
    nextUrl: string | null;
};

export type BrowseSites = Paginated<SiteCard>;

export type BrowsePages = {
    items: PageCard[];
    total: number;
    currentPage: number;
    lastPage: number;
    prevUrl: string | null;
    nextUrl: string | null;
};

// ──────────────────────────────────────────────
// 4. PageDetail
// ──────────────────────────────────────────────
export type DeviceKey = 'desktop' | 'tablet' | 'mobile';

export type Box = { x: number; y: number; width: number; height: number };

export type PageDevice = {
    device: DeviceKey;
    label: string;
    width: number;
    height: number;
    tiles: { src: string; top: number; height: number }[];
    // Clean HD full page, only sent to Pro (spec 009, US5).
    download?: string | null;
};

export type PageSection = {
    // Used by Save (spec 009); older fixtures may leave it out.
    id?: number;
    slug: string;
    position: number;
    title: string | null;
    description: string | null;
    type: { name: string; slug: string };
    styles: string[];
    keywords: string[];
    palette: { hex: string; share: number }[];
    boxes: Partial<Record<DeviceKey, Box>>;
    images: Partial<Record<DeviceKey, PublicImage | null>>;
    copy: Partial<Record<DeviceKey, CopyPayload>>;
    // Full-resolution downloads per device, with the credit footer. Free
    // for everyone since spec 011. Missing: the download uses the public image.
    downloads?: Partial<Record<DeviceKey, string>> | null;
    // Clean full-resolution image per device for Copy prompt (spec 011).
    copy_images?: Partial<Record<DeviceKey, string>> | null;
    // The Style card (spec 006, US4). Null: no measured style, or the
    // style-guides flag is off for this person.
    style?: SectionStyle | null;
};

// Values measured on the live section, most used first. `exports` is
// free for everyone since spec 011.
export type SectionStyle = {
    fonts: string[];
    sizes: number[];
    weights: number[];
    colors: string[];
    surfaces: string[];
    gaps: number[];
    radii: number[];
    shadows: string[];
    exports: { css: string; tailwind: string } | null;
};

// A titled group of categories ("Style": Modern, Tech). Colors carry a
// swatch token, the other groups null.
export type PageFacet = {
    label: string;
    items: { label: string; href: string; swatch: string | null }[];
};

export type PageSibling = { label: string; url: string };

// The page's Open Graph card as a shared link would show it (spec 006
// US6). The image is our stored copy, never the site's own address.
export type PageSocial = {
    image: { src: string; width: number; height: number } | null;
    title: string | null;
    description: string | null;
    domain: string;
};

export type PageDetail = {
    id: number;
    url: string;
    title: string;
    label: string;
    // The path on the live site ("/pricing"), shown under the heading.
    path: string;
    description: string | null;
    liveUrl: string;
    type: { name: string; slug: string } | null;
    website: WebsiteRef;
    facets: PageFacet[];
    siblings: { previous: PageSibling | null; next: PageSibling | null };
    social: PageSocial | null;
    devices: PageDevice[];
    sections: PageSection[];
};

// ──────────────────────────────────────────────
// 5. CopyPayload
// ──────────────────────────────────────────────
export type CopyPayload = {
    uigarage: 'section';
    version: number;
    website: {
        name: string;
        domain: string;
        industry: string | null;
        styles: string[];
    };
    page: { title: string | null; type: string | null; url: string };
    section: {
        type: string;
        title: string | null;
        description: string | null;
        position: number;
        layout_notes: string | null;
        palette: string[];
        styles: string[];
        keywords: string[];
        structured_data: Record<string, unknown> | null;
    };
    source: string;
    image: { device: DeviceKey; width: number | null; height: number | null };
};

// A page category on the website page (App\Support\PageCategories).
export type PageCategory = { slug: string; name: string; count: number };

// ──────────────────────────────────────────────
// 6. Saves (spec 009, US3)
// ──────────────────────────────────────────────
// The Save popover's state on a page. `saved` maps an item key
// ("page:12", "section:40") to the collections that hold it. Null on the
// page when the saves flag is off.
export type SavesState = {
    can_save: boolean;
    collections: { id: number; name: string; items_count: number }[];
    saved: Record<string, number[]>;
};

/** Style guide teaser for the page view's action box (App\Support\StyleGuidePreview). */
export type StyleGuidePreview = {
    href: string;
    /** Up to 5 hex colours, one per role first. */
    colors: string[];
    color_count: number;
    /** Up to 2 font names, heading font first. */
    fonts: string[];
    font_count: number;
    /** Pro only: the DESIGN.md download, fetched and copied. */
    design_md: string | null;
};

export type SaveTarget = { type: 'page' | 'section'; id: number };

export type SavedCollectionCard = {
    id: number;
    name: string;
    items_count: number;
    updated_at: string | null;
    cover: PublicImage | null;
};

export type SavedItem = {
    key: string;
    kind: 'page' | 'section';
    id: number;
    title: string;
    type: string | null;
    page_title: string | null;
    website: WebsiteRef;
    url: string;
    image: PublicImage | null;
};
