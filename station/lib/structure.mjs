/**
 * structure.mjs
 *
 * In-page code (run through page.evaluate) that reads one section's layout
 * tree from computed styles: what sits where, in which rows and columns,
 * with which fonts, colours and spacing. No AI: the same page gives the
 * same JSON. Positions are CSS px from the section's top-left corner.
 *
 * Like measure.mjs, the function must be self-contained: Playwright sends
 * it as source text, so it cannot use imports or outside helpers.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. extractSection({ selectors, opts })
 *    a. Find the parts   - one or more sibling elements (merged intros)
 *    b. Helpers          - hex colours (any CSS colour), px, boxes,
 *                          visibility, styles, shadows, visible text
 *    c. Leaf builders    - text (with "lines" and inline chips), button,
 *                          icon link, media, illustration
 *    d. walk()           - keeps containers with layout or a surface
 *    e. Result           - { size, origin, background, tree, stats }
 * ---------------------------------------------------------
 *
 * Tokens and copy are worked out from the tree in node, where they can be
 * tested: station/lib/layout.mjs.
 * Used by: station/capture.mjs (desktop only)
 */

// ──────────────────────────────────────────────
// 1. extractSection()
// ──────────────────────────────────────────────
// opts.maxNodes stops the tree growing on very busy sections.
// A container with at least illustrationMin elements that covers more than
// illustrationArea of the section (a product mock-up built in HTML) is
// kept as one "illustration" node instead of flooding the tree, unless
// it holds linkGridMin links or more.
export function extractSection({ selectors, opts = {} }) {
    const O = {
        maxNodes: 220,
        maxText: 280,
        illustrationMin: 90,
        illustrationArea: 0.12,
        linkGridMin: 12,
        ...opts,
    };

    // ── a. Find the parts ──
    // A merged section is several siblings (a title strip and the block
    // under it). Each part is walked and the parts become one tree.
    const parts = selectors
        .map((query) => {
            try {
                return document.querySelector(query);
            } catch {
                return null;
            }
        })
        .filter(Boolean);
    if (parts.length === 0) return { error: 'section_not_found' };
    const roots = new Set(parts);
    const root = parts.reduce((tallest, part) =>
        part.getBoundingClientRect().height >
        tallest.getBoundingClientRect().height
            ? part
            : tallest,
    );

    // ── b. Helpers ──
    // R is the box around all parts; every position is relative to it.
    const rects = parts.map((part) => part.getBoundingClientRect());
    const R = {
        left: Math.min(...rects.map((r) => r.left)),
        top: Math.min(...rects.map((r) => r.top)),
        right: Math.max(...rects.map((r) => r.right)),
        bottom: Math.max(...rects.map((r) => r.bottom)),
    };
    R.width = R.right - R.left;
    R.height = R.bottom - R.top;

    const px = (value) => Math.round(Number.parseFloat(value) || 0);
    // Any CSS colour to #rrggbb, or #rrggbbaa when see-through; null when
    // fully transparent, so "no colour" never counts as a token. Modern
    // sites use oklch()/oklab()/color(), which an AI tool reading the JSON
    // may not understand, so those are painted on a 1px canvas and read
    // back as plain sRGB. The canvas is made once per call.
    const toHex = (r, g, b, alpha) => {
        if (alpha === 0) return null;
        const solid = `#${[r, g, b]
            .map((n) => Math.round(Number(n)).toString(16).padStart(2, '0'))
            .join('')}`;
        return alpha < 1
            ? `${solid}${Math.round(alpha * 255)
                  .toString(16)
                  .padStart(2, '0')}`
            : solid;
    };
    let paint = null;
    const hex = (color) => {
        const text = String(color ?? '').trim();
        if (!text || text === 'transparent' || text === 'none') return null;
        const match = text.match(
            /^rgba?\(([\d.]+)[, ]+([\d.]+)[, ]+([\d.]+)(?:[,/ ]+([\d.]+))?\)$/,
        );
        if (match) {
            const alpha =
                match[4] === undefined ? 1 : Number.parseFloat(match[4]);
            return toHex(match[1], match[2], match[3], alpha);
        }
        try {
            if (!paint) {
                const canvas = document.createElement('canvas');
                canvas.width = 1;
                canvas.height = 1;
                paint = canvas.getContext('2d', { willReadFrequently: true });
            }
            paint.clearRect(0, 0, 1, 1);
            paint.fillStyle = '#000000';
            paint.fillStyle = text;
            paint.fillRect(0, 0, 1, 1);
            const [r, g, b, a] = paint.getImageData(0, 0, 1, 1).data;
            return toHex(r, g, b, Math.round((a / 255) * 100) / 100);
        } catch {
            return text;
        }
    };
    // Shadow layers that draw nothing (transparent or all zero) are
    // dropped, and each kept layer's colour becomes hex. Cutting the raw
    // string left half a colour in the JSON, which no tool can read.
    const shadowOf = (value) => {
        if (!value || value === 'none') return undefined;
        const layers = value
            .split(/,(?![^(]*\))/)
            .map((layer) => layer.trim())
            .map((layer) => {
                const colour = layer.match(
                    /(?:rgba?|oklch|oklab|lab|lch|hsla?|color)\([^)]*\)|#[0-9a-f]{3,8}/i,
                );
                const converted = colour ? hex(colour[0]) : '#000000';
                if (converted === null) return null;
                const sizes = (colour ? layer.replace(colour[0], '') : layer)
                    .replace(/\s+/g, ' ')
                    .trim();
                // "0px 0px 0px 0px" draws nothing whatever its colour.
                if (!/[1-9]/.test(sizes)) return null;
                return `${sizes} ${converted}`.trim();
            })
            .filter(Boolean);
        return layers.length ? layers.join(', ') : undefined;
    };
    const box = (r) => ({
        x: Math.round(r.left - R.left),
        y: Math.round(r.top - R.top),
        w: Math.round(r.width),
        h: Math.round(r.height),
    });
    const hidden = (cs) =>
        cs.display === 'none' ||
        cs.visibility === 'hidden' ||
        Number.parseFloat(cs.opacity) === 0;
    const outside = (r) =>
        r.bottom <= R.top ||
        r.top >= R.bottom ||
        r.right <= R.left ||
        r.left >= R.right;
    const clean = (text) =>
        text.replace(/\s+/g, ' ').trim().slice(0, O.maxText);
    const family = (fonts) => fonts.split(',')[0].replace(/["']/g, '').trim();
    const BLOCK = /^(block|flex|grid|list-item|table|flow-root)$/;
    const MEDIA = ['IMG', 'SVG', 'VIDEO', 'CANVAS'];

    // Text only a screen reader gets (Tailwind's sr-only: a 1px absolute
    // box). It names an icon link, but nobody sees it on the page.
    const screenReaderOnly = (element, cs) => {
        const r = element.getBoundingClientRect();
        return (
            cs.position === 'absolute' &&
            r.width <= 1 &&
            r.height <= 1 &&
            Boolean(element.textContent.trim())
        );
    };
    // The words a visitor can see. innerText still counts text faded to
    // opacity 0 (the next step of an animation) and screen-reader text,
    // which made headlines read "10:00 PM 10:00 PM Booked ...". `skip`
    // holds elements whose words are kept apart (inline chips).
    const visibleText = (element, skip = new Set()) => {
        const words = [];
        const visit = (node) => {
            if (node.nodeType === 3) {
                words.push(node.textContent);
                return;
            }
            if (node.nodeType !== 1 || skip.has(node)) return;
            const cs = getComputedStyle(node);
            if (hidden(cs) || screenReaderOnly(node, cs)) return;
            if (
                cs.display.startsWith('block') ||
                cs.display === 'flex' ||
                cs.display === 'grid'
            )
                words.push(' ');
            node.childNodes.forEach(visit);
            if (node.tagName === 'BR') words.push(' ');
        };
        visit(element);
        return clean(words.join(' ').replace(/\s+/g, ' '));
    };
    // The last visible word before a chip, so a rebuild knows where in
    // the headline it goes ("after 'Where'"). Null when it opens the line.
    const wordBefore = (heading, chip, chips) => {
        const words = [];
        let found = false;
        const visit = (node) => {
            if (found) return;
            if (node === chip) {
                found = true;
                return;
            }
            if (node.nodeType === 3) {
                words.push(node.textContent);
                return;
            }
            if (node.nodeType !== 1 || chips.includes(node)) return;
            const cs = getComputedStyle(node);
            if (hidden(cs) || screenReaderOnly(node, cs)) return;
            node.childNodes.forEach(visit);
        };
        visit(heading);
        return (
            words.join(' ').trim().split(/\s+/).filter(Boolean).at(-1) ?? null
        );
    };
    // A "chip" inside a headline: a photo, clock or badge set inline with
    // the words. Sites mark them aria-hidden, or give them their own
    // inline box with a fill or a picture. Their words are not part of
    // the headline, so they are listed apart with their box.
    const chipsOf = (heading) => {
        const chips = [];
        for (const child of heading.querySelectorAll('*')) {
            if (chips.some((chip) => chip.element.contains(child))) continue;
            const cs = getComputedStyle(child);
            if (hidden(cs)) continue;
            const r = child.getBoundingClientRect();
            if (r.width < 4 || r.height < 4) continue;
            const inline = cs.display.startsWith('inline');
            const marked = child.getAttribute('aria-hidden') === 'true';
            const filled =
                Boolean(hex(cs.backgroundColor)) ||
                cs.backgroundImage !== 'none';
            const pictured =
                MEDIA.includes(child.tagName.toUpperCase()) ||
                Boolean(child.querySelector('img,svg,video,canvas,picture'));
            if (
                (marked && (inline || filled || pictured)) ||
                (inline && (filled || pictured))
            ) {
                chips.push({ element: child, r, cs });
            }
        }
        return chips;
    };

    // The colour behind the section: its own, or the first ancestor's.
    const backgroundOf = (element) => {
        for (let e = element; e; e = e.parentElement) {
            const cs = getComputedStyle(e);
            const color = hex(cs.backgroundColor);
            if (color || cs.backgroundImage !== 'none') {
                return {
                    color,
                    image:
                        cs.backgroundImage === 'none'
                            ? null
                            : cs.backgroundImage.slice(0, 200),
                };
            }
        }
        return { color: '#ffffff', image: null };
    };

    // Children as laid out: display:contents wrappers are see-through.
    const kidsOf = (element) => {
        const kids = [];
        for (const child of element.children) {
            if (getComputedStyle(child).display === 'contents') {
                kids.push(...kidsOf(child));
            } else {
                kids.push(child);
            }
        }
        return kids;
    };

    const surface = (cs) => {
        const s = {};
        const background = hex(cs.backgroundColor);
        if (background) s.background = background;
        if (cs.backgroundImage !== 'none') {
            s.backgroundImage = /gradient/.test(cs.backgroundImage)
                ? cs.backgroundImage.slice(0, 160)
                : 'image';
        }
        const borderWidth = px(cs.borderTopWidth);
        if (borderWidth && cs.borderTopStyle !== 'none') {
            s.border = `${borderWidth}px ${hex(cs.borderTopColor)}`;
        }
        const radius = px(cs.borderTopLeftRadius);
        if (radius) s.radius = radius;
        const shadow = shadowOf(cs.boxShadow);
        if (shadow) s.shadow = shadow;
        return s;
    };
    const padding = (cs) => {
        const values = [
            cs.paddingTop,
            cs.paddingRight,
            cs.paddingBottom,
            cs.paddingLeft,
        ].map(px);
        return values.some(Boolean) ? values : undefined;
    };
    const textStyle = (cs) => ({
        font: family(cs.fontFamily),
        size: px(cs.fontSize),
        weight: Number(cs.fontWeight),
        lineHeight: cs.lineHeight === 'normal' ? 'normal' : px(cs.lineHeight),
        tracking:
            cs.letterSpacing === 'normal'
                ? 0
                : Math.round(Number.parseFloat(cs.letterSpacing) * 100) / 100,
        color: hex(cs.color),
        align: cs.textAlign,
        ...(cs.textTransform === 'none' ? {} : { transform: cs.textTransform }),
    });

    // The element holding most of the text: its style is what the reader
    // sees, even when the outer link or wrapper has other values.
    const dominant = (element) => {
        let best = element;
        let most = -1;
        for (const e of [element, ...element.querySelectorAll('*')]) {
            let length = 0;
            for (const node of e.childNodes) {
                if (node.nodeType === 3)
                    length += node.textContent.trim().length;
            }
            if (length > most && !hidden(getComputedStyle(e))) {
                most = length;
                best = e;
            }
        }
        return best;
    };
    // Gradient-filled text (background-clip: text) has no real colour.
    const gradientText = (cs) =>
        /text/.test(cs.webkitBackgroundClip || cs.backgroundClip) &&
        cs.backgroundImage !== 'none'
            ? cs.backgroundImage.slice(0, 160)
            : undefined;

    // Inline runs in another colour than the block (a two-tone headline).
    const runsOf = (element, base, skip = []) => {
        const runs = [];
        for (const child of element.querySelectorAll('*')) {
            if (skip.some((chip) => chip === child || chip.contains(child)))
                continue;
            const cs = getComputedStyle(child);
            if (hidden(cs) || screenReaderOnly(child, cs)) continue;
            const color = hex(cs.color);
            const text = visibleText(child);
            if (
                text &&
                color &&
                color !== base &&
                !runs.some((run) => run.text.includes(text))
            ) {
                runs.push({ text, color, weight: Number(cs.fontWeight) });
            }
            if (runs.length >= 6) break;
        }
        return runs.length ? runs : undefined;
    };

    // ── c. Leaf builders ──
    let count = 0;
    const isButtonLike = (element, cs) => {
        if (
            element.tagName === 'BUTTON' ||
            element.getAttribute('role') === 'button'
        )
            return true;
        if (element.tagName !== 'A') return false;
        const s = surface(cs);
        const height = element.getBoundingClientRect().height;
        return (
            Boolean(s.background || s.border) &&
            (px(cs.paddingLeft) >= 8 || (height >= 24 && height <= 72))
        );
    };

    const textLeaf = (element, cs, r) => {
        const tag = element.tagName.toLowerCase();
        const level = /^h[1-6]$/.test(tag) ? Number(tag[1]) : null;
        const dominantStyle = getComputedStyle(dominant(element));
        const style = { ...textStyle(dominantStyle), align: cs.textAlign };
        const gradient = gradientText(dominantStyle) || gradientText(cs);
        if (gradient) style.gradient = gradient;
        // How many lines the text wraps to, so a rebuild in another font
        // can keep the same shape.
        const lines =
            typeof style.lineHeight === 'number' && style.lineHeight > 0
                ? Math.max(1, Math.round(r.height / style.lineHeight))
                : undefined;
        // Headlines with a photo or widget set between the words keep the
        // words alone in `text`, and each chip in `inline`.
        const chips = level ? chipsOf(element) : [];
        const chipElements = chips.map((chip) => chip.element);
        const inline = chips.map(
            ({ element: chip, r: chipBox, cs: chipStyle }) => {
                const surf = surface(chipStyle);
                const media =
                    chip.querySelector('img,video,canvas,picture') ||
                    ['IMG', 'VIDEO', 'CANVAS'].includes(chip.tagName)
                        ? 'photo'
                        : chip.querySelector('svg') ||
                            chip.tagName.toUpperCase() === 'SVG'
                          ? 'graphic'
                          : undefined;
                return {
                    box: box(chipBox),
                    text: visibleText(chip) || undefined,
                    after: wordBefore(element, chip, chipElements),
                    media,
                    ...surf,
                };
            },
        );
        return {
            type: level ? 'heading' : element.closest('a') ? 'link' : 'text',
            ...(level ? { level } : {}),
            text: visibleText(element, new Set(chipElements)),
            lines,
            box: box(r),
            style,
            runs: runsOf(element, style.color, chipElements),
            ...(inline.length ? { inline } : {}),
        };
    };

    // A link or button with only an icon. Its name comes from aria-label,
    // title or screen-reader text, so it is not mistaken for visible text.
    const iconLinkLeaf = (element, cs, r, label) => ({
        type: 'icon-link',
        label,
        href: element.getAttribute('href') || undefined,
        box: box(r),
        ...surface(cs),
    });
    const iconLabel = (element) => {
        if (!['A', 'BUTTON'].includes(element.tagName)) return null;
        if (visibleText(element)) return null;
        if (!element.querySelector('svg,img,span,i')) return null;
        const label =
            element.getAttribute('aria-label') ||
            element.getAttribute('title') ||
            clean(element.textContent || '') ||
            element.querySelector('img')?.getAttribute('alt');
        return label ? clean(label) : null;
    };

    const buttonLeaf = (element, cs, r) => ({
        type: 'button',
        text: visibleText(element),
        href: element.getAttribute('href') || undefined,
        box: box(r),
        style: {
            ...textStyle(getComputedStyle(dominant(element))),
            ...surface(cs),
            padding: padding(cs),
        },
        icon: element.querySelector('svg') ? true : undefined,
    });

    const mediaLeaf = (element, cs, r) => {
        const tag = element.tagName.toLowerCase();
        const small = r.width <= 40 && r.height <= 40;
        let type = tag;
        if (tag === 'svg') type = small ? 'icon' : 'graphic';
        if (tag === 'img') type = small ? 'icon' : 'image';
        return {
            type,
            box: box(r),
            alt:
                element.getAttribute('alt') ||
                element.getAttribute('aria-label') ||
                undefined,
            src:
                tag === 'img'
                    ? (element.currentSrc || element.src || '').slice(0, 300) ||
                      undefined
                    : undefined,
            ...surface(cs),
        };
    };

    const illustrationLeaf = (element, cs, r, elements) => {
        const sampleText = [];
        for (const t of element.querySelectorAll(
            'h1,h2,h3,h4,p,span,a,button,li',
        )) {
            const text = clean(t.innerText || '');
            if (
                text &&
                text.length < 60 &&
                !sampleText.includes(text) &&
                !t.querySelector('p,span')
            ) {
                sampleText.push(text);
            }
            if (sampleText.length >= 10) break;
        }
        // Clip the box to the section so a scrolling strip stays inside it.
        const b = box(r);
        if (b.x < 0) {
            b.w += b.x;
            b.x = 0;
        }
        b.w = Math.min(b.w, Math.round(R.width) - b.x);
        return {
            type: 'illustration',
            box: b,
            elements,
            contains: {
                images: element.querySelectorAll('img,picture').length,
                svgs: element.querySelectorAll('svg').length,
                texts: sampleText.length,
            },
            ...(r.width > R.width * 1.2
                ? { note: 'wider than the section (likely a scrolling strip)' }
                : {}),
            sampleText,
            ...surface(cs),
        };
    };

    // ── d. walk() ──
    // Leaves are media, buttons and text. A container is kept only when it
    // carries layout (flex or grid with 2+ children) or a visible surface;
    // otherwise its children are lifted up a level.
    const sectionArea = R.width * R.height;
    const walk = (element) => {
        if (count >= O.maxNodes) return [];
        const cs = getComputedStyle(element);
        if (hidden(cs) || cs.position === 'fixed') return [];
        const r = element.getBoundingClientRect();
        const tag = element.tagName.toLowerCase();
        const sized = r.width >= 1 && r.height >= 1;
        if (sized && outside(r)) return [];

        if (
            ['img', 'svg', 'video', 'canvas', 'picture', 'iframe'].includes(tag)
        ) {
            if (!sized) return [];
            count++;
            const target =
                tag === 'picture'
                    ? element.querySelector('img') || element
                    : element;
            return [mediaLeaf(target, cs, r)];
        }
        // Icon links are small; a big link with only a picture is a card.
        const label =
            sized && r.width <= 64 && r.height <= 64
                ? iconLabel(element)
                : null;
        if (label) {
            count++;
            return [iconLinkLeaf(element, cs, r, label)];
        }
        if (
            sized &&
            isButtonLike(element, cs) &&
            clean(element.innerText || '')
        ) {
            count++;
            return [buttonLeaf(element, cs, r)];
        }

        const kids = kidsOf(element).filter(
            (child) =>
                !['SCRIPT', 'STYLE', 'NOSCRIPT', 'TEMPLATE'].includes(
                    child.tagName,
                ),
        );
        // A small icon next to text (an arrow, a logo mark) does not stop
        // it being one text element.
        const isIcon = (child) => {
            const b = child.getBoundingClientRect();
            return (
                ['IMG', 'SVG'].includes(child.tagName.toUpperCase()) &&
                b.width <= 40 &&
                b.height <= 40
            );
        };
        const blockKids = kids.filter(
            (child) =>
                !isIcon(child) &&
                (BLOCK.test(getComputedStyle(child).display) ||
                    MEDIA.includes(child.tagName.toUpperCase())),
        );
        const text = visibleText(element);
        // A heading is one element even when its lines are block spans.
        const isHeading =
            /^H[1-6]$/.test(element.tagName) &&
            !element.querySelector('img,video,canvas');
        if (sized && text && (blockKids.length === 0 || isHeading)) {
            count++;
            return [textLeaf(element, cs, r)];
        }

        if (!roots.has(element) && sized) {
            const elements = element.getElementsByTagName('*').length;
            const isBusy =
                elements >= O.illustrationMin &&
                (r.width * r.height) / sectionArea >= O.illustrationArea;
            // A link grid (a footer, a mega menu) is real content, not a
            // mock-up, so many links keep the container as a tree.
            const isLinkGrid =
                element.querySelectorAll('a[href]').length >= O.linkGridMin;
            if (
                isBusy &&
                !isLinkGrid &&
                element.querySelectorAll('h1,h2').length === 0
            ) {
                count++;
                return [illustrationLeaf(element, cs, r, elements)];
            }
        }

        const children = kids.flatMap(walk);
        const surf = surface(cs);
        const hasLayout =
            (cs.display.includes('flex') || cs.display.includes('grid')) &&
            children.length >= 2;
        const hasSurface = Object.keys(surf).length > 0;
        if (!roots.has(element) && !hasLayout && !hasSurface) return children;
        if (children.length === 0 && !hasSurface) return [];

        count++;
        const node = {
            type: 'box',
            tag,
            box: box(r),
            ...surf,
            padding: padding(cs),
        };
        if (hasLayout || roots.has(element)) {
            node.layout = {
                display: cs.display,
                ...(cs.display.includes('flex')
                    ? {
                          direction: cs.flexDirection,
                          wrap: cs.flexWrap === 'nowrap' ? undefined : true,
                      }
                    : {}),
                ...(cs.display.includes('grid')
                    ? {
                          columns: cs.gridTemplateColumns
                              .split(' ')
                              .filter(Boolean).length,
                          template: cs.gridTemplateColumns.slice(0, 120),
                      }
                    : {}),
                gap:
                    cs.gap === 'normal'
                        ? 0
                        : cs.gap.split(' ').map(px).join(' '),
                justify: cs.justifyContent,
                align: cs.alignItems,
            };
        }
        // Columns as seen on screen (children whose tops line up), which
        // also covers floats and absolute layouts.
        const rows = [];
        for (const child of children) {
            const row = rows.find(
                (item) => Math.abs(item.y - child.box.y) < 12,
            );
            if (row) row.n++;
            else rows.push({ y: child.box.y, n: 1 });
        }
        node.visualColumns = Math.max(1, ...rows.map((row) => row.n));
        node.children = children;
        return [node];
    };

    // ── e. Result ──
    const tree =
        parts.length === 1
            ? walk(root)[0] || null
            : {
                  type: 'box',
                  tag: 'group',
                  box: {
                      x: 0,
                      y: 0,
                      w: Math.round(R.width),
                      h: Math.round(R.height),
                  },
                  parts: parts.length,
                  visualColumns: 1,
                  children: parts.flatMap(walk),
              };

    return {
        size: { width: Math.round(R.width), height: Math.round(R.height) },
        // Where the section's top-left corner is on the page (CSS px), so
        // a text box can be found on the master (spec 006 specimens).
        origin: {
            x: Math.round(R.left + window.scrollX),
            y: Math.round(R.top + window.scrollY),
        },
        background: backgroundOf(root),
        tree,
        stats: { nodes: count, truncated: count >= O.maxNodes },
    };
}
