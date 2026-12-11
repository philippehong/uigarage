/**
 * feature-flags
 *
 * Release flags on the React side. The server decides (routes answer 404
 * when a flag is off); React only reads `active_flags` to hide links.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. FLAG_NAMES - mirrors App\Support\ReleaseFlags::FLAGS
 * 2. isFlagOn() - pure check, for tests and helpers
 * 3. useFlag()  - the hook pages use
 * 4. useIsPro() - the Pro check (auth.is_pro)
 * ---------------------------------------------------------
 *
 * @see .ai/rules/feature-flags.md
 */

import { usePage } from '@inertiajs/react';

// ──────────────────────────────────────────────
// 1. FLAG_NAMES
// ──────────────────────────────────────────────
export const FLAG_NAMES = [
    'style-guides',
    'pro-billing',
    'saves',
    'mcp',
] as const;

export type FlagName = (typeof FLAG_NAMES)[number];

// ──────────────────────────────────────────────
// 2. isFlagOn()
// ──────────────────────────────────────────────
// A missing prop reads as "all off", so a page rendered without the
// shared props never shows an unreleased link.
export function isFlagOn(
    activeFlags: readonly string[] | undefined,
    name: FlagName,
): boolean {
    return (activeFlags ?? []).includes(name);
}

// ──────────────────────────────────────────────
// 3. useFlag()
// ──────────────────────────────────────────────
export function useFlag(name: FlagName): boolean {
    const { props } = usePage();

    return isFlagOn(props.active_flags, name);
}

// ──────────────────────────────────────────────
// 4. useIsPro()
// ──────────────────────────────────────────────
export function useIsPro(): boolean {
    const { props } = usePage();

    return Boolean(props.auth?.is_pro);
}
