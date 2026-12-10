/**
 * useNavigating
 *
 * True while an Inertia visit is loading, so a page can swap its results
 * for skeletons instead of showing stale cards.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. useNavigating - start/finish listeners
 * ---------------------------------------------------------
 *
 * Used by: pages/sections/index.tsx
 */

import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

// ──────────────────────────────────────────────
// 1. useNavigating
// ──────────────────────────────────────────────
export function useNavigating(): boolean {
    const [navigating, setNavigating] = useState(false);

    useEffect(() => {
        const stopStart = router.on('start', () => setNavigating(true));
        const stopFinish = router.on('finish', () => setNavigating(false));

        return () => {
            stopStart();
            stopFinish();
        };
    }, []);

    return navigating;
}
