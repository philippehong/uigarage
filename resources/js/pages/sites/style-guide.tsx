/**
 * Style guide page
 *
 * A website's style guide at /sites/{website}/style-guide (spec 006, US1),
 * laid out like a design-system doc: a header card with the summary and
 * downloads, "On this page" links, then one block per part. Fonts and
 * colours are for everyone; type scale, spacing, radius, shadows,
 * buttons and downloads are for Pro. Locked parts arrive as null and
 * show ProLock instead. Text styles are live text in the site's font.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types        - page props
 * 2. StyleGuide   - header card, page nav, then one block per part
 * 3. Locked       - ProLock with the wording for one part
 * 4. MissingData  - notice when some or all pages have no style data
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/style-guide/parts, components/public/pro-lock
 * Data source: App\Http\Controllers\PublicSite\StyleGuideController
 */

import { Link } from '@inertiajs/react';
import Crumbs from '@/components/public/crumbs';
import ProLock from '@/components/public/pro-lock';
import Seo from '@/components/public/seo';
import SiteIcon from '@/components/public/site-icon';
import {
    Block,
    ButtonList,
    ColorRoles,
    DownloadPanel,
    FallbackNote,
    FontList,
    FontStylesheets,
    PageNav,
    SpacingPanel,
    TypeScaleList,
} from '@/components/public/style-guide/parts';
import type { SiteLook } from '@/components/public/style-guide/parts';
import type { GuideDownload, StyleGuide } from '@/types/style-guide';
import type { Seo as SeoData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    website: {
        name: string;
        domain: string;
        icon: string | null;
        href: string;
    };
    guide: StyleGuide;
    locked: string[];
    is_pro: boolean;
    built_at: string;
    downloads: GuideDownload[];
    seo: SeoData;
};

const SECTIONS = [
    { id: 'fonts', label: 'Fonts' },
    { id: 'type-scale', label: 'Type scale' },
    { id: 'colours', label: 'Colours' },
    { id: 'spacing', label: 'Spacing and shape' },
    { id: 'buttons', label: 'Buttons' },
];

// ──────────────────────────────────────────────
// 2. StyleGuide
// ──────────────────────────────────────────────
export default function StyleGuidePage({
    website,
    guide,
    downloads,
    is_pro,
    built_at,
    seo,
}: Props) {
    const built = guide.built_from;
    // Guides built before styled_pages existed count every page as styled.
    const styledPages = built.styled_pages ?? built.pages;
    const hasData = styledPages > 0;
    // Previews sit on the site's main surface with its main text colour,
    // so they read like the site, in light and dark mode alike.
    const look: SiteLook = {
        surface: guide.colors.surface?.[0]?.hex ?? '#FFFFFF',
        text: guide.colors.text?.[0]?.hex ?? null,
    };

    return (
        <>
            <Seo seo={seo} />
            {hasData ? <FontStylesheets fonts={guide.fonts} /> : null}
            <div className="grid grid-cols-[minmax(0,1fr)] gap-10">
                <header className="grid gap-4">
                    <Crumbs items={seo.breadcrumbs} />
                    <div className="grid gap-8 rounded-xl border border-line bg-surface p-6 md:p-10 lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-start">
                        <div className="grid min-w-0 gap-4">
                            <div className="flex items-center gap-4">
                                <SiteIcon
                                    name={website.name}
                                    icon={website.icon}
                                    size="lg"
                                />
                                <h1 className="text-h1">
                                    {website.name} style guide
                                </h1>
                            </div>
                            {hasData ? (
                                <p className="max-w-prose text-body-l text-ink-muted">
                                    {guide.summary}
                                </p>
                            ) : null}
                            <p className="text-small text-ink-subtle">
                                Measured from {built.pages}{' '}
                                {built.pages === 1 ? 'page' : 'pages'} and{' '}
                                {built.sections} sections of{' '}
                                <Link
                                    href={website.href}
                                    className="rounded-pill text-ink underline-offset-4 hover:underline"
                                >
                                    {website.domain}
                                </Link>
                                {formatDate(built_at)
                                    ? ` · Updated ${formatDate(built_at)}`
                                    : ''}
                            </p>
                            <MissingData
                                styled={styledPages}
                                total={built.pages}
                            />
                        </div>
                        {hasData && downloads.length > 0 ? (
                            <DownloadPanel downloads={downloads} />
                        ) : null}
                        {hasData && !is_pro ? (
                            <DownloadPanel downloads={[]} locked />
                        ) : null}
                    </div>
                </header>

                {hasData ? (
                    <div className="grid gap-8 lg:grid-cols-[12rem_minmax(0,1fr)] lg:gap-12">
                        <PageNav items={SECTIONS} />
                        <div className="grid min-w-0 gap-16">
                            <Block
                                id="fonts"
                                title="Fonts"
                                description={`${guide.fonts.length} ${guide.fonts.length === 1 ? 'family' : 'families'} across the site.`}
                            >
                                <FontList fonts={guide.fonts} look={look} />
                            </Block>

                            <Block
                                id="type-scale"
                                title="Type scale"
                                description="Every text style, set live at its real size."
                                aside={
                                    guide.type_scale ? (
                                        <FallbackNote
                                            fonts={guide.fonts.filter((font) =>
                                                guide.type_scale?.some(
                                                    (role) =>
                                                        role.font === font.name,
                                                ),
                                            )}
                                        />
                                    ) : null
                                }
                            >
                                {guide.type_scale ? (
                                    <TypeScaleList
                                        roles={guide.type_scale}
                                        fonts={guide.fonts}
                                        look={look}
                                    />
                                ) : (
                                    <Locked part="the type scale" />
                                )}
                            </Block>

                            <Block
                                id="colours"
                                title="Colours"
                                description="Grouped by job. Pick a colour to see other sites that use it."
                            >
                                <ColorRoles colors={guide.colors} />
                            </Block>

                            <Block
                                id="spacing"
                                title="Spacing and shape"
                                description="Spacing steps, corner radius and shadows."
                            >
                                {guide.radius && guide.shadows ? (
                                    <SpacingPanel
                                        spacing={guide.spacing}
                                        radius={guide.radius}
                                        shadows={guide.shadows}
                                    />
                                ) : (
                                    <Locked part="spacing, radius and shadows" />
                                )}
                            </Block>

                            <Block
                                id="buttons"
                                title="Buttons"
                                description="The most used styles, drawn with their real values."
                            >
                                {guide.buttons ? (
                                    <ButtonList
                                        buttons={guide.buttons}
                                        look={look}
                                    />
                                ) : (
                                    <Locked part="the button styles" />
                                )}
                            </Block>
                        </div>
                    </div>
                ) : null}
            </div>
        </>
    );
}

// "11 Dec 2026". Empty when the date does not parse.
function formatDate(value: string): string {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return date.toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    });
}

// ──────────────────────────────────────────────
// 3. Locked
// ──────────────────────────────────────────────
function Locked({ part }: { part: string }) {
    return (
        <ProLock
            title={`See ${part} with Pro`}
            description="Pro shows every value and adds DESIGN.md, Tailwind, CSS and tokens.json downloads."
        />
    );
}

// ──────────────────────────────────────────────
// 4. MissingData
// ──────────────────────────────────────────────
// Pages captured before the station read styles (fonts, colours, layout)
// add nothing to the guide. Say so, instead of showing empty blocks.
function MissingData({ styled, total }: { styled: number; total: number }) {
    if (styled >= total) {
        return null;
    }
    const missing = total - styled;

    return (
        <div
            role="status"
            className="grid max-w-prose gap-1 rounded-lg border border-line bg-surface p-5"
        >
            <p className="text-label text-ink">
                {styled === 0
                    ? 'No style data yet'
                    : `Built from ${styled} of ${total} pages`}
            </p>
            <p className="text-body text-ink-muted">
                {missing} {missing === 1 ? 'page was' : 'pages were'} captured
                before we recorded fonts, colours and layout. Approve newer
                captures, or use Reject and retake on these pages, and the guide
                rebuilds on its own.
            </p>
        </div>
    );
}
