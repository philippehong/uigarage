/**
 * Popover
 *
 * Thin wrapper on Radix Popover with UI Garage tokens: surface card,
 * radius 16, soft shadow, short fade and scale from the trigger.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Popover, PopoverTrigger, PopoverClose - Radix parts as they are
 * 2. PopoverContent                        - the styled panel
 * ---------------------------------------------------------
 *
 * Used by: components/public/paywall-popover.tsx
 */

import * as PopoverPrimitive from '@radix-ui/react-popover';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

// ──────────────────────────────────────────────
// 1. Radix parts
// ──────────────────────────────────────────────
export const Popover = PopoverPrimitive.Root;
export const PopoverTrigger = PopoverPrimitive.Trigger;
export const PopoverClose = PopoverPrimitive.Close;

// ──────────────────────────────────────────────
// 2. PopoverContent
// ──────────────────────────────────────────────
// Motion follows DESIGN.md: 220 ms ease-out on open, from the side the
// trigger is on, and no motion when the person asked for less.
export function PopoverContent({
    className,
    align = 'start',
    sideOffset = 8,
    ...props
}: ComponentProps<typeof PopoverPrimitive.Content>) {
    return (
        <PopoverPrimitive.Portal>
            <PopoverPrimitive.Content
                align={align}
                sideOffset={sideOffset}
                className={cn(
                    'z-50 w-80 rounded-[16px] border border-line bg-surface p-5 text-ink shadow-lg outline-none',
                    'origin-[var(--radix-popover-content-transform-origin)] data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 motion-reduce:animate-none',
                    className,
                )}
                {...props}
            />
        </PopoverPrimitive.Portal>
    );
}
