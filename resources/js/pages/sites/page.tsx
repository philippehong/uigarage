/**
 * Page view
 *
 * One captured page at /sites/{website}/{page}: header with tags, device
 * tabs, the full page with outlined sections, and the section list with
 * Copy prompt (spec 002, US2 and US3). A #section-slug in the URL opens
 * the page scrolled to that section and highlights it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types          - page props
 * 2. useAnchor()    - read the hash, scroll, highlight for 2 seconds
 * 3. PageView       - the page
 * 4. Header         - title, TLDR, website icon and link, live link, category groups
 * 5. DeviceTabs     - icon + label, only when the page has 2+ devices
 * 6. SiblingNav     - previous and next page of the same website
 * 7. livePath()     - "github.com/pricing" for the live link
 * Arriving from a filtered list (?q, ?section, ?color, ?keyword), the
 * MatchStrip sits above the device row and the matching sections keep
 * their outline, label and quote (2026-12-12 audit). ?device opens the
 * device the list showed.
 * The aside opens with PageActions (2026-12-12): a style guide teaser,
 * Copy DESIGN.md, Download PNG and Save. On phones the aside comes
 * before the screenshot, so the box is not buried under a long page.
 * SocialPreview (spec 006 US6) sits beside the title on desktop and
 * under the screenshot on phones. Section rows keep their own Save.
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/*
 * Data source: App\Http\Controllers\PublicSite\PageController
 */

import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    ExternalLink,
    Monitor,
    Palette,
    Smartphone,
    Tablet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import ErrorBoundary from '@/components/error-boundary';
import Crumbs from '@/components/public/crumbs';
import PageCanvas from '@/components/public/page-canvas';
import MatchStrip, { useMatchSteps } from '@/components/public/match-strip';
import PageActions from '@/components/public/page-actions';
import SectionList, { SectionSheet } from '@/components/public/section-list';
import Seo from '@/components/public/seo';
import SiteIcon from '@/components/public/site-icon';
import SocialPreview from '@/components/public/social-preview';
import { swatchStyle } from '@/lib/browse-url';
import { useFlag } from '@/lib/feature-flags';
import { cn } from '@/lib/utils';
import type {
    DeviceKey,
    PageDetail,
    PageMatches,
    PageSibling,
    SavesState,
    Seo as SeoData,
    StyleGuidePreview,
} from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type Props = {
    page: PageDetail;
    seo: SeoData;
    /** Set when the site has a built style guide (spec 006). */
    style_guide_href?: string | null;
    /** Swatches, fonts and DESIGN.md for the action box. Null without a guide. */
    style_guide?: StyleGuidePreview | null;
    /** Save state (spec 009). Null or missing when the saves flag is off. */
    saves?: SavesState | null;
    /** The list's section filters, when the page was opened from one. */
    matches?: PageMatches | null;
    /** The device the list showed, opened first when the page has it. */
    device?: DeviceKey | null;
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
export default function PageView({
    page,
    seo,
    style_guide_href,
    style_guide = null,
    saves = null,
    matches = null,
    device: listDevice = null,
}: Props) {
    // The list's device wins when this page was captured on it, so the
    // screenshot matches the card the person clicked.
    const [device, setDevice] = useState<DeviceKey>(
        listDevice && page.devices.some((item) => item.device === listDevice)
            ? listDevice
            : (page.devices[0]?.device ?? 'desktop'),
    );
    const current = page.devices.find((item) => item.device === device);
    // Same check as the header link: a stale prop never shows the guide.
    const guidesOn = useFlag('style-guides');
    const onDevice = page.sections.filter((section) => section.boxes[device]);
    const activeSlug = useAnchor(onDevice.map((section) => section.slug));

    // ── Matches from the list ──
    // Only the matching sections on this device, in page order, so "next"
    // walks down the screenshot. The quote rides along per slug.
    const matchedSnippets = new Map(
        (matches?.sections ?? []).map((item) => [item.slug, item.snippet]),
    );
    const matchedSlugs = onDevice
        .map((section) => section.slug)
        .filter((slug) => matchedSnippets.has(slug));
    const matched = matches
        ? Object.fromEntries(
              matchedSlugs.map((slug) => [
                  slug,
                  matchedSnippets.get(slug) ?? null,
              ]),
          )
        : null;
    // Only a word search marks words; other filters have no words to mark.
    const search =
        matches && matches.label.startsWith('Says: ')
            ? matches.label.slice('Says: '.length)
            : null;
    const steps = useMatchSteps(matchedSlugs);
    const currentSlug = matchedSlugs[steps.current] ?? null;
    const fullPage = current
        ? { device: current, label: page.label }
        : undefined;

    return (
        <>
            <Seo seo={seo} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-6">
                <Header
                    page={page}
                    seo={seo}
                    style_guide_href={style_guide_href}
                />
                {matches ? (
                    <MatchStrip
                        matches={matches}
                        slugs={matchedSlugs}
                        current={steps.current}
                        onStep={steps.step}
                        plainUrl={page.url}
                    />
                ) : null}
                <div className="flex flex-wrap items-center justify-between gap-3">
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
                                fullPage={fullPage}
                                saves={saves}
                                matched={matched}
                                search={search}
                            />
                        ) : null}
                    </div>
                    <SiblingNav siblings={page.siblings} />
                </div>
                <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <ErrorBoundary message="This page did not load. Try again.">
                        {current ? (
                            <PageCanvas
                                device={current}
                                sections={onDevice}
                                activeSlug={activeSlug}
                                pageLabel={page.label}
                                matched={matched}
                                currentSlug={currentSlug}
                                search={search}
                            />
                        ) : (
                            <p className="rounded-lg border border-line bg-surface p-8 text-body">
                                Images are being prepared. Check back in a few
                                minutes.
                            </p>
                        )}
                    </ErrorBoundary>
                    {/* order-first: on phones the box comes before the
                        screenshot. The sticky section list is desktop only. */}
                    <aside className="order-first grid min-w-0 content-start gap-6 lg:order-none">
                        {/* Above the sticky section list, so it scrolls away
                            instead of sliding under the list. */}
                        <PageActions
                            pageId={page.id}
                            pageLabel={page.label}
                            websiteName={page.website.name}
                            styleGuide={guidesOn ? style_guide : null}
                            device={current}
                            saves={saves}
                        />
                        {onDevice.length > 0 ? (
                            <SectionList
                                sections={onDevice}
                                device={device}
                                activeSlug={activeSlug}
                                fullPage={fullPage}
                                saves={saves}
                                matched={matched}
                                search={search}
                            />
                        ) : (
                            <p className="rounded-lg border border-line bg-surface p-4 text-small text-ink-muted">
                                No sections marked on this page.
                            </p>
                        )}
                    </aside>
                </div>
                <SocialPreview social={page.social} className="lg:hidden" />
            </div>
        </>
    );
}

// ──────────────────────────────────────────────
// 4. Header
// ──────────────────────────────────────────────
function Header({
    page,
    seo,
    style_guide_href,
}: Pick<Props, 'page' | 'seo' | 'style_guide_href'>) {
    // The server already leaves the link out when the flag is off; the
    // flag check here keeps a stale prop from showing it.
    const showStyleGuide = useFlag('style-guides') && Boolean(style_guide_href);

    return (
        // Two columns on desktop: the title block, and the social preview
        // in the space beside it, lined up with the aside below.
        <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div className="grid content-start gap-3">
                <Crumbs items={seo.breadcrumbs} />
                <h1 className="min-w-0 text-h1">{page.title}</h1>
                {/* Two-sentence TLDR, also the meta description (SEO). */}
                {page.description ? (
                    <p className="max-w-prose text-body-l text-ink-muted">
                        {page.description}
                    </p>
                ) : null}
                <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-body text-ink-muted">
                    <Link
                        href={page.website.url}
                        className="inline-flex items-center gap-2 rounded-pill text-ink underline-offset-4 hover:underline"
                    >
                        <SiteIcon
                            name={page.website.name}
                            icon={page.website.icon}
                        />
                        {page.website.name}
                    </Link>
                    <a
                        href={page.liveUrl}
                        rel="nofollow noopener"
                        target="_blank"
                        className="inline-flex min-w-0 items-center gap-1.5 rounded-pill underline-offset-4 hover:text-ink hover:underline"
                    >
                        {/* The live address ("github.com/pricing") tells pages of one
                        site apart better than any title the site wrote. */}
                        <span className="truncate">
                            {livePath(page.website.domain, page.path)}
                        </span>
                        <ExternalLink aria-hidden="true" className="size-4" />
                        <span className="sr-only">
                            Visit live page (opens in a new tab)
                        </span>
                    </a>
                    {showStyleGuide && style_guide_href ? (
                        <Link
                            href={style_guide_href}
                            className="inline-flex items-center gap-1.5 rounded-pill text-ink underline-offset-4 hover:underline"
                        >
                            <Palette aria-hidden="true" className="size-4" />
                            Style guide
                        </Link>
                    ) : null}
                </p>
                {page.facets.length > 0 ? (
                    <dl className="flex flex-wrap gap-x-8 gap-y-3">
                        {page.facets.map((facet) => (
                            <div key={facet.label} className="grid gap-1.5">
                                <dt className="text-caption text-ink-muted">
                                    {facet.label}
                                </dt>
                                <dd>
                                    <ul className="flex flex-wrap gap-2">
                                        {facet.items.map((item) => (
                                            <li key={item.href}>
                                                <Link
                                                    href={item.href}
                                                    className="inline-flex h-8 items-center gap-2 rounded-pill border border-line bg-surface px-3 text-caption text-ink transition-colors duration-150 hover:bg-surface-muted"
                                                >
                                                    {item.swatch ? (
                                                        <span
                                                            aria-hidden="true"
                                                            className="size-3 rounded-pill border border-line"
                                                            style={swatchStyle(
                                                                item.swatch,
                                                            )}
                                                        />
                                                    ) : null}
                                                    {item.label}
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>
                                </dd>
                            </div>
                        ))}
                    </dl>
                ) : null}
            </div>
            <SocialPreview social={page.social} className="hidden lg:grid" />
        </div>
    );
}

// ──────────────────────────────────────────────
// 5. DeviceTabs
// ──────────────────────────────────────────────
// Segmented pills (DESIGN.md Tabs), each with its device icon. Hidden for
// a single device.
const DEVICE_ICONS: Record<DeviceKey, LucideIcon> = {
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
                const Icon = DEVICE_ICONS[item.device];

                return (
                    <button
                        key={item.device}
                        type="button"
                        role="tab"
                        aria-selected={item.device === device}
                        onClick={() => onChange(item.device)}
                        className={cn(
                            'inline-flex h-8 items-center gap-2 rounded-pill px-4 text-label',
                            item.device === device
                                ? 'bg-surface text-ink shadow-rest'
                                : 'text-ink-muted hover:text-ink',
                        )}
                    >
                        <Icon
                            aria-hidden="true"
                            strokeWidth={1.75}
                            className="size-4"
                        />
                        {item.label}
                    </button>
                );
            })}
        </div>
    );
}

// ──────────────────────────────────────────────
// 6. SiblingNav
// ──────────────────────────────────────────────
// Walk through a website page by page. Each side names its page, so the
// reader knows where the arrow goes. Missing sides are left out.
function SiblingNav({
    siblings,
}: {
    siblings: { previous: PageSibling | null; next: PageSibling | null };
}) {
    if (!siblings.previous && !siblings.next) {
        return null;
    }

    const linkClass =
        'inline-flex h-10 max-w-60 items-center gap-2 rounded-pill border border-line bg-surface px-4 text-label text-ink transition-colors duration-150 hover:bg-surface-muted';

    return (
        <nav aria-label="Other pages of this website" className="flex gap-2">
            {siblings.previous ? (
                <Link
                    href={siblings.previous.url}
                    rel="prev"
                    className={linkClass}
                >
                    <ArrowLeft aria-hidden="true" className="size-4 shrink-0" />
                    <span className="sr-only">Previous page: </span>
                    <span className="truncate">{siblings.previous.label}</span>
                </Link>
            ) : null}
            {siblings.next ? (
                <Link href={siblings.next.url} rel="next" className={linkClass}>
                    <span className="sr-only">Next page: </span>
                    <span className="truncate">{siblings.next.label}</span>
                    <ArrowRight
                        aria-hidden="true"
                        className="size-4 shrink-0"
                    />
                </Link>
            ) : null}
        </nav>
    );
}

// ──────────────────────────────────────────────
// 7. livePath()
// ──────────────────────────────────────────────
// "github.com" + "/pricing" reads "github.com/pricing"; the home page is
// just the domain.
export function livePath(domain: string, path: string): string {
    return path === '/' || path === '' ? domain : `${domain}${path}`;
}
