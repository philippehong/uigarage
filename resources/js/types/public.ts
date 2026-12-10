/**
 * Public site types
 *
 * Shapes of the props the public gallery pages receive. They mirror the
 * PHP presenters, so a change there must change here too.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Seo            - head tags and breadcrumbs
 * 2. SectionCard    - one gallery card
 * 3. Hub            - filters, options and the paginated list
 * 4. SectionDetail  - the section page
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
};

// ──────────────────────────────────────────────
// 2. SectionCard
// ──────────────────────────────────────────────
export type PublicImage = { src: string; width: number; height: number };

export type SectionCard = {
    id: number;
    url: string;
    title: string;
    type: { name: string; slug: string };
    website: { name: string; domain: string };
    industry: string | null;
    image: PublicImage | null;
    alt: string;
};

// ──────────────────────────────────────────────
// 3. Hub
// ──────────────────────────────────────────────
export type FilterKey = 'industry' | 'style' | 'color' | 'device';

export type FilterOption = {
    slug: string;
    name: string;
    count: number;
    group?: string | null;
    swatch?: string | null;
};

export type ActiveFilters = Record<
    FilterKey,
    { slug: string; name: string } | null
>;

export type HubFilters = {
    active: ActiveFilters;
    options: {
        industries: FilterOption[];
        styles: FilterOption[];
        colors: FilterOption[];
        devices: FilterOption[];
    };
    baseUrl: string;
};

export type TypeOption = FilterOption & { href: string };

export type HubSections = {
    items: SectionCard[];
    total: number;
    currentPage: number;
    lastPage: number;
    prevUrl: string | null;
    nextUrl: string | null;
};

// ──────────────────────────────────────────────
// 4. SectionDetail
// ──────────────────────────────────────────────
export type DeviceImage = PublicImage & {
    device: 'desktop' | 'tablet' | 'mobile';
};

export type SectionDetail = {
    id: number;
    url: string;
    title: string;
    description: string | null;
    type: { name: string; slug: string };
    website: { name: string; domain: string };
    page: { path: string; liveUrl: string; type: string | null };
    devices: DeviceImage[];
    tags: { label: string; href: string | null }[];
    colors: {
        palette: { hex: string; share: number }[];
        hues: {
            name: string;
            slug: string;
            swatch: string | null;
            href: string;
        }[];
    };
    watermarked: boolean;
};
