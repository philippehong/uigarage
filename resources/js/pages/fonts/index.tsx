/**
 * FontIndex
 *
 * Browse fonts by category (spec 012, US3). /fonts shows every category
 * with its fonts; /fonts/category/{category} shows one, grouped by
 * subcategory (Geometric, Didone...). A row of category pills switches
 * between them. Each font is a pill linking to its own page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types         - props, one group
 * 2. FontIndex     - title, category pills, groups or empty state
 * 3. CategoryPills - All + one pill per category with its count
 * ---------------------------------------------------------
 *
 * Dependencies: FontChip, Crumbs, Seo
 * Data source: App\Http\Controllers\PublicSite\FontIndexController
 */

import { Link } from '@inertiajs/react';
import Crumbs from '@/components/public/crumbs';
import FontChip from '@/components/public/font-chip';
import type { FontChipData } from '@/components/public/font-chip';
import Seo from '@/components/public/seo';
import { cn } from '@/lib/utils';
import type { Seo as SeoData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
export type FontCategoryLink = {
    slug: string;
    label: string;
    count: number;
    href: string;
};

export type FontGroup = {
    slug: string;
    label: string;
    // Category headings link to their own page on /fonts.
    href: string | null;
    fonts: FontChipData[];
};

type Props = {
    categories: FontCategoryLink[];
    activeCategory: string | null;
    groups: FontGroup[];
    total: number;
    seo: SeoData;
};

// ──────────────────────────────────────────────
// 2. FontIndex
// ──────────────────────────────────────────────
export default function FontIndex({
    categories,
    activeCategory,
    groups,
    total,
    seo,
}: Props) {
    const active = categories.find((item) => item.slug === activeCategory);

    return (
        <>
            <Seo seo={seo} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-8">
                <div className="grid gap-3">
                    <Crumbs items={seo.breadcrumbs} />
                    <h1 className="text-h1">
                        {active ? `${active.label} fonts` : 'Fonts'}
                    </h1>
                    <p className="max-w-prose text-body-l text-ink-muted">
                        {total === 1 ? '1 font' : `${total} fonts`} used on real
                        websites in the library. Open one to see every site that
                        uses it.
                    </p>
                </div>
                <CategoryPills
                    categories={categories}
                    activeCategory={activeCategory}
                />
                {groups.length === 0 ? (
                    <p className="rounded-lg border border-line bg-surface p-6 text-body text-ink-muted">
                        No fonts yet. They appear here once websites using them
                        are published.
                    </p>
                ) : (
                    groups.map((group) => (
                        <section
                            key={group.slug || 'none'}
                            className="grid gap-4"
                            aria-labelledby={`fonts-${group.slug || 'none'}`}
                        >
                            <h2
                                id={`fonts-${group.slug || 'none'}`}
                                className="text-h3"
                            >
                                {group.href ? (
                                    <Link
                                        href={group.href}
                                        className="rounded-pill underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                                    >
                                        {group.label}
                                    </Link>
                                ) : (
                                    group.label
                                )}
                            </h2>
                            <ul className="flex flex-wrap gap-2">
                                {group.fonts.map((font) => (
                                    <li key={font.slug}>
                                        <FontChip font={font} />
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))
                )}
            </div>
        </>
    );
}

// ──────────────────────────────────────────────
// 3. CategoryPills
// ──────────────────────────────────────────────
// Scrolls sideways on phones instead of wrapping into many rows.
function CategoryPills({
    categories,
    activeCategory,
}: {
    categories: FontCategoryLink[];
    activeCategory: string | null;
}) {
    const pill = (picked: boolean) =>
        cn(
            'inline-flex h-10 shrink-0 items-center gap-2 rounded-pill border px-4 text-label transition-transform duration-150 focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.97]',
            picked
                ? 'border-transparent bg-brand-soft text-on-brand-soft'
                : 'border-line bg-surface text-ink hover:bg-surface-muted',
        );

    return (
        <nav aria-label="Font categories">
            <ul className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
                <li>
                    <Link
                        href="/fonts"
                        className={pill(activeCategory === null)}
                        aria-current={
                            activeCategory === null ? 'page' : undefined
                        }
                    >
                        All
                    </Link>
                </li>
                {categories.map((category) => (
                    <li key={category.slug}>
                        <Link
                            href={category.href}
                            className={pill(category.slug === activeCategory)}
                            aria-current={
                                category.slug === activeCategory
                                    ? 'page'
                                    : undefined
                            }
                        >
                            {category.label}
                            <span className="text-caption opacity-70">
                                {category.count}
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </nav>
    );
}
