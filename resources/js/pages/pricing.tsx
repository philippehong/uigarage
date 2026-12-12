/**
 * Pricing page
 *
 * /pricing (spec 009, US1; spec 011): Free vs Pro, a Monthly / Yearly
 * switch (yearly first), the price comparison line, what Pro adds, and an
 * MCP FAQ. Everything on the site is free; Pro is MCP and the agent
 * skill only, and price is the selling point. The Pro button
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
    { label: 'Browse and search every site, page and section', included: true },
    { label: 'Copy prompt for Claude, ChatGPT, Cursor and v0', included: true },
    { label: 'Style guides with DESIGN.md, Tailwind and CSS', included: true },
    { label: 'HD downloads', included: true },
    { label: 'Saves and collections (free account)', included: true },
    { label: 'MCP for your AI agent', included: false },
];

const PRO_FEATURES = [
    'Everything in Free',
    'MCP for Claude, Claude Code, Cursor and Codex',
    'The UI Garage design research skill for agents',
    'Clean HD images and section data, straight to your agent',
];

// The price is the selling point (spec 011): say it plainly, no names.
export const COMPARISON =
    'Most design libraries charge $100+ a year for MCP. UI Garage Pro is $39.';

const PERKS = [
    {
        title: 'Your agent looks before it builds',
        text: 'Connect once. Your agent searches real pages and sections before it writes UI.',
    },
    {
        title: 'Real data, not guesses',
        text: 'Every section comes with its screenshot, words, layout, colours and fonts, measured on the live site.',
    },
    {
        title: 'One skill, any agent',
        text: 'The UI Garage skill tells Claude Code, Cursor or Codex when and how to look things up.',
    },
];

const FAQ = [
    {
        question: 'What is free?',
        answer: 'Everything on the site: browsing, Copy prompt, style guides and their downloads, HD downloads and saves. Pro is only for connecting your AI agent.',
    },
    {
        question: 'What is MCP?',
        answer: 'A standard way for AI apps to use outside tools. With it, your agent can search UI Garage and read pages, sections and style guides on its own.',
    },
    {
        question: 'Can I cancel any time?',
        answer: 'Yes. You keep Pro until the end of the period you paid for.',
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
                    Everything is free. Your agent is $39 a year.
                </h1>
                <p className="text-body-l text-balance text-ink-muted">
                    Browse, copy and download as much as you like. Pro plugs UI
                    Garage into Claude, Cursor or Codex over MCP.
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
                            For people. No card, no limits on browsing.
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
                            For your AI agent.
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

            <p className="mx-auto mt-6 max-w-xl text-center text-body text-ink">
                {COMPARISON}
            </p>
            <p className="mt-2 text-center text-small text-ink-subtle">
                Payments by Stripe. Cancel any time.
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
