/**
 * layout.mjs
 *
 * Turns the tree read by structure.mjs into what an agent needs to rebuild
 * a section in its own stack: the tree itself, the design values grouped
 * with how often each is used, and the words by role.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. tidyTree()       - fold stacked copies of the same text into one
 * 2. tallyTokens()    - fonts, sizes, colours, radii... most used first
 * 3. pickCopy()       - eyebrow, badge, headline (+ inline chips),
 *                        subhead, body, CTAs, icon links
 * 4. structuredData() - the extra keys for a section's structured_data
 * ---------------------------------------------------------
 *
 * All pure: no browser, so every rule is tested in layout.test.mjs.
 * Used by: station/lib/sections.mjs (buildSections)
 */

// ──────────────────────────────────────────────
// 1. tidyTree()
// ──────────────────────────────────────────────
// Some sites stack two copies of a heading for a colour effect. The copy
// at the same spot is dropped and the first one records the layers.
export function tidyTree(node) {
    if (!node?.children) return node;
    const kept = [];
    for (const child of node.children) {
        const twin =
            child.text &&
            kept.find(
                (other) =>
                    other.text === child.text &&
                    Math.abs(other.box.x - child.box.x) < 4 &&
                    Math.abs(other.box.y - child.box.y) < 4,
            );
        if (twin) {
            twin.layers = (twin.layers ?? 1) + 1;
            twin.layerColors = [
                ...(twin.layerColors ?? [twin.style?.color]),
                child.style?.color,
            ];
            continue;
        }
        kept.push(child);
    }
    node.children = kept;
    kept.forEach(tidyTree);
    return node;
}

// ──────────────────────────────────────────────
// 2. tallyTokens()
// ──────────────────────────────────────────────
// Every value in use, most used first ({ value, uses }), so an agent can
// map them onto its own scale. Zero and empty values are not tokens.
export const TOKEN_LIMIT = 8;

export function tallyTokens(tree) {
    const groups = {
        fonts: new Map(),
        sizes: new Map(),
        weights: new Map(),
        textColors: new Map(),
        surfaces: new Map(),
        radii: new Map(),
        shadows: new Map(),
        gaps: new Map(),
        paddings: new Map(),
    };
    const add = (group, value) => {
        if (
            value === undefined ||
            value === null ||
            value === '' ||
            value === 0
        )
            return;
        group.set(value, (group.get(value) ?? 0) + 1);
    };
    const visit = (node) => {
        const style = node.style;
        if (style) {
            add(groups.fonts, style.font);
            add(groups.sizes, style.size);
            add(groups.weights, style.weight);
            add(groups.textColors, style.color);
            add(groups.surfaces, style.background);
            add(groups.radii, style.radius);
            if (style.padding) add(groups.paddings, style.padding.join(' '));
        }
        add(groups.surfaces, node.background);
        add(groups.radii, node.radius);
        add(groups.shadows, node.shadow);
        if (node.layout) add(groups.gaps, node.layout.gap);
        if (node.padding) add(groups.paddings, node.padding.join(' '));
        (node.children ?? []).forEach(visit);
    };
    if (tree) visit(tree);

    return Object.fromEntries(
        Object.entries(groups).map(([name, group]) => [
            name,
            [...group.entries()]
                .sort((a, b) => b[1] - a[1])
                .slice(0, TOKEN_LIMIT)
                .map(([value, uses]) => ({ value, uses })),
        ]),
    );
}

// ──────────────────────────────────────────────
// 3. pickCopy()
// ──────────────────────────────────────────────
// Reading order is top to bottom, then left to right. The headline is the
// first h1, else the first h2, else the biggest text. The eyebrow is the
// smaller text just above it; the subhead the first real sentence below.
// A button above the headline is a badge ("NEW ..."), not a call to
// action. A CTA is "filled" when its background is solid (alpha byte 0x80
// or up) and differs from the section's own background: a white button on
// a white section reads as outlined. Icon-only links are listed by name.
export function pickCopy(tree, sectionBackground = null) {
    const flat = [];
    const collect = (node) => {
        flat.push(node);
        (node.children ?? []).forEach(collect);
    };
    if (tree) collect(tree);

    const texts = flat
        .filter((node) => ['heading', 'text', 'link'].includes(node.type))
        .sort((a, b) => a.box.y - b.box.y || a.box.x - b.box.x);
    const biggest = Math.max(0, ...texts.map((node) => node.style.size));
    const headline =
        texts.find((node) => node.type === 'heading' && node.level === 1) ??
        texts.find((node) => node.type === 'heading' && node.level === 2) ??
        texts.find((node) => node.style.size === biggest);
    const below = headline
        ? texts.filter(
              (node) =>
                  node !== headline &&
                  node.box.y >= headline.box.y + headline.box.h - 4,
          )
        : texts;
    const above = headline
        ? texts.filter(
              (node) =>
                  node.box.y + node.box.h <= headline.box.y + 4 &&
                  node.style.size < headline.style.size,
          )
        : [];
    const subhead = below.find(
        (node) => node.style.size >= 16 && node.text.length > 20,
    );

    const buttons = flat.filter((node) => node.type === 'button');
    const isBadge = (button) =>
        Boolean(headline) && button.box.y + button.box.h <= headline.box.y + 4;
    const badge = buttons.find(isBadge);
    const sameColour = (a, b) =>
        Boolean(a && b) &&
        a.slice(0, 7).toLowerCase() === b.slice(0, 7).toLowerCase();
    const isFilled = (button) =>
        Boolean(
            button.style.background &&
            !/^#.{6}[0-7]/.test(button.style.background) &&
            !sameColour(button.style.background, sectionBackground),
        );
    const iconLinks = flat
        .filter((node) => node.type === 'icon-link')
        .slice(0, 12)
        .map((link) => ({ label: link.label, href: link.href }));

    return {
        eyebrow: above.at(-1)?.text,
        badge: badge ? { text: badge.text, href: badge.href } : undefined,
        headline: headline?.text,
        // Photos and widgets set inside the headline, in reading order.
        headlineInline: headline?.inline?.length
            ? headline.inline.map((chip) => ({
                  media: chip.media,
                  text: chip.text,
                  after: chip.after ?? null,
              }))
            : undefined,
        subhead: subhead?.text,
        body: below
            .filter((node) => node !== subhead && node.text.length > 40)
            .slice(0, 6)
            .map((node) => node.text),
        ctas: buttons
            .filter((button) => !isBadge(button))
            .slice(0, 6)
            .map((button) => ({
                text: button.text,
                href: button.href,
                filled: isFilled(button),
            })),
        iconLinks: iconLinks.length ? iconLinks : undefined,
    };
}

// ──────────────────────────────────────────────
// 4. structuredData()
// ──────────────────────────────────────────────
// The keys added to a section's structured_data. The station's own keys
// (copy.headings, copy.buttons, counts) are kept by buildSections; these
// only add to them. JSON.stringify later drops the undefined fields.
export function structuredData(structure) {
    if (!structure || structure.error || !structure.tree) return null;
    const tree = tidyTree(structure.tree);
    return {
        copy: pickCopy(tree, structure.background?.color ?? null),
        layout: {
            size: structure.size,
            ...(structure.origin ? { origin: structure.origin } : {}),
            tree,
            truncated: structure.stats?.truncated ?? false,
        },
        tokens: tallyTokens(tree),
        background: structure.background ?? null,
    };
}
