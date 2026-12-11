/**
 * Page view
 *
 * One captured page at /sites/{website}/{page}: header with labeled tags,
 * device tabs, the full page with sections outlined on hover, the section
 * list with Copy to AI, and links to the previous and next page of the
 * same website (spec 002 US2-US3, spec 004 US5). A #section-slug in the
 * URL opens the page scrolled to that section and highlights it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types          - page props
 * 2. useAnchor()    - read the hash, scroll, highlight for 2 seconds
 * 3. PageView       - the page
 * 4. Header         - title, website link, tag groups, colors
 * 5. DeviceTabs     - icon + name, only when the page has 2+ devices
 * 6. PageNav        - previous / next page of the same website
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/*
 * Data source: App\Http\Controllers\PublicSite\PageController
 */

import { Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Monitor,
    Smartphone,
    Tablet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import ErrorBoundary from '@/components/error-boundary';
import Crumbs from '@/components/public/crumbs';
import PageCanvas from '@/components/public/page-canvas';
import SectionList, { SectionSheet } from '@/components/public/section-list';
import Seo from '@/components/public/seo';
import { swatchStyle } from '@/lib/browse-url';
import { cn } from '@/lib/utils';
import type {
    DeviceKey,
    PageDetail,
    PageLink,
    Seo as SeoData,
} from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    page: PageDetail;
    seo: SeoData;
};

// ──────────────────────────────────────────────
// 2. useAnchor()
// ──────────────────────────────────────────────
// The browser already jumps to #slug on its own. This adds the highlight
// and re-scrolls once the layout is ready. Unknown anchors do nothing.
export function useAnchor(slugs: string[]): string | null {
    const [active, setActive] = useState<string | null>(null);
    const key = slugs.join('|');

    useEffect(() => {
        let timer: ReturnType<typeof setTimeout> | undefined;

        const read = () => {
            const slug = decodeURIComponent(window.location.hash.slice(1));
            if (!slug || !key.split('|').includes(slug)) {
                return;
            }

            setActive(slug);
            document.getElementById(slug)?.scrollIntoView({ block: 'start' });
            clearTimeout(timer);
            timer = setTimeout(() => setActive(null), 2000);
        };

        read();
        window.addEventListener('hashchange', read);

        return () => {
            window.removeEventListener('hashchange', read);
            clearTimeout(timer);
        };
    }, [key]);

    return active;
}

// ──────────────────────────────────────────────
// 3. PageView
// ──────────────────────────────────────────────
export default function PageView({ page, seo }: Props) {
    const [device, setDevice] = useState<DeviceKey>(
        page.devices[0]?.device ?? 'desktop',
    );
    // The section under the pointer in the list, so its outline shows on
    // the page too. Outlines are otherwise hidden until hovered.
    const [hoveredSlug, setHoveredSlug] = useState<string | null>(null);
    const current = page.devices.find((item) => item.device === device);
    const onDevice = page.sections.filter((section) => section.boxes[device]);
    const activeSlug = useAnchor(onDevice.map((section) => section.slug));
    usePageKeys(page);

    return (
        <>
            <Seo seo={seo} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-6">
                <Header page={page} seo={seo} />
                <div className="flex flex-wrap items-center gap-3">
                    <DeviceTabs
                        page={page}
                        device={device}
                        onChange={setDevice}
                    />
                    {onDevice.length > 0 ? (
                        <SectionSheet
                            sections={onDevice}
                            device={device}
                            activeSlug={activeSlug}
                        />
                    ) : null}
                </div>
                <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
                    <ErrorBoundary message="This page did not load. Try again.">
                        {current ? (
                            <PageCanvas
                                device={current}
                                sections={onDevice}
                                activeSlug={activeSlug}
                                hoveredSlug={hoveredSlug}
                                pageLabel={page.label}
                            />
                        ) : (
                            <p className="rounded-lg border border-line bg-surface p-8 text-body">
                                Images are being prepared. Check back in a few
                                minutes.
                            </p>
                        )}
                    </ErrorBoundary>
                    <aside className="min-w-0">
                        {onDevice.length > 0 ? (
                            <SectionList
                                sections={onDevice}
                                device={device}
                                activeSlug={activeSlug}
                                onHover={setHoveredSlug}
                            />
                        ) : (
                            <p className="rounded-lg border border-line bg-surface p-4 text-small text-ink-muted">
                                No sections marked on this page.
                            </p>
                        )}
                    </aside>
                </div>
                <PageNav previous={page.previous} next={page.next} />
            </div>
        </>
    );
}

// Left and right arrow keys walk the website's pages, unless the person
// is typing in a field.
function usePageKeys(page: PageDetail): void {
    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            const target = event.target as HTMLElement | null;
            if (
                event.altKey ||
                event.ctrlKey ||
                event.metaKey ||
                target?.closest('input, textarea, select, [contenteditable]')
            ) {
                return;
            }

            const link =
                event.key === 'ArrowLeft'
                    ? page.previous
                    : event.key === 'ArrowRight'
                      ? page.next
                      : null;
            if (link) {
                router.visit(link.url);
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [page.previous, page.next]);
}

// ──────────────────────────────────────────────
// 4. Header
// ──────────────────────────────────────────────
// Every tag group has its label ("Industry", "Style"), so a pill never
// has to be guessed. Previous / next sit on the right of the title row.
function Header({ page, seo }: Props) {
    const hasTags = page.tagGroups.length > 0 || page.hues.length > 0;

    return (
        <div className="grid gap-3">
            <Crumbs items={seo.breadcrumbs} />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <h1 className="min-w-0 text-h1">{page.title}</h1>
                <PageNav previous={page.previous} next={page.next} compact />
            </div>
            <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-body text-ink-muted">
                <Link
                    href={page.website.url}
                    className="rounded-pill text-ink underline-offset-4 hover:underline"
                >
                    {page.website.name}
                </Link>
                <a
                    href={page.liveUrl}
                    rel="nofollow noopener"
                    target="_blank"
                    className="rounded-pill underline-offset-4 hover:text-ink hover:underline"
                >
                    Visit live page
                </a>
            </p>
            {hasTags ? (
                <dl className="flex flex-wrap gap-x-6 gap-y-3">
                    {page.tagGroups.map((group) => (
                        <TagGroupRow key={group.label} label={group.label}>
                            {group.tags.map((tag) => (
                                <li key={tag.href}>
                                    <Link href={tag.href} className={tagClass}>
                                        {tag.label}
                                    </Link>
                                </li>
                            ))}
                        </TagGroupRow>
                    ))}
                    {page.hues.length > 0 ? (
                        <TagGroupRow label="Colors">
                            {page.hues.map((hue) => (
                                <li key={hue.slug}>
                                    <Link
                                        href={hue.href}
                                        className={cn(tagClass, 'gap-2')}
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
                        </TagGroupRow>
                    ) : null}
                </dl>
            ) : null}
        </div>
    );
}

const tagClass =
    'inline-flex h-8 items-center rounded-pill border border-line bg-surface px-3 text-caption text-ink hover:bg-surface-muted';

function TagGroupRow({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-1.5">
            <dt className="text-caption text-ink-muted">{label}</dt>
            <dd>
                <ul className="flex flex-wrap gap-2">{children}</ul>
            </dd>
        </div>
    );
}

// ──────────────────────────────────────────────
// 5. DeviceTabs
// ──────────────────────────────────────────────
// Segmented pills (DESIGN.md Tabs), each with its device icon. Hidden
// for a single device.
const deviceIcons: Record<DeviceKey, LucideIcon> = {
    desktop: Monitor,
    tablet: Tablet,
    mobile: Smartphone,
};

function DeviceTabs({
    page,
    device,
    onChange,
}: {
    page: PageDetail;
    device: DeviceKey;
    onChange: (device: DeviceKey) => void;
}) {
    if (page.devices.length < 2) {
        return null;
    }

    return (
        <div
            role="tablist"
            aria-label="Device"
            className="inline-flex gap-1 overflow-x-auto rounded-pill bg-surface-muted p-1 whitespace-nowrap"
        >
            {page.devices.map((item) => {
                const Icon = deviceIcons[item.device];

                return (
                    <button
                        key={item.device}
                        type="button"
                        role="tab"
                        aria-selected={item.device === device}
                        onClick={() => onChange(item.device)}
                        className={cn(
                            'inline-flex h-8 items-center gap-2 rounded-pill px-4 text-label transition-colors duration-150',
                            item.device === device
                                ? 'bg-surface text-ink shadow-rest'
                                : 'text-ink-muted hover:text-ink',
                        )}
                    >
                        <Icon aria-hidden="true" className="size-4" />
                        {item.label}
                    </button>
                );
            })}
        </div>
    );
}

// ──────────────────────────────────────────────
// 6. PageNav
// ──────────────────────────────────────────────
// Previous and next pages of the same website. The compact version sits
// beside the title (arrows only, names in the tooltip and label); the
// full one closes the page with both page names. The first page has no
// previous, the last no next.
function PageNav({
    previous,
    next,
    compact = false,
}: {
    previous: PageLink | null;
    next: PageLink | null;
    compact?: boolean;
}) {
    if (!previous && !next) {
        return null;
    }

    if (compact) {
        return (
            <nav
                aria-label="Other pages of this website"
                className="flex gap-2"
            >
                <ArrowLink link={previous} direction="previous" compact />
                <ArrowLink link={next} direction="next" compact />
            </nav>
        );
    }

    return (
        <nav
            aria-label="Other pages of this website"
            className="grid grid-cols-2 gap-3 border-t border-line pt-6"
        >
            <div>
                <ArrowLink link={previous} direction="previous" />
            </div>
            <div className="flex justify-end">
                <ArrowLink link={next} direction="next" />
            </div>
        </nav>
    );
}

function ArrowLink({
    link,
    direction,
    compact = false,
}: {
    link: PageLink | null;
    direction: 'previous' | 'next';
    compact?: boolean;
}) {
    const Icon = direction === 'previous' ? ArrowLeft : ArrowRight;
    const label = direction === 'previous' ? 'Previous page' : 'Next page';

    if (!link) {
        return compact ? (
            <span
                aria-hidden="true"
                className="inline-flex size-10 items-center justify-center rounded-pill border border-line text-ink-subtle opacity-40"
            >
                <Icon className="size-4" />
            </span>
        ) : null;
    }

    if (compact) {
        return (
            <Link
                href={link.url}
                aria-label={`${label}: ${link.title}`}
                title={`${label}: ${link.title}`}
                className="inline-flex size-10 items-center justify-center rounded-pill border border-line bg-surface text-ink transition-colors duration-150 hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
            >
                <Icon aria-hidden="true" className="size-4" />
            </Link>
        );
    }

    return (
        <Link
            href={link.url}
            className={cn(
                'group inline-flex max-w-full items-center gap-3 rounded-pill border border-line bg-surface py-2 text-ink transition-colors duration-150 hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none',
                direction === 'previous' ? 'pr-5 pl-3' : 'pr-3 pl-5',
            )}
        >
            {direction === 'previous' ? (
                <Icon
                    aria-hidden="true"
                    className="size-4 shrink-0 transition-transform duration-150 group-hover:-translate-x-0.5"
                />
            ) : null}
            <span className="grid min-w-0 text-left">
                <span className="text-caption text-ink-muted">{label}</span>
                <span className="truncate text-label">{link.title}</span>
            </span>
            {direction === 'next' ? (
                <Icon
                    aria-hidden="true"
                    className="size-4 shrink-0 transition-transform duration-150 group-hover:translate-x-0.5"
                />
            ) : null}
        </Link>
    );
}
