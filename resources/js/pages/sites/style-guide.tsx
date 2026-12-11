/**
 * Style guide page
 *
 * A website's style guide at /sites/{website}/style-guide (spec 006, US1):
 * summary, fonts and colours for everyone; type scale, spacing, radius,
 * shadows, buttons and downloads for Pro. Locked parts arrive as null and
 * show ProLock instead.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types        - page props
 * 2. StyleGuide   - header, summary, then one block per part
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
    DownloadLinks,
    FontList,
    SpacingPanel,
    TypeScaleList,
} from '@/components/public/style-guide/parts';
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

// ──────────────────────────────────────────────
// 2. StyleGuide
// ──────────────────────────────────────────────
export default function StyleGuidePage({
    website,
    guide,
    downloads,
    seo,
}: Props) {
    const built = guide.built_from;
    // Guides built before styled_pages existed count every page as styled.
    const styledPages = built.styled_pages ?? built.pages;
    const hasData = styledPages > 0;

    return (
        <>
            <Seo seo={seo} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-10">
                <header className="grid gap-3">
                    <Crumbs items={seo.breadcrumbs} />
                    <div className="flex items-center gap-4">
                        <SiteIcon
                            name={website.name}
                            icon={website.icon}
                            size="lg"
                        />
                        <div className="grid min-w-0 gap-1">
                            <h1 className="text-h1">
                                {website.name} style guide
                            </h1>
                            <p className="text-caption text-ink-muted">
                                Measured from {built.pages}{' '}
                                {built.pages === 1 ? 'page' : 'pages'} and{' '}
                                {built.sections} sections of{' '}
                                <Link
                                    href={website.href}
                                    className="rounded-pill text-ink underline-offset-4 hover:underline"
                                >
                                    {website.domain}
                                </Link>
                            </p>
                        </div>
                    </div>
                    {hasData ? (
                        <p className="max-w-prose text-body-l text-ink-muted">
                            {guide.summary}
                        </p>
                    ) : null}
                    <MissingData styled={styledPages} total={built.pages} />
                    {hasData && downloads.length > 0 ? (
                        <DownloadLinks downloads={downloads} />
                    ) : null}
                </header>

                {hasData ? (
                    <>
                        <Block id="fonts" title="Fonts">
                            <FontList fonts={guide.fonts} />
                        </Block>

                        <Block id="type-scale" title="Type scale">
                            {guide.type_scale ? (
                                <TypeScaleList roles={guide.type_scale} />
                            ) : (
                                <Locked part="the type scale" />
                            )}
                        </Block>

                        <Block id="colours" title="Colours">
                            <ColorRoles colors={guide.colors} />
                        </Block>

                        <Block id="spacing" title="Spacing, radius and shadows">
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

                        <Block id="buttons" title="Buttons">
                            {guide.buttons ? (
                                <ButtonList buttons={guide.buttons} />
                            ) : (
                                <Locked part="the button styles" />
                            )}
                        </Block>
                    </>
                ) : null}
            </div>
        </>
    );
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
