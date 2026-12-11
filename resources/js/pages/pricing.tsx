/**
 * Pricing page
 *
 * /pricing (spec 009, US1): Free vs Pro, a Monthly / Yearly switch
 * (yearly first), what Pro unlocks, and a short FAQ. The Pro button
 * depends on the viewer: visitors sign up, free members go to Stripe
 * Checkout, Pro members and staff manage billing instead.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types & copy   - props, plan feature lists, FAQ
 * 2. Pricing        - header, switch, plan cards, features, FAQ
 * 3. ProAction      - the Pro card's button for each viewer
 * 4. FeatureList    - ticked or crossed list of plan features
 * ---------------------------------------------------------
 *
 * Dependencies: components/public/billing/plan-switch, components/public/seo
 * Data source: App\Http\Controllers\Billing\PricingController
 */

import { Link, router } from '@inertiajs/react';
import { Check, Minus } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import PlanSwitch from '@/components/public/billing/plan-switch';
import type { Interval } from '@/components/public/billing/plan-switch';
import Seo from '@/components/public/seo';
import type { Seo as SeoData } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types & copy
// ──────────────────────────────────────────────
export type Prices = {
    monthly: number;
    yearly: number;
    yearly_per_month: string;
    yearly_saving_percent: number;
};

type Viewer = 'guest' | 'free' | 'pro' | 'staff';

type Props = {
    prices: Prices;
    viewer: Viewer;
    seo: SeoData;
};

const FREE_FEATURES: { label: string; included: boolean }[] = [
    { label: 'Browse and search every site and page', included: true },
    { label: 'Style guides to read on the site', included: true },
    { label: 'Downloads with a UI Garage footer', included: true },
    { label: 'Saves and collections', included: false },
    { label: 'Style guide downloads', included: false },
    { label: 'MCP for Claude and other agents', included: false },
];

const PRO_FEATURES = [
    'MCP for Claude, Cursor and other agents',
    'DESIGN.md, Tailwind, CSS and tokens downloads',
    'Unlimited saves and collections',
    'Clean HD downloads, no footer',
];

const PERKS = [
    {
        title: 'Your agent gets the library',
        text: 'Connect once. Claude gets screenshots, section data and style guides when it builds UI.',
    },
    {
        title: 'Take the style with you',
        text: "Download a site's DESIGN.md, Tailwind theme, CSS or tokens, or copy one section's styles.",
    },
    {
        title: 'Save what you like',
        text: 'Keep pages and sections in collections for a project or a client.',
    },
];

const FAQ = [
    {
        question: 'Is there a free trial?',
        answer: 'No. Browsing, search and style guides on the site stay free, so you can see what you get before you pay.',
    },
    {
        question: 'Can I cancel any time?',
        answer: 'Yes. You keep Pro until the end of the period you paid for. Your collections stay, and come back if you start Pro again.',
    },
    {
        question: 'Which agents work with MCP?',
        answer: 'Any app that connects to a remote MCP server, such as Claude, Claude Code, Cursor and VS Code.',
    },
    {
        question: 'Do you have a team plan?',
        answer: 'Not yet. A plan with seats for agencies is on the list.',
    },
];

// ──────────────────────────────────────────────
// 2. Pricing
// ──────────────────────────────────────────────
export default function Pricing({ prices, viewer, seo }: Props) {
    const [interval, setInterval] = useState<Interval>('yearly');
    const isYearly = interval === 'yearly';

    return (
        <>
            <Seo seo={seo} />

            <header className="mx-auto grid max-w-2xl justify-items-center gap-4 pt-8 text-center">
                <h1 className="text-display-l text-balance text-ink">
                    Browse free. Build with Pro.
                </h1>
                <p className="text-body-l text-balance text-ink-muted">
                    Pro gives your agent UI Garage, and gives you style guides,
                    saves and clean HD images.
                </p>
                <div className="mt-2">
                    <PlanSwitch
                        value={interval}
                        onChange={setInterval}
                        savingPercent={prices.yearly_saving_percent}
                    />
                </div>
            </header>

            <div className="mx-auto mt-10 grid max-w-4xl gap-6 md:grid-cols-2">
                {/* Free plan */}
                <section
                    aria-labelledby="plan-free"
                    className="grid content-start gap-6 rounded-lg border border-line bg-surface p-6 sm:p-8"
                >
                    <div className="grid gap-1">
                        <div className="flex items-center justify-between gap-3">
                            <h2 id="plan-free" className="text-h2 text-ink">
                                Free
                            </h2>
                            {viewer === 'free' ? (
                                <span className="rounded-pill bg-surface-muted px-3 py-1 text-caption text-ink-muted">
                                    Your plan
                                </span>
                            ) : null}
                        </div>
                        <p className="text-body text-ink-muted">
                            For looking around.
                        </p>
                    </div>
                    <p className="text-display-l text-ink">$0</p>
                    {viewer === 'guest' ? (
                        <Link
                            href="/register"
                            className="inline-flex h-11 items-center justify-center rounded-pill border border-line-strong px-5 text-label text-ink hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                        >
                            Create a free account
                        </Link>
                    ) : null}
                    <FeatureList items={FREE_FEATURES} />
                </section>

                {/* Pro plan */}
                <section
                    aria-labelledby="plan-pro"
                    className="grid content-start gap-6 rounded-lg border-2 border-brand bg-surface p-6 sm:p-8"
                >
                    <div className="grid gap-1">
                        <div className="flex items-center justify-between gap-3">
                            <h2 id="plan-pro" className="text-h2 text-ink">
                                Pro
                            </h2>
                            {viewer === 'pro' ? (
                                <span className="rounded-pill bg-brand-soft px-3 py-1 text-caption text-on-brand-soft">
                                    Your plan
                                </span>
                            ) : null}
                        </div>
                        <p className="text-body text-ink-muted">
                            For designing and building with real UI.
                        </p>
                    </div>
                    <div className="grid gap-1">
                        <p className="text-ink">
                            <span className="text-display-l tabular-nums">
                                ${isYearly ? prices.yearly : prices.monthly}
                            </span>{' '}
                            <span className="text-body text-ink-muted">
                                {isYearly ? 'a year' : 'a month'}
                            </span>
                        </p>
                        <p className="text-small text-ink-muted">
                            {isYearly
                                ? `That is $${prices.yearly_per_month} a month, billed once a year.`
                                : 'Billed monthly. Cancel any time.'}
                        </p>
                    </div>
                    <ProAction viewer={viewer} interval={interval} />
                    <FeatureList
                        items={PRO_FEATURES.map((label) => ({
                            label,
                            included: true,
                        }))}
                    />
                </section>
            </div>

            <p className="mt-6 text-center text-small text-ink-subtle">
                Payments by Stripe. No free trial: the free plan is the trial.
            </p>

            <section
                aria-label="What Pro adds"
                className="mx-auto mt-16 grid max-w-4xl gap-6 md:grid-cols-3"
            >
                {PERKS.map((perk) => (
                    <div key={perk.title} className="grid content-start gap-2">
                        <h2 className="text-h3 text-ink">{perk.title}</h2>
                        <p className="text-body text-ink-muted">{perk.text}</p>
                    </div>
                ))}
            </section>

            <section
                aria-labelledby="faq"
                className="mx-auto mt-16 grid max-w-2xl gap-4"
            >
                <h2 id="faq" className="text-h2 text-ink">
                    Questions
                </h2>
                <div className="divide-y divide-line rounded-lg border border-line bg-surface">
                    {FAQ.map((item) => (
                        <details
                            key={item.question}
                            className="group px-6 py-4"
                        >
                            <summary className="cursor-pointer list-none rounded-pill text-label text-ink focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none">
                                {item.question}
                            </summary>
                            <p className="mt-2 text-body text-ink-muted">
                                {item.answer}
                            </p>
                        </details>
                    ))}
                </div>
            </section>
        </>
    );
}

// ──────────────────────────────────────────────
// 3. ProAction
// ──────────────────────────────────────────────
// Free members post the plan; the server answers with a full redirect to
// Stripe Checkout. The button stays disabled while that happens so a
// double click does not open two sessions.
function ProAction({
    viewer,
    interval,
}: {
    viewer: Viewer;
    interval: Interval;
}) {
    const [processing, setProcessing] = useState(false);
    const label =
        interval === 'yearly' ? 'Start Pro yearly' : 'Start Pro monthly';
    const primary =
        'inline-flex h-11 items-center justify-center rounded-pill bg-brand px-5 text-label text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none disabled:opacity-60';

    if (viewer === 'pro' || viewer === 'staff') {
        return (
            <Link
                href="/settings/billing"
                className="inline-flex h-11 items-center justify-center rounded-pill border border-line-strong px-5 text-label text-ink hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
            >
                Manage billing
            </Link>
        );
    }

    if (viewer === 'guest') {
        return (
            <Link href="/register" className={primary}>
                {label}
            </Link>
        );
    }

    return (
        <button
            type="button"
            disabled={processing}
            className={primary}
            onClick={() =>
                router.post(
                    '/pro/checkout',
                    { interval },
                    {
                        onStart: () => setProcessing(true),
                        onFinish: () => setProcessing(false),
                        onError: () =>
                            toast.error(
                                'Checkout could not start. Please try again.',
                            ),
                    },
                )
            }
        >
            {processing ? 'Opening checkout…' : label}
        </button>
    );
}

// ──────────────────────────────────────────────
// 4. FeatureList
// ──────────────────────────────────────────────
function FeatureList({
    items,
}: {
    items: { label: string; included: boolean }[];
}) {
    return (
        <ul className="grid gap-3">
            {items.map((item) => (
                <li
                    key={item.label}
                    className={
                        item.included
                            ? 'flex gap-3 text-body text-ink'
                            : 'flex gap-3 text-body text-ink-subtle'
                    }
                >
                    {item.included ? (
                        <Check
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0 text-success"
                        />
                    ) : (
                        <Minus
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0"
                        />
                    )}
                    <span>
                        {item.label}
                        {item.included ? null : (
                            <span className="sr-only"> (not included)</span>
                        )}
                    </span>
                </li>
            ))}
        </ul>
    );
}
