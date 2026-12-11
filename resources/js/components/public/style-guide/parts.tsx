/**
 * Style guide parts
 *
 * The blocks of a website's style guide page (spec 006, US1), laid out
 * like a design-system doc. Each block shows one part of the guide; the
 * page decides which ones are locked. Previews (font tiles, text styles,
 * swatches, buttons) use the site's own values inline, on the site's own
 * surface colour: they are content, not our design tokens.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Block            - titled section with an optional note on the right
 * 2. PageNav          - "On this page" links to each block
 * 3. FontStylesheets  - loads the site's open fonts for live previews
 * 4. FontList         - "Aa" tile in the font, source, roles, weights
 * 5. TypeScaleList    - one row per text style, set live at its real size
 * 6. ColorRoles       - swatches per role, each a link to sites using the hue
 * 7. SpacingPanel     - spacing steps, radius and shadows
 * 8. ButtonList       - filled and outline previews with their values
 * 9. DownloadPanel    - DESIGN.md first, then Tailwind, CSS, tokens.json
 * 10. Helpers         - labels and formatting
 * ---------------------------------------------------------
 *
 * Dependencies: lucide-react, lib/site-fonts
 * Data source: App\Http\Controllers\PublicSite\StyleGuideController
 */

import { Head, Link } from '@inertiajs/react';
import { Download, ExternalLink, Info } from 'lucide-react';
import type { CSSProperties, ReactNode } from 'react';
import {
    fontStack,
    fontStylesheet,
    isFallbackFont,
    readableOn,
} from '@/lib/site-fonts';
import PaywallPopover from '@/components/public/paywall-popover';
import { cn } from '@/lib/utils';
import type {
    ColorRole,
    GuideButton,
    GuideColor,
    GuideDownload,
    GuideFont,
    GuideRadius,
    GuideShadow,
    TypeRole,
} from '@/types/style-guide';

// The site's own look, passed to every preview so it reads like the site.
export type SiteLook = { surface: string; text: string | null };

// ──────────────────────────────────────────────
// 1. Block
// ──────────────────────────────────────────────
export function Block({
    id,
    title,
    description,
    aside,
    children,
}: {
    id: string;
    title: string;
    description?: string;
    aside?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section
            aria-labelledby={id}
            className="grid scroll-mt-24 gap-5"
            id={`${id}-block`}
        >
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div className="grid gap-1">
                    <h2 id={id} className="text-h2">
                        {title}
                    </h2>
                    {description ? (
                        <p className="text-body text-ink-muted">
                            {description}
                        </p>
                    ) : null}
                </div>
                {aside}
            </div>
            {children}
        </section>
    );
}

// ──────────────────────────────────────────────
// 2. PageNav
// ──────────────────────────────────────────────
// A row of pills on mobile, a sticky list beside the content on desktop.
export function PageNav({ items }: { items: { id: string; label: string }[] }) {
    return (
        <nav
            aria-label="On this page"
            className="lg:sticky lg:top-24 lg:self-start"
        >
            <p className="mb-2 hidden px-3 text-caption text-ink-subtle lg:block">
                On this page
            </p>
            <ul className="-mx-1 flex gap-1 overflow-x-auto px-1 pb-1 lg:grid lg:overflow-visible">
                {items.map((item) => (
                    <li key={item.id} className="shrink-0">
                        <a
                            href={`#${item.id}-block`}
                            className="block rounded-pill px-3 py-2 text-label text-ink-muted hover:bg-surface-muted hover:text-ink focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                        >
                            {item.label}
                        </a>
                    </li>
                ))}
            </ul>
        </nav>
    );
}

// ──────────────────────────────────────────────
// 3. FontStylesheets
// ──────────────────────────────────────────────
// One stylesheet per open font, so previews show the real typeface.
export function FontStylesheets({ fonts }: { fonts: GuideFont[] }) {
    const links = fonts
        .map((font) => fontStylesheet(font))
        .filter((href): href is string => href !== null);

    if (links.length === 0) {
        return null;
    }

    return (
        <Head>
            {links.map((href) => (
                <link key={href} rel="stylesheet" href={href} />
            ))}
        </Head>
    );
}

// ──────────────────────────────────────────────
// 4. FontList
// ──────────────────────────────────────────────
export function FontList({
    fonts,
    look,
}: {
    fonts: GuideFont[];
    look: SiteLook;
}) {
    if (fonts.length === 0) {
        return (
            <p className="text-body text-ink-muted">
                No fonts recorded yet. They appear after the next capture.
            </p>
        );
    }

    const ink = readableOn(look.surface, [look.text]);

    return (
        <ul className="grid gap-4 md:grid-cols-2">
            {fonts.map((font) => (
                <li
                    key={font.slug}
                    className="grid overflow-hidden rounded-lg border border-line bg-surface"
                >
                    <div
                        className="flex min-h-32 items-end justify-between gap-4 p-6"
                        style={{ backgroundColor: look.surface, color: ink }}
                    >
                        <span
                            aria-hidden="true"
                            className="text-[80px] leading-[0.9] font-medium"
                            style={{ fontFamily: fontStack(font.name) }}
                        >
                            Aa
                        </span>
                        <span
                            aria-hidden="true"
                            className="max-w-48 text-right text-small opacity-80"
                            style={{ fontFamily: fontStack(font.name) }}
                        >
                            ABCDEFGHIJKLM abcdefghijklm 0123456789
                        </span>
                    </div>
                    <div className="grid gap-2 p-6 pt-5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            {/* System fonts have no page: they say nothing
                                about a design. */}
                            {font.source === 'system' ? (
                                <p className="text-h3">
                                    {font.label ?? font.name}
                                </p>
                            ) : (
                                <Link
                                    href={`/fonts/${font.slug}`}
                                    className="w-fit rounded-pill text-h3 underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                                >
                                    {font.label ?? font.name}
                                </Link>
                            )}
                            <span className="rounded-pill bg-surface-muted px-3 py-1 text-caption text-ink-muted">
                                {SOURCE_LABELS[font.source] ?? font.source}
                            </span>
                        </div>
                        {font.roles.length > 0 ? (
                            <p className="text-small text-ink-muted">
                                {font.roles.map(roleLabel).join(', ')}
                            </p>
                        ) : null}
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            {font.weights.length > 0 ? (
                                <ul
                                    className="flex flex-wrap gap-1.5"
                                    aria-label="Weights"
                                >
                                    {font.weights.map((weight) => (
                                        <li
                                            key={weight}
                                            className="rounded-pill border border-line px-2.5 py-0.5 text-caption text-ink tabular-nums"
                                        >
                                            {weight}
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <span />
                            )}
                            {font.source_url ? (
                                <a
                                    href={font.source_url}
                                    rel="nofollow noopener"
                                    target="_blank"
                                    className="inline-flex w-fit items-center gap-1 rounded-pill text-label text-ink underline-offset-4 hover:underline"
                                >
                                    Get the font
                                    <ExternalLink
                                        aria-hidden="true"
                                        className="size-3.5"
                                    />
                                    <span className="sr-only">
                                        (opens in a new tab)
                                    </span>
                                </a>
                            ) : null}
                        </div>
                    </div>
                </li>
            ))}
        </ul>
    );
}

// ──────────────────────────────────────────────
// 5. TypeScaleList
// ──────────────────────────────────────────────
// Live text in the site's font replaces the old image crops, which
// came out empty or cut when a heading sat on a busy background.
// Sizes shrink on narrow screens so a 72px display line still fits,
// but never below 16px (or the style's own size when smaller).
export function TypeScaleList({
    roles,
    fonts,
    look,
}: {
    roles: TypeRole[];
    fonts: GuideFont[];
    look: SiteLook;
}) {
    return (
        <div className="overflow-hidden rounded-lg border border-line bg-surface">
            <div
                aria-hidden="true"
                className="hidden grid-cols-[9rem_minmax(0,1fr)_16rem] gap-6 bg-surface-muted px-6 py-3 text-caption text-ink-muted lg:grid"
            >
                <span>Style</span>
                <span>Preview</span>
                <span>Values</span>
            </div>
            <ul>
                {roles.map((role) => (
                    <TypeRow
                        key={role.role}
                        role={role}
                        font={fonts.find((font) => font.name === role.font)}
                        look={look}
                    />
                ))}
            </ul>
        </div>
    );
}

function TypeRow({
    role,
    font,
    look,
}: {
    role: TypeRole;
    font: GuideFont | undefined;
    look: SiteLook;
}) {
    const color = readableOn(look.surface, [role.color, look.text]);
    const style: CSSProperties = {
        fontFamily: fontStack(role.font),
        fontSize: `min(${role.size}px, max(${Math.min(role.size, 16)}px, ${(role.size * 0.155).toFixed(2)}vw))`,
        fontWeight: role.weight,
        lineHeight: role.line_height ?? 'normal',
        letterSpacing: `${role.letter_spacing}em`,
        textTransform: role.case ?? undefined,
        color,
    };

    return (
        <li className="grid gap-4 border-t border-line p-6 first:border-t-0 lg:grid-cols-[9rem_minmax(0,1fr)_16rem] lg:items-center lg:gap-6 lg:first:border-t">
            <div className="grid gap-0.5">
                <p className="text-label text-ink">
                    {role.label ?? roleLabel(role.role)}
                </p>
                <p className="text-caption text-ink-subtle">
                    {role.font}
                    {isFallbackFont(font) ? ' (fallback)' : ''}
                </p>
            </div>
            <div
                className="min-w-0 rounded-md px-5 py-4"
                style={{ backgroundColor: look.surface }}
            >
                <p className="break-words" style={style}>
                    {role.sample}
                </p>
            </div>
            <dl className="grid grid-cols-2 gap-2">
                <Value label="Size" value={`${role.size}px`} />
                <Value label="Weight" value={String(role.weight)} />
                <Value
                    label="Line height"
                    value={
                        role.line_height === null
                            ? 'normal'
                            : String(role.line_height)
                    }
                />
                <Value
                    label="Tracking"
                    value={`${role.letter_spacing === 0 ? '0' : `${role.letter_spacing}em`}${role.case ? ', caps' : ''}`}
                />
            </dl>
        </li>
    );
}

function Value({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-sm bg-surface-muted px-3 py-2">
            <dt className="text-caption text-ink-subtle">{label}</dt>
            <dd className="text-label text-ink tabular-nums">{value}</dd>
        </div>
    );
}

// Shown beside the Type scale title when a font could not be loaded.
export function FallbackNote({ fonts }: { fonts: GuideFont[] }) {
    const missing = fonts.filter((font) => isFallbackFont(font));
    if (missing.length === 0) {
        return null;
    }
    const names = missing.map((font) => font.name).join(' and ');

    return (
        <p className="inline-flex items-center gap-2 rounded-pill bg-brand-soft px-4 py-2 text-small text-on-brand-soft">
            <Info aria-hidden="true" className="size-4 shrink-0" />
            {names} {missing.length === 1 ? 'is' : 'are'} the site's own{' '}
            {missing.length === 1 ? 'font' : 'fonts'}. Shown here in a close
            system font.
        </p>
    );
}

// ──────────────────────────────────────────────
// 6. ColorRoles
// ──────────────────────────────────────────────
const COLOR_ROLES: { key: ColorRole; label: string }[] = [
    { key: 'brand', label: 'Brand' },
    { key: 'text', label: 'Text' },
    { key: 'surface', label: 'Surface' },
    { key: 'border', label: 'Border' },
    { key: 'accent', label: 'Accent' },
];

export function ColorRoles({
    colors,
}: {
    colors: Record<ColorRole, GuideColor[]>;
}) {
    const roles = COLOR_ROLES.filter(
        (role) => (colors[role.key] ?? []).length > 0,
    );

    return (
        <div className="grid gap-6">
            {roles.map((role) => (
                <div key={role.key} className="grid gap-2">
                    <h3 className="text-label text-ink-muted">{role.label}</h3>
                    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        {colors[role.key].map((color) => (
                            <li key={color.hex}>
                                <Link
                                    href={color.href}
                                    className="grid overflow-hidden rounded-lg border border-line bg-surface hover:shadow-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                                    aria-label={`${color.label ? `${color.label}, ` : ''}${color.hex}, see sites using ${color.bucket}`}
                                >
                                    <span
                                        aria-hidden="true"
                                        className="h-20 border-b border-line"
                                        style={{ backgroundColor: color.hex }}
                                    />
                                    <span className="flex items-center justify-between gap-2 px-4 py-3">
                                        <span className="grid min-w-0">
                                            {color.label ? (
                                                <span className="truncate text-label text-ink">
                                                    {color.label}
                                                </span>
                                            ) : null}
                                            <span
                                                className={
                                                    color.label
                                                        ? 'font-mono text-caption text-ink-muted'
                                                        : 'font-mono text-small text-ink'
                                                }
                                            >
                                                {color.hex}
                                            </span>
                                        </span>
                                        {color.share !== null ? (
                                            <span className="text-caption text-ink-subtle tabular-nums">
                                                {Math.round(color.share * 100)}%
                                            </span>
                                        ) : null}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                </div>
            ))}
        </div>
    );
}

// ──────────────────────────────────────────────
// 7. SpacingPanel
// ──────────────────────────────────────────────
const PANEL =
    'grid content-start gap-4 rounded-lg border border-line bg-surface p-6';

export function SpacingPanel({
    spacing,
    radius,
    shadows,
}: {
    spacing: { base: number; steps: number[] } | null;
    radius: GuideRadius[];
    shadows: GuideShadow[];
}) {
    return (
        <div className="grid gap-4 md:grid-cols-3">
            <div className={PANEL}>
                <h3 className="text-h3">Spacing</h3>
                {spacing ? (
                    <>
                        <p className="text-small text-ink-muted">
                            Base unit {spacing.base}px
                        </p>
                        <ul className="grid gap-2.5">
                            {spacing.steps.map((step) => (
                                <li
                                    key={step}
                                    className="flex items-center gap-3"
                                >
                                    <span className="w-12 font-mono text-caption text-ink-muted tabular-nums">
                                        {step}px
                                    </span>
                                    <span
                                        aria-hidden="true"
                                        className="h-3 rounded-pill bg-ink"
                                        style={{ width: Math.min(step, 160) }}
                                    />
                                </li>
                            ))}
                        </ul>
                    </>
                ) : (
                    <p className="text-small text-ink-muted">
                        Not enough data.
                    </p>
                )}
            </div>
            <div className={PANEL}>
                <h3 className="text-h3">Radius</h3>
                <ul className="grid grid-cols-2 gap-4">
                    {radius.map((item) => (
                        <li key={item.value} className="grid gap-1.5">
                            <span
                                aria-hidden="true"
                                className="h-12 w-16 border-2 border-ink bg-surface-muted"
                                style={{
                                    borderRadius:
                                        item.label === 'pill'
                                            ? 9999
                                            : item.value,
                                }}
                            />
                            <span className="text-label text-ink tabular-nums">
                                {item.label === 'pill'
                                    ? 'Pill'
                                    : `${item.value}px`}
                            </span>
                        </li>
                    ))}
                </ul>
            </div>
            <div className={PANEL}>
                <h3 className="text-h3">Shadows</h3>
                {shadows.length > 0 ? (
                    <ul className="grid gap-4">
                        {shadows.map((shadow) => (
                            <li key={shadow.value} className="grid gap-2">
                                <span
                                    aria-hidden="true"
                                    className="h-12 rounded-sm bg-surface"
                                    style={{ boxShadow: shadow.value }}
                                />
                                <code className="font-mono text-caption break-all text-ink-muted">
                                    {shadow.value}
                                </code>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-small text-ink-muted">
                        No shadows used.
                    </p>
                )}
            </div>
        </div>
    );
}

// ──────────────────────────────────────────────
// 8. ButtonList
// ──────────────────────────────────────────────
export function ButtonList({
    buttons,
    look,
}: {
    buttons: GuideButton[];
    look: SiteLook;
}) {
    if (buttons.length === 0) {
        return <p className="text-body text-ink-muted">No buttons found.</p>;
    }

    return (
        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {buttons.map((button, index) => (
                <li
                    key={index}
                    className="grid overflow-hidden rounded-lg border border-line bg-surface"
                >
                    <div
                        className="flex h-28 items-center justify-center p-4"
                        style={{ backgroundColor: look.surface }}
                    >
                        <span
                            aria-hidden="true"
                            style={{
                                fontFamily: fontStack(button.font),
                                backgroundColor:
                                    button.background ?? 'transparent',
                                color: button.color ?? undefined,
                                border: button.border
                                    ? button.border.replace(
                                          /^(\S+) /,
                                          '$1 solid ',
                                      )
                                    : undefined,
                                borderRadius:
                                    button.radius >= 999 ? 9999 : button.radius,
                                padding: button.padding
                                    ? `${button.padding[0]}px ${button.padding[1]}px`
                                    : '8px 16px',
                                fontSize: button.font_size,
                                fontWeight: button.font_weight,
                            }}
                        >
                            {button.label || 'Button'}
                        </span>
                    </div>
                    <div className="grid gap-0.5 px-5 py-4">
                        <p className="text-label text-ink">
                            {button.variant === 'filled' ? 'Filled' : 'Outline'}
                        </p>
                        <p className="text-small text-ink-muted">
                            {[
                                button.radius >= 999
                                    ? 'Pill'
                                    : `${button.radius}px radius`,
                                button.padding
                                    ? `${button.padding[0]}/${button.padding[1]}px`
                                    : null,
                                `${button.font_size}px ${button.font_weight}`,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                    </div>
                </li>
            ))}
        </ul>
    );
}

// ──────────────────────────────────────────────
// 9. DownloadPanel
// ──────────────────────────────────────────────
// DESIGN.md is what most people take to their AI agent, so it is the
// one filled button. The other formats sit below it as quiet pills.
// Locked (not Pro): the same buttons with a lock, each opening the
// paywall popover instead of downloading (spec 009, FR-011).
const DOWNLOAD_LABELS: Record<GuideDownload['format'], string> = {
    'design-md': 'DESIGN.md',
    tailwind: 'Tailwind CSS',
    css: 'CSS variables',
    json: 'tokens.json',
};

const LOCKED_FORMATS: GuideDownload['format'][] = [
    'design-md',
    'tailwind',
    'css',
    'json',
];

export function DownloadPanel({
    downloads,
    locked = false,
    className,
}: {
    downloads: GuideDownload[];
    locked?: boolean;
    className?: string;
}) {
    if (locked) {
        return <LockedDownloadPanel className={className} />;
    }

    const primary = downloads.find((item) => item.format === 'design-md');
    const others = downloads.filter((item) => item !== primary);

    return (
        <div
            className={cn(
                'grid content-start gap-3 rounded-lg bg-surface-muted p-6',
                className,
            )}
        >
            <p className="text-label text-ink">Use it in your project</p>
            <ul className="grid gap-2" aria-label="Downloads">
                {primary ? (
                    <li>
                        <a
                            href={primary.href}
                            download
                            className="flex h-12 items-center justify-center gap-2 rounded-pill bg-brand px-5 text-label text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.97]"
                        >
                            <Download aria-hidden="true" className="size-4" />
                            Download {DOWNLOAD_LABELS[primary.format]}
                        </a>
                    </li>
                ) : null}
                <li>
                    <ul className="flex flex-wrap gap-2">
                        {others.map((download) => (
                            <li key={download.format}>
                                <a
                                    href={download.href}
                                    download
                                    className="inline-flex h-9 items-center rounded-pill border border-line-strong bg-surface px-3.5 text-label text-ink hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                                >
                                    {DOWNLOAD_LABELS[download.format]}
                                </a>
                            </li>
                        ))}
                    </ul>
                </li>
            </ul>
        </div>
    );
}

function LockedDownloadPanel({ className }: { className?: string }) {
    const title = 'Downloads are a Pro feature';
    const description =
        "Pro gives you this site's DESIGN.md, Tailwind theme, CSS variables and tokens.json, ready for your agent or project.";

    return (
        <div
            className={cn(
                'grid content-start gap-3 rounded-lg bg-surface-muted p-6',
                className,
            )}
        >
            <p className="text-label text-ink">Use it in your project</p>
            <ul className="grid gap-2" aria-label="Downloads (Pro)">
                <li>
                    <PaywallPopover
                        title={title}
                        description={description}
                        triggerClassName="h-12 w-full justify-center rounded-pill bg-brand px-5 text-label text-on-brand hover:bg-brand-hover"
                    >
                        Download DESIGN.md
                    </PaywallPopover>
                </li>
                <li>
                    <ul className="flex flex-wrap gap-2">
                        {LOCKED_FORMATS.filter(
                            (format) => format !== 'design-md',
                        ).map((format) => (
                            <li key={format}>
                                <PaywallPopover
                                    title={title}
                                    description={description}
                                    triggerClassName="h-9 rounded-pill border border-line-strong bg-surface px-3.5 text-label text-ink hover:bg-surface-sunken"
                                >
                                    {DOWNLOAD_LABELS[format]}
                                </PaywallPopover>
                            </li>
                        ))}
                    </ul>
                </li>
            </ul>
        </div>
    );
}

// ──────────────────────────────────────────────
// 10. Helpers
// ──────────────────────────────────────────────
const SOURCE_LABELS: Record<string, string> = {
    google: 'Google Fonts',
    adobe: 'Adobe Fonts',
    fontshare: 'Fontshare',
    bunny: 'Bunny Fonts',
    self_hosted: 'Self-hosted',
    system: 'System font',
    unknown: 'Source unknown',
};

const ROLE_LABELS: Record<string, string> = {
    display: 'Display',
    h1: 'Heading 1',
    h2: 'Heading 2',
    h3: 'Heading 3',
    eyebrow: 'Eyebrow',
    body: 'Body',
    small: 'Small',
    button: 'Button',
    heading: 'Headings',
    code: 'Code',
    other: 'Other',
};

export function roleLabel(role: string): string {
    return ROLE_LABELS[role] ?? role;
}
