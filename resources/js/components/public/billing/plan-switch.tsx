/**
 * PlanSwitch
 *
 * The Monthly / Yearly segmented control on the pricing page. A radio
 * group, so arrow keys move between the two options.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types      - interval and props
 * 2. PlanSwitch - two pill options, the yearly saving as a small badge
 * ---------------------------------------------------------
 *
 * Used by: resources/js/pages/pricing.tsx
 */

import { cn } from '@/lib/utils';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
export type Interval = 'monthly' | 'yearly';

type Props = {
    value: Interval;
    onChange: (value: Interval) => void;
    savingPercent: number;
};

// ──────────────────────────────────────────────
// 2. PlanSwitch
// ──────────────────────────────────────────────
export default function PlanSwitch({ value, onChange, savingPercent }: Props) {
    const options: { value: Interval; label: string }[] = [
        { value: 'monthly', label: 'Monthly' },
        { value: 'yearly', label: 'Yearly' },
    ];

    return (
        <div
            role="radiogroup"
            aria-label="Billing period"
            className="inline-flex rounded-pill border border-line bg-surface p-1"
        >
            {options.map((option) => {
                const selected = option.value === value;

                return (
                    <button
                        key={option.value}
                        type="button"
                        role="radio"
                        aria-checked={selected}
                        tabIndex={selected ? 0 : -1}
                        onClick={() => onChange(option.value)}
                        onKeyDown={(event) => {
                            // Arrow keys flip between the two options, as
                            // in any radio group.
                            if (
                                [
                                    'ArrowLeft',
                                    'ArrowRight',
                                    'ArrowUp',
                                    'ArrowDown',
                                ].includes(event.key)
                            ) {
                                event.preventDefault();
                                onChange(
                                    value === 'monthly' ? 'yearly' : 'monthly',
                                );
                            }
                        }}
                        className={cn(
                            'inline-flex h-10 items-center gap-2 rounded-pill px-4 text-label transition-colors duration-[120ms] focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none',
                            selected
                                ? 'bg-inverse text-on-inverse'
                                : 'text-ink-muted hover:text-ink',
                        )}
                    >
                        {option.label}
                        {option.value === 'yearly' && savingPercent > 0 ? (
                            <span
                                className={cn(
                                    'rounded-pill px-2 py-0.5 text-caption',
                                    selected
                                        ? 'bg-brand text-on-brand'
                                        : 'bg-brand-soft text-on-brand-soft',
                                )}
                            >
                                Save {savingPercent}%
                            </span>
                        ) : null}
                    </button>
                );
            })}
        </div>
    );
}
