/**
 * SectionStyleCard
 *
 * The "Style" button of one section and the card it opens (spec 006,
 * US4): the section's fonts, sizes, weights, colours, gaps, radius and
 * shadows, as measured on the live site. Pro members copy them as CSS
 * variables or a Tailwind 4 theme; everyone else sees the values and
 * one "Get Pro" lock. The card slides in from the right on desktop and
 * up from the bottom on phones.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SectionStyleButton - the pill and the sheet around the card
 * 2. StyleCard          - the values, grouped
 * 3. CopyFormatButton   - one copy action with its toast
 * 4. Group, Chips       - small layout helpers
 * ---------------------------------------------------------
 *
 * Dependencies: components/ui/sheet, hooks/use-mobile, sonner, PaywallPopover
 * Data source: PageSection.style (App\Services\StyleGuides\SectionStyle)
 */

import { Check, Copy, Palette } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import PaywallPopover from '@/components/public/paywall-popover';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useIsMobile } from '@/hooks/use-mobile';
import { cn } from '@/lib/utils';
import type { SectionStyle } from '@/types/public';

// ──────────────────────────────────────────────
// 1. SectionStyleButton
// ──────────────────────────────────────────────
// Same size and look as the Copy to AI pill beside it. `compact` is the
// icon-only circle used in the section list.
export default function SectionStyleButton({
    style,
    label,
    compact = false,
    className,
}: {
    style: SectionStyle;
    label: string;
    compact?: boolean;
    className?: string;
}) {
    const isMobile = useIsMobile();

    return (
        <Sheet>
            <SheetTrigger
                aria-label={`Style of ${label}`}
                title={compact ? 'Style' : undefined}
                className={cn(
                    'inline-flex h-9 shrink-0 items-center justify-center gap-2 rounded-pill border border-line bg-surface text-label text-ink',
                    compact ? 'w-9' : 'px-3',
                    'transition-transform duration-150 hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.97]',
                    className,
                )}
            >
                <Palette aria-hidden="true" className="size-4" />
                {compact ? null : 'Style'}
            </SheetTrigger>
            <SheetContent
                side={isMobile ? 'bottom' : 'right'}
                className={cn(
                    'overflow-y-auto border-line bg-surface p-5 text-ink',
                    isMobile
                        ? 'max-h-[85vh] rounded-t-xl'
                        : 'w-full sm:max-w-md',
                )}
            >
                <SheetTitle className="text-h3">Style of {label}</SheetTitle>
                <SheetDescription className="text-small text-ink-muted">
                    Measured on the live site, most used first.
                </SheetDescription>
                <StyleCard style={style} />
            </SheetContent>
        </Sheet>
    );
}

// ──────────────────────────────────────────────
// 2. StyleCard
// ──────────────────────────────────────────────
// Empty groups are left out. Fonts render in their own family when the
// visitor has it installed, with the system font as fallback.
export function StyleCard({ style }: { style: SectionStyle }) {
    return (
        <div className="grid gap-5 pt-2">
            {style.fonts.length > 0 ? (
                <Group title="Fonts">
                    <ul className="grid gap-1">
                        {style.fonts.map((font) => (
                            <li
                                key={font}
                                className="truncate text-body text-ink"
                                style={{
                                    fontFamily: `"${font}", system-ui, sans-serif`,
                                }}
                            >
                                {font}
                            </li>
                        ))}
                    </ul>
                </Group>
            ) : null}
            {style.sizes.length > 0 || style.weights.length > 0 ? (
                <Group title="Sizes and weights">
                    <Chips values={style.sizes.map((size) => `${size}px`)} />
                    <Chips values={style.weights.map(String)} />
                </Group>
            ) : null}
            {style.colors.length > 0 || style.surfaces.length > 0 ? (
                <Group title="Colors">
                    <Swatches label="Text" colors={style.colors} />
                    <Swatches label="Backgrounds" colors={style.surfaces} />
                </Group>
            ) : null}
            {style.gaps.length > 0 || style.radii.length > 0 ? (
                <Group title="Spacing and radius">
                    <Chips values={style.gaps.map((gap) => `gap ${gap}px`)} />
                    <Chips
                        values={style.radii.map((radius) =>
                            radius >= 999
                                ? 'radius pill'
                                : `radius ${radius}px`,
                        )}
                    />
                </Group>
            ) : null}
            {style.shadows.length > 0 ? (
                <Group title="Shadows">
                    <ul className="grid gap-2">
                        {style.shadows.map((shadow) => (
                            <li
                                key={shadow}
                                className="flex items-center gap-3"
                            >
                                <span
                                    aria-hidden="true"
                                    className="size-8 shrink-0 rounded-md bg-surface"
                                    style={{ boxShadow: shadow }}
                                />
                                <code className="min-w-0 truncate text-small text-ink-muted">
                                    {shadow}
                                </code>
                            </li>
                        ))}
                    </ul>
                </Group>
            ) : null}
            {style.exports ? (
                <div className="flex flex-wrap gap-2">
                    <CopyFormatButton
                        text={style.exports.css}
                        label="Copy as CSS variables"
                        done="Copied CSS variables"
                    />
                    <CopyFormatButton
                        text={style.exports.tailwind}
                        label="Copy as Tailwind"
                        done="Copied Tailwind theme"
                    />
                </div>
            ) : (
                <div className="flex flex-wrap gap-2">
                    {['Copy as CSS variables', 'Copy as Tailwind'].map(
                        (label) => (
                            <PaywallPopover
                                key={label}
                                title="Copying styles is a Pro feature"
                                description="Pro members copy these values as CSS variables or a Tailwind theme in one click."
                                triggerClassName="h-9 rounded-pill border border-line-strong bg-surface px-3.5 text-label text-ink hover:bg-surface-sunken"
                            >
                                {label}
                            </PaywallPopover>
                        ),
                    )}
                </div>
            )}
        </div>
    );
}

// ──────────────────────────────────────────────
// 3. CopyFormatButton
// ──────────────────────────────────────────────
// A failed copy (blocked clipboard) says so instead of failing silently.
function CopyFormatButton({
    text,
    label,
    done,
}: {
    text: string;
    label: string;
    done: string;
}) {
    const [copied, setCopied] = useState(false);

    const handleClick = async () => {
        try {
            await navigator.clipboard.writeText(text);
            toast.success(done);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        } catch {
            toast.error('Your browser blocked the clipboard. Try again.');
        }
    };

    const Icon = copied ? Check : Copy;

    return (
        <button
            type="button"
            onClick={handleClick}
            className="inline-flex h-10 items-center gap-2 rounded-pill border border-line bg-surface px-4 text-label text-ink transition-transform duration-150 hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none active:scale-[0.97]"
        >
            <Icon aria-hidden="true" className="size-4" />
            {label}
        </button>
    );
}

// ──────────────────────────────────────────────
// 4. Group, Chips
// ──────────────────────────────────────────────
function Group({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="grid gap-2">
            <h3 className="text-caption text-ink-subtle">{title}</h3>
            {children}
        </section>
    );
}

function Chips({ values }: { values: string[] }) {
    if (values.length === 0) {
        return null;
    }

    return (
        <ul className="flex flex-wrap gap-1.5">
            {values.map((value) => (
                <li
                    key={value}
                    className="rounded-pill bg-surface-muted px-3 py-1 text-small text-ink tabular-nums"
                >
                    {value}
                </li>
            ))}
        </ul>
    );
}

// Each swatch carries its hex as text, so the colour is never the only
// way to read it.
function Swatches({ label, colors }: { label: string; colors: string[] }) {
    if (colors.length === 0) {
        return null;
    }

    return (
        <div className="grid gap-1.5">
            <span className="text-small text-ink-muted">{label}</span>
            <ul className="flex flex-wrap gap-2">
                {colors.map((hex) => (
                    <li key={hex} className="flex items-center gap-2">
                        <span
                            aria-hidden="true"
                            className="size-6 rounded-pill border border-line"
                            style={{ backgroundColor: hex }}
                        />
                        <code className="text-small text-ink">{hex}</code>
                    </li>
                ))}
            </ul>
        </div>
    );
}
