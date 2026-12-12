/**
 * SectionsIndex
 *
 * /sections: every section type with public examples, grouped (spec 011,
 * US7). Each type shows a preview crop and how many examples it has, and
 * links to its own page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types         - props
 * 2. SectionsIndex - heading, one block per group
 * 3. TypeCard      - preview, name, count
 * ---------------------------------------------------------
 *
 * Dependencies: Seo, Crumbs, Inertia Link
 * Data source: App\Http\Controllers\PublicSite\SectionTypeController::index()
 */

import { Link } from '@inertiajs/react';
import Crumbs from '@/components/public/crumbs';
import Seo from '@/components/public/seo';
import type { PublicImage, Seo as SeoData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
export type SectionTypeSummary = {
    name: string;
    slug: string;
    href: string;
    count: number;
    image: PublicImage | null;
};

type Props = {
    groups: { name: string; types: SectionTypeSummary[] }[];
    seo: SeoData;
};

// ──────────────────────────────────────────────
// 2. SectionsIndex
// ──────────────────────────────────────────────
export default function SectionsIndex({ groups, seo }: Props) {
    return (
        <>
            <Seo seo={seo} />
            <div className="grid grid-cols-[minmax(0,1fr)] gap-10">
                <header className="grid gap-3">
                    <Crumbs items={seo.breadcrumbs} />
                    <h1 className="text-h1">Sections</h1>
                    <p className="max-w-prose text-body-l text-ink-muted">
                        Real website sections, sorted by type. Pick one to see
                        how top sites design it.
                    </p>
                </header>
                {groups.length === 0 ? (
                    <p className="text-body text-ink-muted">
                        No sections published yet.
                    </p>
                ) : (
                    groups.map((group) => (
                        <section
                            key={group.name}
                            className="grid gap-4"
                            aria-label={group.name}
                        >
                            <h2 className="text-h3">{group.name}</h2>
                            <ul className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                                {group.types.map((type) => (
                                    <li key={type.slug}>
                                        <TypeCard type={type} />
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
// 3. TypeCard
// ──────────────────────────────────────────────
function TypeCard({ type }: { type: SectionTypeSummary }) {
    return (
        <Link
            href={type.href}
            className="group block rounded-lg border border-line bg-surface p-2 shadow-rest transition-transform duration-150 ease-out hover:-translate-y-0.5 hover:shadow-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
        >
            <div className="aspect-[16/10] overflow-hidden rounded-md bg-surface-sunken">
                {type.image ? (
                    <img
                        src={type.image.src}
                        width={type.image.width}
                        height={type.image.height}
                        alt=""
                        loading="lazy"
                        decoding="async"
                        className="size-full object-cover object-top"
                    />
                ) : null}
            </div>
            <div className="grid gap-0.5 px-1 pt-2 pb-1">
                <span className="truncate text-label text-ink">
                    {type.name}
                </span>
                <span className="text-small text-ink-muted tabular-nums">
                    {type.count === 1 ? '1 example' : `${type.count} examples`}
                </span>
            </div>
        </Link>
    );
}
