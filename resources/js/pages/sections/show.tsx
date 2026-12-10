/**
 * Section page
 *
 * One public section at /sites/{website}/{page}/{section}: the
 * watermarked image with device tabs, what it is, its tags and colors,
 * and more sections of the same type.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types         - page props
 * 2. SectionPage   - the page
 * 3. DeviceViewer  - device tabs (only devices with an image) and image
 * 4. Details       - title, source, description, tags, colors
 * 5. Similar       - more of the same type
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/*
 * Data source: App\Http\Controllers\PublicSite\SectionController
 */

import { Link } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import { useState } from 'react';
import ErrorBoundary from '@/components/error-boundary';
import Crumbs from '@/components/public/crumbs';
import SectionCard, { SectionCardGrid } from '@/components/public/section-card';
import Seo from '@/components/public/seo';
import { swatchStyle } from '@/lib/hub-url';
import { cn } from '@/lib/utils';
import type {
    DeviceImage,
    SectionCard as SectionCardData,
    SectionDetail,
    Seo as SeoData,
} from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    section: SectionDetail;
    similar: SectionCardData[];
    seo: SeoData;
};

const DEVICE_LABELS: Record<DeviceImage['device'], string> = {
    desktop: 'Desktop',
    tablet: 'Tablet',
    mobile: 'Mobile',
};

// ──────────────────────────────────────────────
// 2. SectionPage
// ──────────────────────────────────────────────
export default function SectionPage({ section, similar, seo }: Props) {
    return (
        <>
            <Seo seo={seo} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-8">
                <Crumbs items={seo.breadcrumbs} />
                <div className="grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <ErrorBoundary message="The image did not load. Try again.">
                        <DeviceViewer section={section} />
                    </ErrorBoundary>
                    <Details section={section} />
                </div>
                <Similar section={section} similar={similar} />
            </div>
        </>
    );
}

// ──────────────────────────────────────────────
// 3. DeviceViewer
// ──────────────────────────────────────────────
// Tabs only show when there is more than one device, and only for
// devices that have an image (FR-023: tablet and mobile are optional).
export function DeviceViewer({ section }: { section: SectionDetail }) {
    const [current, setCurrent] = useState(section.devices[0]?.device);
    const image = section.devices.find((item) => item.device === current);

    return (
        <div className="grid gap-4">
            {section.devices.length > 1 ? (
                <div
                    role="tablist"
                    aria-label="Device"
                    className="inline-flex w-fit gap-1 rounded-pill bg-surface-muted p-1"
                >
                    {section.devices.map((item) => (
                        <button
                            key={item.device}
                            type="button"
                            role="tab"
                            aria-selected={item.device === current}
                            onClick={() => setCurrent(item.device)}
                            className={cn(
                                'h-8 rounded-pill px-4 text-label transition-colors duration-150',
                                item.device === current
                                    ? 'bg-surface text-ink shadow-rest'
                                    : 'text-ink-muted hover:text-ink',
                            )}
                        >
                            {DEVICE_LABELS[item.device]}
                        </button>
                    ))}
                </div>
            ) : null}
            <div className="overflow-hidden rounded-lg border border-line bg-surface-sunken">
                {image ? (
                    <img
                        key={image.device}
                        src={image.src}
                        width={image.width}
                        height={image.height}
                        alt={`${section.type.name} section, ${section.website.name}, ${DEVICE_LABELS[image.device]}`}
                        fetchPriority="high"
                        className={cn(
                            'mx-auto block h-auto',
                            image.device === 'desktop'
                                ? 'w-full'
                                : 'max-w-full',
                        )}
                    />
                ) : (
                    <p className="p-8 text-body text-ink-muted">
                        No image for this section yet.
                    </p>
                )}
            </div>
            {section.watermarked ? (
                <p className="text-small text-ink-subtle">
                    Watermarked preview. Pro members get the clean HD file.
                </p>
            ) : null}
        </div>
    );
}

// ──────────────────────────────────────────────
// 4. Details
// ──────────────────────────────────────────────
// The live page link is nofollow: it is a source credit, not an
// endorsement, and it opens in a new tab so the gallery stays open.
function Details({ section }: { section: SectionDetail }) {
    return (
        <aside className="grid content-start gap-6">
            <div className="grid gap-2">
                <h1 className="text-h1">{section.title}</h1>
                <a
                    href={section.page.liveUrl}
                    target="_blank"
                    rel="nofollow noopener noreferrer"
                    className="inline-flex w-fit items-center gap-1 rounded-pill text-label text-ink-muted underline-offset-4 hover:text-ink hover:underline"
                >
                    {section.website.name}
                    {section.page.type ? `, ${section.page.type} page` : ''}
                    <ExternalLink aria-hidden="true" className="size-4" />
                    <span className="sr-only">(opens the live page)</span>
                </a>
            </div>
            {section.description ? (
                <p className="text-body text-ink-muted">
                    {section.description}
                </p>
            ) : null}
            {section.tags.length > 0 ? (
                <div className="grid gap-2">
                    <h2 className="text-label">Tags</h2>
                    <ul className="flex flex-wrap gap-2">
                        {section.tags.map((tag) => (
                            <li key={tag.label}>
                                {tag.href ? (
                                    <Link
                                        href={tag.href}
                                        className="inline-flex h-8 items-center rounded-pill bg-surface-muted px-3 text-caption text-ink-muted hover:text-ink"
                                    >
                                        {tag.label}
                                    </Link>
                                ) : (
                                    <span className="inline-flex h-8 items-center rounded-pill bg-surface-muted px-3 text-caption text-ink-muted">
                                        {tag.label}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            ) : null}
            {section.colors.palette.length > 0 ? (
                <div className="grid gap-2">
                    <h2 className="text-label">Colors</h2>
                    <ul className="flex flex-wrap gap-3">
                        {section.colors.palette.map((color) => (
                            <li
                                key={color.hex}
                                className="flex items-center gap-2 text-small text-ink-muted uppercase tabular-nums"
                            >
                                <span
                                    aria-hidden="true"
                                    className="size-6 rounded-pill border border-line"
                                    style={{ backgroundColor: color.hex }}
                                />
                                {color.hex}
                            </li>
                        ))}
                    </ul>
                    {section.colors.hues.length > 0 ? (
                        <ul className="flex flex-wrap gap-2">
                            {section.colors.hues.map((hue) => (
                                <li key={hue.slug}>
                                    <Link
                                        href={hue.href}
                                        className="inline-flex h-8 items-center gap-2 rounded-pill bg-surface-muted px-3 text-caption text-ink-muted hover:text-ink"
                                    >
                                        <span
                                            aria-hidden="true"
                                            className="size-3 rounded-pill border border-line"
                                            style={swatchStyle(hue.swatch)}
                                        />
                                        {hue.name}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    ) : null}
                </div>
            ) : null}
        </aside>
    );
}

// ──────────────────────────────────────────────
// 5. Similar
// ──────────────────────────────────────────────
function Similar({
    section,
    similar,
}: {
    section: SectionDetail;
    similar: SectionCardData[];
}) {
    if (similar.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby="similar-title" className="grid gap-6 pt-8">
            <div className="flex items-center justify-between gap-4">
                <h2 id="similar-title" className="text-h2">
                    More {section.type.name.toLowerCase()} sections
                </h2>
                <Link
                    href={`/sections/${section.type.slug}`}
                    className="inline-flex h-10 shrink-0 items-center rounded-pill border border-line bg-surface px-4 text-label hover:bg-surface-muted"
                >
                    See all
                </Link>
            </div>
            <SectionCardGrid>
                {similar.map((card) => (
                    <SectionCard key={card.id} section={card} />
                ))}
            </SectionCardGrid>
        </section>
    );
}
