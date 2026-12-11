/**
 * Billing settings
 *
 * Account > Billing (spec 009, FR-005). One card for the person's state:
 * staff, free, active, cancelling or payment failed. Every change opens
 * the Stripe Customer Portal; UI Garage keeps no card details.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types         - props
 * 2. Billing       - heading and the state card
 * 3. StateCard     - copy and actions per state
 * 4. PortalButton  - posts, the server redirects to Stripe
 * 5. Helpers       - plan label, date format
 * ---------------------------------------------------------
 *
 * Data source: App\Http\Controllers\Billing\BillingController
 */

import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import Heading from '@/components/heading';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
type BillingState = 'staff' | 'free' | 'active' | 'cancelling' | 'past_due';

type Props = {
    billing: {
        state: BillingState;
        interval: 'monthly' | 'yearly' | null;
        ends_at: string | null;
    };
    prices: { monthly: number; yearly: number };
};

// ──────────────────────────────────────────────
// 2. Billing
// ──────────────────────────────────────────────
export default function Billing({ billing, prices }: Props) {
    return (
        <>
            <Head title="Billing" />
            <h1 className="sr-only">Billing</h1>
            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Plan and billing"
                    description="Your plan, card and invoices"
                />
                <StateCard billing={billing} prices={prices} />
            </div>
        </>
    );
}

// ──────────────────────────────────────────────
// 3. StateCard
// ──────────────────────────────────────────────
function StateCard({ billing, prices }: Props) {
    const plan = planLabel(billing.interval, prices);

    switch (billing.state) {
        case 'staff':
            return (
                <Card title="Pro, as staff">
                    <p>
                        Admins and Editors always have Pro. There is nothing to
                        pay.
                    </p>
                </Card>
            );
        case 'free':
            return (
                <Card title="Free plan">
                    <p>
                        Pro adds MCP for your agent, style guide downloads,
                        saves and clean HD images. From ${prices.monthly} a
                        month or ${prices.yearly} a year.
                    </p>
                    <div>
                        <Link
                            href="/pricing"
                            className="inline-flex h-10 items-center rounded-pill bg-brand px-4 text-label text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                        >
                            See Pro
                        </Link>
                    </div>
                </Card>
            );
        case 'cancelling':
            return (
                <Card title={`Pro ends ${formatDate(billing.ends_at)}`}>
                    <p>
                        You cancelled {plan}. You keep everything until then.
                        Changed your mind? Renew it in billing.
                    </p>
                    <PortalButton label="Renew or manage billing" />
                </Card>
            );
        case 'past_due':
            return (
                <Card title="Your last payment failed" tone="danger">
                    <p>
                        Pro stays on while Stripe tries your card again. Update
                        your card to keep {plan}.
                    </p>
                    <PortalButton label="Update card" />
                </Card>
            );
        default:
            return (
                <Card title={`Pro, ${plan}`}>
                    <p>
                        Renewal dates, invoices, card changes and cancelling are
                        in billing, run by Stripe.
                    </p>
                    <PortalButton label="Manage billing" />
                </Card>
            );
    }
}

function Card({
    title,
    tone = 'default',
    children,
}: {
    title: string;
    tone?: 'default' | 'danger';
    children: React.ReactNode;
}) {
    return (
        <section
            className={
                tone === 'danger'
                    ? 'grid gap-3 rounded-lg border border-danger bg-danger-soft p-6 text-body text-ink'
                    : 'grid gap-3 rounded-lg border border-line bg-surface p-6 text-body text-ink-muted'
            }
        >
            <h2 className="flex items-center gap-2 text-h3 text-ink">
                {tone === 'danger' ? (
                    <AlertTriangle
                        aria-hidden="true"
                        className="size-5 text-danger"
                    />
                ) : null}
                {title}
            </h2>
            {children}
        </section>
    );
}

// ──────────────────────────────────────────────
// 4. PortalButton
// ──────────────────────────────────────────────
function PortalButton({ label }: { label: string }) {
    const [processing, setProcessing] = useState(false);

    return (
        <div>
            <button
                type="button"
                disabled={processing}
                onClick={() =>
                    router.post(
                        '/settings/billing/portal',
                        {},
                        {
                            onStart: () => setProcessing(true),
                            onFinish: () => setProcessing(false),
                            onError: () =>
                                toast.error(
                                    'Billing could not open. Please try again.',
                                ),
                        },
                    )
                }
                className="inline-flex h-10 items-center rounded-pill border border-line-strong bg-surface px-4 text-label text-ink hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none disabled:opacity-60"
            >
                {processing ? 'Opening billing…' : label}
            </button>
        </div>
    );
}

// ──────────────────────────────────────────────
// 5. Helpers
// ──────────────────────────────────────────────
function planLabel(
    interval: Props['billing']['interval'],
    prices: Props['prices'],
): string {
    if (interval === 'yearly') {
        return `yearly ($${prices.yearly} a year)`;
    }

    if (interval === 'monthly') {
        return `monthly ($${prices.monthly} a month)`;
    }

    return 'your plan';
}

export function formatDate(date: string | null): string {
    if (!date) {
        return 'at the end of the period';
    }

    // Dates arrive as YYYY-MM-DD; noon UTC keeps the day the same in
    // every time zone.
    return `on ${new Intl.DateTimeFormat('en', { month: 'long', day: 'numeric', year: 'numeric' }).format(new Date(`${date}T12:00:00Z`))}`;
}
