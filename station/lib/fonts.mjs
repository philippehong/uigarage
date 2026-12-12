/**
 * fonts.mjs
 *
 * In-page code (run through page.evaluate) that lists the font families
 * rendering visible text, with their role, weights and how often each is
 * used, plus the stylesheet and font file URLs the page loaded. Where the
 * fonts come from is worked out in node by fonts-source.mjs.
 *
 * Like structure.mjs, readFonts must be self-contained: Playwright sends
 * it as source text, so it cannot use imports or outside helpers.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. readFonts() - { seen, stylesheets, fontFiles, siteHost }
 *    a. Which family drew the text (document.fonts.check, research R1)
 *    b. Role of an element (heading, button, code, body)
 *    c. Walk visible text elements
 *    d. Loaded URLs
 * ---------------------------------------------------------
 *
 * Used by: station/capture.mjs (desktop only)
 * Never downloads or stores a font file (spec 006, FR-003).
 */

// ──────────────────────────────────────────────
// 1. readFonts()
// ──────────────────────────────────────────────
// opts.maxElements keeps very long pages fast.
export function readFonts(opts = {}) {
    const O = { maxElements: 4000, ...opts };
    const GENERIC =
        /^(serif|sans-serif|monospace|cursive|fantasy|system-ui|ui-sans-serif|ui-serif|ui-monospace|ui-rounded|emoji|math|-apple-system|blinkmacsystemfont)$/i;

    // ── a. Which family drew the text ──
    // The first family of the stack that has a loaded web face, else the
    // first family (marked uncertain when it is a web font that did not
    // load). Generic names cannot be checked and count as system fonts.
    const webFaces = new Set();
    for (const face of document.fonts) {
        if (face.status === 'loaded') {
            webFaces.add(face.family.replace(/["']/g, '').toLowerCase());
        }
    }
    const pick = (stack) => {
        const families = stack
            .split(',')
            .map((part) => part.replace(/["']/g, '').trim())
            .filter(Boolean);
        // The last generic family ("sans-serif", "serif", "cursive") is
        // what the site expects to look closest to its font: the server
        // uses it to guess the font's category (spec 012).
        const fallback =
            [...families]
                .reverse()
                .find((family) => GENERIC.test(family))
                ?.toLowerCase() ?? null;
        const loaded = families.find((family) =>
            webFaces.has(family.toLowerCase()),
        );
        if (loaded)
            return {
                family: loaded,
                webFont: true,
                uncertain: false,
                fallback,
            };
        const first = families[0] ?? '';
        return {
            family: first,
            webFont: false,
            uncertain: !GENERIC.test(first) && families.length > 1,
            fallback,
        };
    };

    // ── b. Role of an element ──
    const roleOf = (element, family) => {
        if (/mono|code/i.test(family) || element.closest('code,pre,kbd'))
            return 'code';
        if (element.closest('h1,h2,h3,h4,h5,h6')) return 'heading';
        if (element.closest('button,[role="button"],a.button,a.btn'))
            return 'button';
        return 'body';
    };

    // ── c. Walk visible text elements ──
    // Only elements that own text (a text node child), so a wrapper's
    // inherited font is not counted again for every child.
    const seen = new Map();
    let count = 0;
    const walker = document.createTreeWalker(
        document.body,
        NodeFilter.SHOW_ELEMENT,
    );
    for (
        let element = walker.currentNode;
        element && count < O.maxElements;
        element = walker.nextNode()
    ) {
        if (
            ['SCRIPT', 'STYLE', 'NOSCRIPT', 'TEMPLATE', 'SVG'].includes(
                element.tagName,
            )
        )
            continue;
        const ownsText = [...element.childNodes].some(
            (node) => node.nodeType === 3 && node.textContent.trim().length > 1,
        );
        if (!ownsText) continue;
        const cs = getComputedStyle(element);
        if (
            cs.display === 'none' ||
            cs.visibility === 'hidden' ||
            Number.parseFloat(cs.opacity) === 0
        )
            continue;
        const r = element.getBoundingClientRect();
        if (r.width < 1 || r.height < 1) continue;
        count++;

        const choice = pick(cs.fontFamily);
        if (!choice.family) continue;
        const role = roleOf(element, choice.family);
        const key = `${choice.family}|${role}`;
        const entry = seen.get(key) ?? {
            family: choice.family,
            role,
            weights: [],
            uses: 0,
            webFont: choice.webFont,
            uncertain: choice.uncertain,
            fallback: choice.fallback,
        };
        entry.fallback ??= choice.fallback;
        const weight = Number(cs.fontWeight);
        if (weight && !entry.weights.includes(weight))
            entry.weights.push(weight);
        entry.uses++;
        seen.set(key, entry);
    }

    // ── d. Loaded URLs ──
    const stylesheets = [
        ...document.querySelectorAll('link[rel~="stylesheet"][href]'),
    ].map((link) => link.href);
    for (const sheet of document.styleSheets) {
        if (sheet.href) stylesheets.push(sheet.href);
        // Same-origin sheets can be read: @import of Google Fonts CSS.
        try {
            for (const rule of sheet.cssRules) {
                if (rule.href) stylesheets.push(rule.href);
            }
        } catch {
            // Cross-origin sheet: its URL is enough.
        }
    }
    const fontFiles = performance
        .getEntriesByType('resource')
        .map((entry) => entry.name)
        .filter(
            (name) =>
                /\.(woff2?|ttf|otf|eot)(\?|$)/i.test(name) ||
                /typekit\.net\/af\//.test(name),
        );

    return {
        seen: [...seen.values()],
        stylesheets: [...new Set(stylesheets)].slice(0, 60),
        fontFiles: [...new Set(fontFiles)].slice(0, 80),
        siteHost: location.hostname,
    };
}
