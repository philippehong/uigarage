/**
 * AppLogoIcon
 *
 * The UI Garage logo mark: three rounded bars that grow from left to
 * right, the last one shaped like an arrow.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. AppLogoIcon - inline SVG of the logo mark
 * ---------------------------------------------------------
 *
 * Used by: public-layout.tsx (top bar), app-logo.tsx, app-header.tsx
 * and the auth layouts.
 */

import type { SVGAttributes } from 'react';

// ──────────────────────────────────────────────
// 1. AppLogoIcon
// ──────────────────────────────────────────────
// The shapes are filled with currentColor, so the mark takes the text
// colour of wherever it sits (ink in light mode, white in dark mode).
// It is decorative by default because the link around it carries the
// accessible name ("UI Garage home").
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            viewBox="0 0 30 30"
            fill="currentColor"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
            focusable="false"
            {...props}
        >
            <path d="M3 10.3747C3 9.02287 4.3135 8.06036 5.60254 8.46743L6 8.59243V21.6979L5.60254 21.8239C4.3135 22.2309 3 21.2684 3 19.9166V10.3747Z" />
            <path d="M16 7.2374C16 5.67007 17.7209 4.7118 19.0533 5.53724L26.0533 9.87394C26.6419 10.2386 27 10.8817 27 11.5741V18.7172C27 19.4095 26.6419 20.0527 26.0533 20.4173L19.0533 24.754C17.7209 25.5795 16 24.6212 16 23.0539V7.2374Z" />
            <path d="M8 7.87568C8.00021 6.39048 9.56208 5.42353 10.8916 6.08564L14 7.63349V22.6569L10.8916 24.2058C9.56214 24.8678 8.00031 23.9008 8 22.4157V7.87568Z" />
        </svg>
    );
}
