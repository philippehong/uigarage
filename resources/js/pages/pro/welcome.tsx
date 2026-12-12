/**
 * Welcome to Pro
 *
 * /pro/welcome (spec 009, FR-007): where Stripe Checkout lands. Confirms
 * Pro and points to the three things it unlocks. If the payment is still
 * being confirmed, it says so and offers a refresh.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types & copy - props, next steps
 * 2. Welcome      - confirmation or "still confirming", then next steps
 * ---------------------------------------------------------
 *
 * Data source: App\Http\Controllers\Billing\WelcomeController
 */

import { Head, Link, router } from '@inertiajs/react';
import { BadgeCheck, Bookmark, Bot, FileCode2 } from 'lucide-react';

// ──────────────────────────────────────────────
// 1. Types & copy
// ──────────────────────────────────────────────
type Props = { is_pro: boolean };

const NEXT_STEPS = [
    {
        icon: Bot,
        title: 'Connect your agent',
        text: 'Add UI Garage to Claude, Claude Code or Cursor. Sign in once, no key to paste.',
        href: '/mcp-setup',
    },
    {
        icon: FileCode2,
        title: 'Install the agent skill',
        text: 'It tells your agent when to look up real examples on UI Garage.',
        href: '/mcp-setup#skill',
    },
    {
        icon: Bookmark,
        title: 'Try a first prompt',
        text: 'Ask your agent: "Find 3 SaaS pricing sections on UI Garage, then build mine."',
        href: '/pages',
    },
];

// ──────────────────────────────────────────────
// 2. Welcome
// ──────────────────────────────────────────────
export default function Welcome({ is_pro }: Props) {
    return (
        <>
            <Head
                title={is_pro ? 'Welcome to Pro' : 'Confirming your payment'}
            />
            <div className="mx-auto grid max-w-2xl gap-10 pt-8">
                <header className="grid justify-items-center gap-3 text-center">
                    <BadgeCheck
                        aria-hidden="true"
                        className="size-10 text-ink"
                    />
                    <h1 className="text-display-l text-balance text-ink">
                        {is_pro ? 'You have Pro' : 'Confirming your payment'}
                    </h1>
                    <p className="text-body-l text-balance text-ink-muted">
                        {is_pro
                            ? 'Thanks for supporting UI Garage. Everything below is open now.'
                            : 'Stripe is still confirming it. This takes a few seconds.'}
                    </p>
                    {is_pro ? null : (
                        <button
                            type="button"
                            onClick={() => router.reload()}
                            className="mt-2 inline-flex h-11 items-center rounded-pill bg-brand px-5 text-label text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                        >
                            Check again
                        </button>
                    )}
                </header>

                <ul className="grid gap-3">
                    {NEXT_STEPS.map((step) => {
                        const Icon = step.icon;
                        const body = (
                            <>
                                <Icon
                                    aria-hidden="true"
                                    className="mt-0.5 size-5 shrink-0 text-ink-muted"
                                />
                                <span className="grid gap-1">
                                    <span className="text-label text-ink">
                                        {step.title}
                                    </span>
                                    <span className="text-small text-ink-muted">
                                        {step.text}
                                    </span>
                                </span>
                            </>
                        );

                        return (
                            <li key={step.title}>
                                {step.href ? (
                                    <Link
                                        href={step.href}
                                        className="flex gap-4 rounded-lg border border-line bg-surface p-5 hover:border-line-strong focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                                    >
                                        {body}
                                    </Link>
                                ) : (
                                    <div className="flex gap-4 rounded-lg border border-line bg-surface p-5">
                                        {body}
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            </div>
        </>
    );
}
