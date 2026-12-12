/**
 * SectionTypeShow
 *
 * /sections/{type}: real examples of one section type (spec 011, US7).
 * Desktop crops first, with a device switch. Each card links to the
 * section inside its page and has Copy prompt.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types           - props
 * 2. SectionTypeShow - heading, device switch, grid, pagination
 * 3. DeviceSwitch    - Desktop, Tablet, Mobile links
 * 4. SectionCard     - crop, site, page, Copy prompt
 * ---------------------------------------------------------
 *
 * Dependencies: Seo, Crumbs, Pagination, SiteIcon, CopyPromptButton
 * Data source: App\Http\Controllers\PublicSite\SectionTypeController::show()
 */

import { Link } from '@inertiajs/react';
import CopyPromptButton from '@/components/public/copy-prompt-button';
import Crumbs from '@/components/public/crumbs';
import Pagination from '@/components/public/pagination';
import Seo from '@/components/public/seo';
import SiteIcon from '@/components/public/site-icon';
import { cn } from '@/lib/utils';
import type {
    CopyPayload,
    Paginated,
    PublicImage,
    Seo as SeoData,
    WebsiteRef,
} from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
export type SectionExample = {
    id: number;
    title: string;
    alt: string;
    href: string;
    page: string;
    website: WebsiteRef;
    image: PublicImage | null;
    copy: CopyPayload;
    copy_image: string;
};

type Props = {
    type: { name: string; slug: string };
    device: string;
    devices: string[];
    sections: Paginated<SectionExample>;
    seo: SeoData;
};

const DEVICE_LABELS: Record<string, string> = {
    desktop: 'Desktop',
    tablet: 'Tablet',
    mobile: 'Mobile',
};

// ──────────────────────────────────────────────
// 2. SectionTypeShow
// ──────────────────────────────────────────────
// Phone crops are narrow and tall, so the mobile grid has more columns.
export default function SectionTypeShow({
    type,
    device,
    devices,
    sections,
    seo,
}: Props) {
    const base = `/sections/${type.slug}`;

    return (
        <>
            <Seo seo={seo} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-8">
                <header className="grid gap-3">
                    <Crumbs items={seo.breadcrumbs} />
                    <h1 className="text-h1">{seo.heading ?? type.name}</h1>
                    {seo.lede ? (
                        <p className="max-w-prose text-body-l text-ink-muted">
                            {seo.lede}
                        </p>
                    ) : null}
                </header>
                <DeviceSwitch base={base} current={device} devices={devices} />
                {sections.items.length === 0 ? (
                    <p className="text-body text-ink-muted">
                        No {DEVICE_LABELS[device]?.toLowerCase() ?? device}{' '}
                        captures of this section yet.
                    </p>
                ) : (
                    <ul
                        className={cn(
                            'grid gap-6',
                            device === 'mobile'
                                ? 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4'
                                : 'grid-cols-1 lg:grid-cols-2',
                        )}
                    >
                        {sections.items.map((section, index) => (
                            <li key={section.id}>
                                <SectionCard
                                    section={section}
                                    priority={index === 0}
                                />
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination page={sections} />
            </div>
        </>
    );
}

// ──────────────────────────────────────────────
// 3. DeviceSwitch
// ──────────────────────────────────────────────
// Plain links, so each device view has its own address.
function DeviceSwitch({
    base,
    current,
    devices,
}: {
    base: string;
    current: string;
    devices: string[];
}) {
    return (
        <nav aria-label="Device" className="flex flex-wrap gap-2">
            {devices.map((value) => (
                <Link
                    key={value}
                    href={
                        value === 'desktop' ? base : `${base}?device=${value}`
                    }
                    preserveScroll
                    aria-current={value === current ? 'page' : undefined}
                    className={cn(
                        'inline-flex h-9 items-center rounded-pill border px-4 text-label focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none',
                        value === current
                            ? 'border-ink bg-ink text-surface'
                            : 'border-line bg-surface text-ink hover:bg-surface-muted',
                    )}
                >
                    {DEVICE_LABELS[value] ?? value}
                </Link>
            ))}
        </nav>
    );
}

// ──────────────────────────────────────────────
// 4. SectionCard
// ──────────────────────────────────────────────
// The crop links to the section in its page. Copy prompt sits outside
// the link, so a click copies without leaving the list.
function SectionCard({
    section,
    priority,
}: {
    section: SectionExample;
    priority: boolean;
}) {
    return (
        <article className="grid gap-3 rounded-lg border border-line bg-surface p-3 shadow-rest">
            <Link
                href={section.href}
                className="block overflow-hidden rounded-md bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
            >
                {section.image ? (
                    <img
                        src={section.image.src}
                        width={section.image.width}
                        height={section.image.height}
                        alt={section.alt}
                        loading={priority ? 'eager' : 'lazy'}
                        fetchPriority={priority ? 'high' : 'auto'}
                        decoding="async"
                        className="block h-auto max-h-[36rem] w-full object-cover object-top"
                    />
                ) : (
                    <span className="flex aspect-[16/9] items-center justify-center text-small text-ink-subtle">
                        Preview coming soon
                    </span>
                )}
            </Link>
            <div className="flex items-center gap-3 px-1">
                <SiteIcon
                    name={section.website.name}
                    icon={section.website.icon}
                />
                <Link href={section.href} className="min-w-0 flex-1">
                    <span className="block truncate text-label text-ink">
                        {section.website.name}
                    </span>
                    <span className="block truncate text-small text-ink-muted">
                        {section.page}
                    </span>
                </Link>
                <CopyPromptButton
                    imageUrl={section.copy_image}
                    screenshotUrl={section.image?.src ?? null}
                    payload={section.copy}
                    label={section.alt}
                    compact
                />
            </div>
        </article>
    );
}
