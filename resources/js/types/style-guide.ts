/**
 * Style guide types
 *
 * The JSON of a website's style guide as the page receives it (spec 006,
 * contracts/style-guide-json.md). Pro parts are null for everyone else.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Parts     - font, type role, colour, radius, shadow, button
 * 2. Guide     - the whole document
 * ---------------------------------------------------------
 *
 * Data source: App\Http\Controllers\PublicSite\StyleGuideController
 */

// ──────────────────────────────────────────────
// 1. Parts
// ──────────────────────────────────────────────
export type GuideFont = {
    name: string;
    slug: string;
    source: string;
    source_url: string | null;
    roles: string[];
    weights: number[];
    /** Display name an editor set in admin. `name` stays the real family. */
    label?: string;
};

export type TypeRole = {
    role: string;
    font: string;
    size: number;
    weight: number;
    line_height: number | null;
    letter_spacing: number;
    case: 'uppercase' | null;
    color: string | null;
    sample: string;
    specimen: string | null;
    /** Name an editor set in admin, shown instead of the role's name. */
    label?: string;
};

export type GuideColor = {
    hex: string;
    share: number | null;
    uses: number;
    bucket: string;
    href: string;
    /** Name an editor set in admin, e.g. "Blurple". */
    label?: string;
};

export type ColorRole = 'brand' | 'text' | 'surface' | 'border' | 'accent';

export type GuideRadius = { value: number; label: string | null; uses: number };

export type GuideShadow = { value: string; uses: number };

export type GuideButton = {
    variant: 'filled' | 'outline';
    background: string | null;
    color: string | null;
    border: string | null;
    radius: number;
    padding: [number, number] | null;
    font: string;
    font_size: number;
    font_weight: number;
    label: string;
    uses: number;
};

// ──────────────────────────────────────────────
// 2. Guide
// ──────────────────────────────────────────────
export type StyleGuide = {
    version: number;
    website: { name: string; domain: string; url: string };
    built_from: {
        pages: number;
        sections: number;
        /** Pages and sections with style data. Missing on guides built before it existed. */
        styled_pages?: number;
        styled_sections?: number;
    };
    summary: string;
    fonts: GuideFont[];
    type_scale: TypeRole[] | null;
    colors: Record<ColorRole, GuideColor[]>;
    spacing: { base: number; steps: number[] } | null;
    radius: GuideRadius[] | null;
    shadows: GuideShadow[] | null;
    buttons: GuideButton[] | null;
};

export type GuideDownload = {
    format: 'design-md' | 'tailwind' | 'css' | 'json';
    href: string;
};
