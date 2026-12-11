/**
 * Style guide parts
 *
 * The blocks of a website's style guide page (spec 006, US1). Each block
 * shows one part of the guide; the page decides which ones are locked.
 * Swatches and button previews use the site's own values inline: they
 * are content, not our design tokens.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Block          - titled section wrapper
 * 2. FontList       - families, source, roles, weights
 * 3. ColorRoles     - swatches per role, each a link to sites using the hue
 * 4. TypeScaleList  - specimen image (or sample text) + values per role
 * 5. SpacingPanel   - base, steps, radius and shadows
 * 6. ButtonList     - filled and outline previews with their values
 * 7. DownloadLinks  - DESIGN.md, Tailwind, CSS, tokens.json
 * 8. Helpers        - labels and formatting
 * ---------------------------------------------------------
 *
 * Dependencies: lucide-react
 * Data source: App\Http\Controllers\PublicSite\StyleGuideController
 */

import { Link } from '@inertiajs/react';
import { Download, ExternalLink } from 'lucide-react';
import type { ReactNode } from 'react';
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

// ──────────────────────────────────────────────
// 1. Block
// ──────────────────────────────────────────────
export function Block({
    id,
    title,
    children,
}: {
    id: string;
    title: string;
    children: ReactNode;
}) {
    return (
        <section aria-labelledby={id} className="grid gap-4">
            <h2 id={id} className="text-h3">
                {title}
            </h2>
            {children}
        </section>
    );
}

// ──────────────────────────────────────────────
// 2. FontList
// ──────────────────────────────────────────────
export function FontList({ fonts }: { fonts: GuideFont[] }) {
    if (fonts.length === 0) {
        return (
            <p className="text-body text-ink-muted">
                No fonts recorded yet. They appear after the next capture.
            </p>
        );
    }

    return (
        <ul className="grid gap-3 sm:grid-cols-2">
            {fonts.map((font) => (
                <li
                    key={font.slug}
                    className="grid gap-1 rounded-lg border border-line bg-surface p-5"
                >
                    {/* System fonts have no page: they say nothing
                        about a design. */}
                    {font.source === 'system' ? (
                        <p className="text-h3">{font.name}</p>
                    ) : (
                        <Link
                            href={`/fonts/${font.slug}`}
                            className="w-fit rounded-pill text-h3 underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                        >
                            {font.name}
                        </Link>
                    )}
                    <p className="text-caption text-ink-muted">
                        {[
                            SOURCE_LABELS[font.source] ?? font.source,
                            font.roles.map(roleLabel).join(', '),
                            font.weights.length > 0
                                ? `Weights ${font.weights.join(', ')}`
                                : null,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                    {font.source_url ? (
                        <a
                            href={font.source_url}
                            rel="nofollow noopener"
                            target="_blank"
                            className="inline-flex w-fit items-center gap-1 rounded-pill text-caption text-ink underline-offset-4 hover:underline"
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
                </li>
            ))}
        </ul>
    );
}

// ──────────────────────────────────────────────
// 3. ColorRoles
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
        <div className="grid gap-5">
            {roles.map((role) => (
                <div key={role.key} className="grid gap-2">
                    <h3 className="text-label text-ink-muted">{role.label}</h3>
                    <ul className="flex flex-wrap gap-3">
                        {colors[role.key].map((color) => (
                            <li key={color.hex}>
                                <Link
                                    href={color.href}
                                    className="grid w-28 gap-2 rounded-lg border border-line bg-surface p-2 hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                                    aria-label={`${color.hex}, see sites using ${color.bucket}`}
                                >
                                    <span
                                        aria-hidden="true"
                                        className="h-14 rounded-md border border-line"
                                        style={{ backgroundColor: color.hex }}
                                    />
                                    <span className="px-1 text-caption text-ink tabular-nums">
                                        {color.hex}
                                    </span>
                                    {color.share !== null ? (
                                        <span className="px-1 text-caption text-ink-subtle tabular-nums">
                                            {Math.round(color.share * 100)}%
                                        </span>
                                    ) : null}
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
// 4. TypeScaleList
// ──────────────────────────────────────────────
// The specimen is a crop of the live page, so it shows the real font
// without us serving any font file. Without one, the sample text reads
// in our own font with the values beside it.
export function TypeScaleList({ roles }: { roles: TypeRole[] }) {
    return (
        <ul className="grid gap-3">
            {roles.map((role) => (
                <li
                    key={role.role}
                    className="grid gap-4 rounded-lg border border-line bg-surface p-5 md:grid-cols-[minmax(0,1fr)_14rem] md:items-center"
                >
                    <div className="min-w-0">
                        {role.specimen ? (
                            <img
                                src={role.specimen}
                                alt={`${roleLabel(role.role)} on the live site: ${role.sample}`}
                                loading="lazy"
                                className="max-h-40 max-w-full rounded-md object-contain object-left"
                            />
                        ) : (
                            <p className="truncate text-body-l text-ink">
                                {role.sample}
                            </p>
                        )}
                    </div>
                    <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-caption">
                        <dt className="text-ink-subtle">Role</dt>
                        <dd className="text-ink">{roleLabel(role.role)}</dd>
                        <dt className="text-ink-subtle">Font</dt>
                        <dd className="truncate text-ink">{role.font}</dd>
                        <dt className="text-ink-subtle">Size</dt>
                        <dd className="text-ink tabular-nums">
                            {role.size}px / {role.weight}
                        </dd>
                        <dt className="text-ink-subtle">Line height</dt>
                        <dd className="text-ink tabular-nums">
                            {role.line_height ?? 'normal'}
                        </dd>
                        <dt className="text-ink-subtle">Spacing</dt>
                        <dd className="text-ink tabular-nums">
                            {role.letter_spacing}em
                            {role.case ? ', uppercase' : ''}
                        </dd>
                    </dl>
                </li>
            ))}
        </ul>
    );
}

// ──────────────────────────────────────────────
// 5. SpacingPanel
// ──────────────────────────────────────────────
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
        <div className="grid gap-3 md:grid-cols-3">
            <div className="grid content-start gap-3 rounded-lg border border-line bg-surface p-5">
                <h3 className="text-label">Spacing</h3>
                {spacing ? (
                    <>
                        <p className="text-caption text-ink-muted">
                            Base unit {spacing.base}px
                        </p>
                        <ul className="grid gap-2">
                            {spacing.steps.map((step) => (
                                <li
                                    key={step}
                                    className="flex items-center gap-3"
                                >
                                    <span
                                        aria-hidden="true"
                                        className="h-3 rounded-pill bg-brand"
                                        style={{ width: Math.min(step, 160) }}
                                    />
                                    <span className="text-caption text-ink tabular-nums">
                                        {step}px
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </>
                ) : (
                    <p className="text-caption text-ink-muted">
                        Not enough data.
                    </p>
                )}
            </div>
            <div className="grid content-start gap-3 rounded-lg border border-line bg-surface p-5">
                <h3 className="text-label">Radius</h3>
                <ul className="flex flex-wrap gap-3">
                    {radius.map((item) => (
                        <li
                            key={item.value}
                            className="grid justify-items-center gap-1"
                        >
                            <span
                                aria-hidden="true"
                                className="size-12 border-2 border-line-strong bg-surface-muted"
                                style={{
                                    borderRadius:
                                        item.label === 'pill'
                                            ? 9999
                                            : item.value,
                                }}
                            />
                            <span className="text-caption text-ink tabular-nums">
                                {item.label === 'pill'
                                    ? 'pill'
                                    : `${item.value}px`}
                            </span>
                        </li>
                    ))}
                </ul>
            </div>
            <div className="grid content-start gap-3 rounded-lg border border-line bg-surface p-5">
                <h3 className="text-label">Shadows</h3>
                {shadows.length > 0 ? (
                    <ul className="grid gap-3">
                        {shadows.map((shadow) => (
                            <li key={shadow.value} className="grid gap-2">
                                <span
                                    aria-hidden="true"
                                    className="h-10 rounded-md bg-surface"
                                    style={{ boxShadow: shadow.value }}
                                />
                                <code className="text-caption break-all text-ink-muted">
                                    {shadow.value}
                                </code>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-caption text-ink-muted">
                        No shadows used.
                    </p>
                )}
            </div>
        </div>
    );
}

// ──────────────────────────────────────────────
// 6. ButtonList
// ──────────────────────────────────────────────
export function ButtonList({ buttons }: { buttons: GuideButton[] }) {
    if (buttons.length === 0) {
        return <p className="text-body text-ink-muted">No buttons found.</p>;
    }

    return (
        <ul className="grid gap-3 sm:grid-cols-3">
            {buttons.map((button, index) => (
                <li
                    key={index}
                    className="grid gap-4 rounded-lg border border-line bg-surface p-5"
                >
                    <span
                        aria-hidden="true"
                        className="w-fit"
                        style={{
                            backgroundColor: button.background ?? 'transparent',
                            color: button.color ?? undefined,
                            border: button.border
                                ? button.border.replace(/^(\S+) /, '$1 solid ')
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
                    <p className="text-caption text-ink-muted">
                        {button.variant === 'filled' ? 'Filled' : 'Outline'}
                        {' · '}
                        {button.radius >= 999
                            ? 'pill'
                            : `${button.radius}px radius`}
                        {button.padding
                            ? ` · ${button.padding[0]}/${button.padding[1]}px`
                            : ''}
                        {` · ${button.font_size}px ${button.font_weight}`}
                    </p>
                </li>
            ))}
        </ul>
    );
}

// ──────────────────────────────────────────────
// 7. DownloadLinks
// ──────────────────────────────────────────────
const DOWNLOAD_LABELS: Record<GuideDownload['format'], string> = {
    'design-md': 'DESIGN.md',
    tailwind: 'Tailwind CSS',
    css: 'CSS variables',
    json: 'tokens.json',
};

export function DownloadLinks({ downloads }: { downloads: GuideDownload[] }) {
    return (
        <ul className="flex flex-wrap gap-2" aria-label="Downloads">
            {downloads.map((download) => (
                <li key={download.format}>
                    <a
                        href={download.href}
                        download
                        className="inline-flex h-10 items-center gap-2 rounded-pill border border-line bg-surface px-4 text-label text-ink hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                    >
                        <Download aria-hidden="true" className="size-4" />
                        {DOWNLOAD_LABELS[download.format]}
                    </a>
                </li>
            ))}
        </ul>
    );
}

// ──────────────────────────────────────────────
// 8. Helpers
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
