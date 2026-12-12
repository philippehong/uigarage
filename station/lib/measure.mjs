/**
 * measure
 *
 * Code that runs inside the captured page (through Playwright's
 * page.evaluate). Playwright sends each function as source text, so every
 * function here must be self-contained: no imports, no outside helpers.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. FREEZE_CSS          - stop animations so screenshots are stable
 * 2. dismissOverlays()   - close cookie banners the privacy-friendly way
 * 3. hideFloatingLayers()- hide chat bubbles and other fixed widgets
 * 4. findBlocks()        - split the page into top-level blocks (desktop)
 * 5. measurePaths()      - find the same blocks again on another device
 * 6. collectLinks()      - every <a href> for page discovery
 * 6b. collectNavLinks()  - links in the main navigation (header, nav, or the top bar), not the footer
 * 7. findOverlayCandidates() - layers that may still cover the first
 *                          screen (judged by station/lib/overlays.mjs)
 * ---------------------------------------------------------
 *
 * Used by: station/capture.mjs
 * Pure post-processing lives in station/lib/sections.mjs (tested there).
 */

// ──────────────────────────────────────────────
// 1. FREEZE_CSS
// ──────────────────────────────────────────────
// Animations and transitions would leave half-faded elements in the
// screenshot. Scroll-triggered reveals have already run because the
// capture scrolls the whole page first.
export const FREEZE_CSS = `
*, *::before, *::after {
    animation-duration: 0s !important;
    animation-delay: 0s !important;
    transition-duration: 0s !important;
    transition-delay: 0s !important;
    caret-color: transparent !important;
    scroll-behavior: auto !important;
}`;

// ──────────────────────────────────────────────
// 2. dismissOverlays()
// ──────────────────────────────────────────────
// Consent banners cover the page. We never click "Accept": we prefer the
// option that refuses tracking, and when there is none we only hide the
// banner from the screenshot. Returns how many banners were handled.
export function dismissOverlays() {
    const refuse =
        /^(reject|decline|deny|refuse)( all)?|only (necessary|essential|required)|necessary only|essential only|continue without/i;
    const bannerHint =
        /cookie|consent|gdpr|privacy|cmp|onetrust|didomi|cookiebot|usercentrics/i;
    let handled = 0;

    // The site's own header is never a banner, unless its own name says
    // so. Vercel's sticky header holds <script> tags that mention
    // "cookie", and it was hidden on every page.
    const isSiteHeader = (element) =>
        element.matches('header, nav, [role="banner"], [role="navigation"]') ||
        element.querySelector('nav, [role="navigation"]') !== null;

    const candidates = [...document.querySelectorAll('body *')].filter(
        (element) => {
            const style = getComputedStyle(element);
            if (style.position !== 'fixed' && style.position !== 'sticky')
                return false;
            const hint = `${element.id} ${element.className} ${element.getAttribute('aria-label') ?? ''}`;
            if (bannerHint.test(hint)) return true;
            if (isSiteHeader(element)) return false;
            // innerText is what a visitor reads: no script or style code.
            return bannerHint.test(
                (element.innerText ?? element.textContent ?? '').slice(0, 600),
            );
        },
    );

    for (const banner of candidates) {
        const button = [
            ...banner.querySelectorAll('button, [role="button"], a'),
        ].find((item) => refuse.test((item.textContent ?? '').trim()));
        if (button) {
            button.click();
        }
        banner.style.setProperty('display', 'none', 'important');
        handled++;
    }

    return handled;
}

// ──────────────────────────────────────────────
// 3. hideFloatingLayers()
// ──────────────────────────────────────────────
// Chat bubbles, "back to top" buttons and promo popups are fixed to the
// viewport and would float over random sections. Fixed bars at the very
// top (sticky navbars) stay, because they are part of the design.
export function hideFloatingLayers() {
    let hidden = 0;

    for (const element of document.querySelectorAll('body *')) {
        const style = getComputedStyle(element);
        if (style.position !== 'fixed') continue;

        const rect = element.getBoundingClientRect();
        const isTopBar =
            rect.top <= 2 &&
            rect.height < 200 &&
            rect.width >= innerWidth * 0.8;
        if (isTopBar || rect.width === 0 || rect.height === 0) continue;

        element.style.setProperty('visibility', 'hidden', 'important');
        hidden++;
    }

    // A modal often locks scrolling on <html> or <body>; unlock it.
    document.documentElement.style.setProperty(
        'overflow',
        'visible',
        'important',
    );
    document.body.style.setProperty('overflow', 'visible', 'important');

    return hidden;
}

// ──────────────────────────────────────────────
// 4. findBlocks()
// ──────────────────────────────────────────────
// Real sites wrap everything in layers of <div>. We walk down while a
// container has a single large child, then take its large children as
// blocks. Elements with display: contents are looked through. Very tall blocks (a <main>, a long wrapper) are opened again so
// one block never swallows half the page. Each block gets a CSS path so
// the same element can be found on tablet and mobile.
export function findBlocks() {
    const viewportWidth = innerWidth;
    const viewportHeight = innerHeight;
    const skipTags = new Set([
        'SCRIPT',
        'STYLE',
        'NOSCRIPT',
        'TEMPLATE',
        'LINK',
        'META',
        'IFRAME',
        'svg',
    ]);

    const rectOf = (element) => {
        const rect = element.getBoundingClientRect();
        return {
            x: rect.left + scrollX,
            y: rect.top + scrollY,
            width: rect.width,
            height: rect.height,
        };
    };

    const isShown = (element) => {
        const style = getComputedStyle(element);
        return (
            style.display !== 'none' &&
            style.visibility !== 'hidden' &&
            parseFloat(style.opacity) > 0.05
        );
    };

    // An element with display: contents draws no box: its children are
    // laid out as if it were not there. Notion wraps its whole page in
    // one, so the page looked empty inside and became one block. Such an
    // element is looked through, to its own children.
    const layoutChildren = (element) =>
        [...element.children].flatMap((child) =>
            getComputedStyle(child).display === 'contents'
                ? layoutChildren(child)
                : [child],
        );

    const bigChildren = (element) =>
        layoutChildren(element).filter((child) => {
            if (skipTags.has(child.tagName) || !isShown(child)) return false;
            const rect = rectOf(child);
            return rect.height >= 24 && rect.width >= viewportWidth * 0.5;
        });

    const pathOf = (element) => {
        const parts = [];
        let current = element;
        while (current && current !== document.body) {
            const index =
                [...current.parentElement.children].indexOf(current) + 1;
            parts.unshift(`:nth-child(${index})`);
            current = current.parentElement;
        }
        return 'body > ' + parts.join(' > ');
    };

    // Follows a chain of single large children (div > div > div) and
    // returns how many large children the first real container has.
    const innerCount = (element) => {
        let current = element;
        for (let depth = 0; depth < 12; depth++) {
            const children = bigChildren(current);
            if (children.length !== 1) return children.length;
            current = children[0];
        }
        return 0;
    };

    const collect = (element, depth) => {
        const children = bigChildren(element);
        if (children.length === 0) return depth === 0 ? [] : [element];
        if (children.length === 1 && depth < 12)
            return collect(children[0], depth + 1);

        const blocks = [];
        for (const child of children) {
            const rect = rectOf(child);
            const isWrapper =
                child.tagName === 'MAIN' || rect.height > viewportHeight * 2.5;
            if (isWrapper && depth < 12 && innerCount(child) >= 2) {
                blocks.push(...collect(child, depth + 1));
            } else {
                blocks.push(child);
            }
        }
        return blocks;
    };

    const paintedBackground = (element) => {
        let current = element;
        while (current) {
            const color = getComputedStyle(current).backgroundColor;
            if (
                color &&
                color !== 'transparent' &&
                !/rgba\(.*,\s*0\)$/.test(color)
            )
                return color;
            current = current.parentElement;
        }
        return 'rgb(255, 255, 255)';
    };

    const textOf = (element) =>
        (element.innerText ?? '').replace(/\s+/g, ' ').trim();

    // Blocks are sorted top to bottom and nested duplicates removed, as a
    // sticky header can be reported again inside another wrapper.
    const raw = collect(document.body, 0)
        .map((element) => ({ element, rect: rectOf(element) }))
        .sort((a, b) => a.rect.y - b.rect.y)
        .filter(
            (item, index, list) =>
                !list
                    .slice(0, index)
                    .some((other) => other.element.contains(item.element)),
        );

    return raw.map(({ element, rect }, index) => {
        const text = textOf(element);
        const buttons = [
            ...element.querySelectorAll(
                'button, [role="button"], a[class*="btn" i], a[class*="button" i]',
            ),
        ];
        const images = [
            ...element.querySelectorAll('img, svg, picture'),
        ].filter((image) => {
            const box = image.getBoundingClientRect();
            return (
                box.width >= 24 && box.height >= 12 && !image.closest('button')
            );
        });
        const role = element.getAttribute('role');

        return {
            path: pathOf(element),
            tag: element.tagName.toLowerCase(),
            role,
            top: rect.y,
            height: rect.height,
            rect,
            isFirst: index === 0,
            isLast: index === raw.length - 1,
            isBeforeFooter: index === raw.length - 2,
            text: text.slice(0, 1500),
            textLength: text.length,
            // For text search (spec 006 R9): the full visible text, plus
            // what images and icon-only buttons say to screen readers.
            // station/lib/text.mjs tidies and caps it.
            searchParts: [
                text.slice(0, 6000),
                ...images
                    .map((image) => image.getAttribute('alt') ?? '')
                    .filter(Boolean)
                    .slice(0, 40),
                ...buttons
                    .filter((button) => textOf(button) === '')
                    .map((button) => button.getAttribute('aria-label') ?? '')
                    .filter(Boolean)
                    .slice(0, 20),
            ],
            headings: [...element.querySelectorAll('h1, h2, h3')]
                .map(textOf)
                .filter(Boolean)
                .slice(0, 10),
            buttons: buttons.length,
            buttonLabels: buttons
                .map(textOf)
                .filter((label) => label && label.length <= 40)
                .slice(0, 8),
            links: element.querySelectorAll('a[href]').length,
            images: images.length,
            videos: element.querySelectorAll('video').length,
            // Only <details> counts: carousels and menus also use aria-expanded.
            details: element.querySelectorAll('details').length,
            quotes: element.querySelectorAll(
                'blockquote, q, figure > blockquote',
            ).length,
            inputs: element.querySelectorAll(
                'input:not([type="hidden"]), textarea, select',
            ).length,
            emailInputs: element.querySelectorAll(
                'input[type="email"], input[name*="email" i]',
            ).length,
            background: paintedBackground(element),
            accents: buttons
                .slice(0, 6)
                .map((button) => getComputedStyle(button).backgroundColor),
        };
    });
}

// ──────────────────────────────────────────────
// 5. measurePaths()
// ──────────────────────────────────────────────
// On tablet and mobile the markup is the same, only the layout changes,
// so the desktop CSS paths usually still point at the same blocks.
// Missing or hidden elements return null and get no box on that device.
export function measurePaths(paths) {
    const result = {};

    for (const path of paths) {
        const element = document.querySelector(path);
        if (!element) {
            result[path] = null;
            continue;
        }
        const style = getComputedStyle(element);
        const rect = element.getBoundingClientRect();
        const shown =
            style.display !== 'none' &&
            style.visibility !== 'hidden' &&
            rect.width > 0 &&
            rect.height > 0;

        result[path] = shown
            ? {
                  x: rect.left + scrollX,
                  y: rect.top + scrollY,
                  width: rect.width,
                  height: rect.height,
              }
            : null;
    }

    return result;
}

// ──────────────────────────────────────────────
// 6. collectLinks()
// ──────────────────────────────────────────────
// Raw hrefs in page order (nav first). Filtering and ranking happen in
// station/lib/urls.mjs where they can be tested.
export function collectLinks() {
    return [...document.querySelectorAll('a[href]')].map((link) => link.href);
}

// The main navigation is where a site puts its top pages. Links hidden in
// a closed dropdown (mega menus) are still in the page, so they count.
// Anything inside a footer is left out, even a <nav> there. Runs in the
// browser, so it uses only DOM APIs.
// Some navbars are plain <div>s with no header, nav or role (raycast.com),
// so nothing matched and the menu pages were lost. Then the links shown in
// the bar at the top of the first screen (the top 120px) are the
// navigation. Everything stays inside the function: it runs in the page.
export function collectNavLinks() {
    const topBarHeight = 120;
    const selector = 'header a[href], nav a[href], [role="navigation"] a[href]';
    const outsideFooter = (link) =>
        !link.closest('footer, [role="contentinfo"]');

    const tagged = [...document.querySelectorAll(selector)].filter(
        outsideFooter,
    );
    if (tagged.length > 0) {
        return tagged.map((link) => link.href);
    }

    return [...document.querySelectorAll('a[href]')]
        .filter(outsideFooter)
        .filter((link) => {
            const rect = link.getBoundingClientRect();
            return (
                rect.width > 0 &&
                rect.height > 0 &&
                rect.bottom > 0 &&
                rect.top < topBarHeight
            );
        })
        .map((link) => link.href);
}

// ──────────────────────────────────────────────
// 7. findOverlayCandidates()
// ──────────────────────────────────────────────
// Runs after hideFloatingLayers(), so most fixed layers are already
// hidden. What is left: fixed layers it kept (top bars) and modal dialogs,
// which can be absolute or sit in the top layer. Each candidate is a plain
// object; blockingOverlays() in overlays.mjs decides which ones block.
export function findOverlayCandidates() {
    const candidates = [];
    const seen = [];
    const isModal = (element) =>
        (element.matches('[role="dialog"], [role="alertdialog"]') &&
            element.getAttribute('aria-modal') === 'true') ||
        (element.tagName === 'DIALOG' && element.open);

    for (const element of document.querySelectorAll('body *')) {
        const style = getComputedStyle(element);
        if (style.position !== 'fixed' && !isModal(element)) continue;
        if (
            style.display === 'none' ||
            style.visibility === 'hidden' ||
            Number(style.opacity) === 0
        )
            continue;
        // A child of a layer we already have is part of that layer.
        if (seen.some((parent) => parent.contains(element))) continue;

        const rect = element.getBoundingClientRect();
        if (rect.width === 0 || rect.height === 0) continue;
        seen.push(element);

        const text = (element.innerText ?? '').replace(/\s+/g, ' ').trim();
        candidates.push({
            rect: {
                top: rect.top,
                left: rect.left,
                width: rect.width,
                height: rect.height,
            },
            zIndex: Number.parseInt(style.zIndex, 10) || 0,
            pointerEvents: style.pointerEvents,
            hasText: text.length > 0,
            label: `${element.tagName.toLowerCase()}${element.id ? `#${element.id}` : ''}: ${text.slice(0, 80)}`,
        });
    }

    return candidates;
}
