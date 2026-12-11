/**
 * utils
 *
 * Small shared helpers for class names and Inertia links.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. twMerge setup - teach it our type scale (text-label, text-h1...)
 * 2. cn()          - join and de-duplicate Tailwind classes
 * 3. toUrl()       - Inertia href to a plain string
 * ---------------------------------------------------------
 */

import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

// ──────────────────────────────────────────────
// 1. twMerge setup
// ──────────────────────────────────────────────
// Our type scale utilities (resources/css/app.css) are named text-*, like
// colours. Plain twMerge guessed they were colours, so "text-label
// text-ink" kept only text-ink and the size and weight silently vanished.
// Registering them as font sizes keeps both.
export const TYPE_SCALE = [
    'display-xl',
    'display-l',
    'h1',
    'h2',
    'h3',
    'body-l',
    'body',
    'small',
    'label',
    'caption',
];

const twMerge = extendTailwindMerge({
    extend: {
        classGroups: {
            'font-size': [{ text: TYPE_SCALE }],
        },
    },
});

// ──────────────────────────────────────────────
// 2. cn()
// ──────────────────────────────────────────────
export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

// ──────────────────────────────────────────────
// 3. toUrl()
// ──────────────────────────────────────────────
export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}
