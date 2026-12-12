/**
 * section-prompt
 *
 * Turns one section's copy payload into a prompt a person pastes into
 * Claude, ChatGPT, Cursor or v0 (the "Copy prompt" button). A raw JSON
 * file left people asking what to type next (Philippe, 2026-12-12), so
 * the prompt opens with the request, then gives the words, the style
 * values and a short layout outline in plain lines an AI reads easily.
 *
 * Tested on the Cal.com hero (2026-12-12): the screenshot carries most of
 * the look, so the prompt asks the AI to follow it first and to use the
 * numbers here for exact sizes, colours and words.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types            - the parts of structured_data the prompt reads
 * 2. buildSectionPrompt() - the whole prompt
 * 3. contentLines()   - badge, headline, subhead, body, buttons, icons
 * 4. styleLines()     - background, fonts, sizes, colours, radii, gaps
 * 5. layoutLines()    - an indented outline of the layout tree
 * 6. Helpers          - list formatting, quoting, number lists
 * ---------------------------------------------------------
 *
 * Data source: CopyPayload.section.structured_data, written by
 * station/lib/layout.mjs (copy, layout, tokens, background).
 * Used by: components/public/copy-prompt-button.tsx
 */

import type { CopyPayload } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
// Loose on purpose: older captures miss keys, and the prompt must still
// read well with whatever is there.
type Token<T> = { value: T; uses: number };

// A photo or widget set between the headline words, after `after`.
type InlineChip = { media?: string; text?: string; after?: string | null };

type CtaCopy = { text?: string; href?: string; filled?: boolean };

type SectionCopy = {
    eyebrow?: string;
    badge?: { text?: string };
    headline?: string;
    headlineInline?: InlineChip[];
    subhead?: string;
    body?: string[];
    ctas?: CtaCopy[];
    iconLinks?: { label?: string }[];
};

type NodeStyle = {
    font?: string;
    size?: number;
    weight?: number;
    color?: string | null;
    align?: string;
    background?: string;
    radius?: number;
};

export type LayoutNode = {
    type: string;
    tag?: string;
    level?: number;
    text?: string;
    label?: string;
    alt?: string;
    box?: { w: number; h: number };
    style?: NodeStyle;
    background?: string;
    radius?: number;
    border?: string;
    padding?: number[];
    layout?: {
        display?: string;
        direction?: string;
        columns?: number;
        gap?: string | number;
    };
    inline?: InlineChip[];
    sampleText?: string[];
    children?: LayoutNode[];
};

type StructuredData = {
    copy?: SectionCopy;
    layout?: { size?: { width: number; height: number }; tree?: LayoutNode };
    tokens?: {
        fonts?: Token<string>[];
        sizes?: Token<number>[];
        weights?: Token<number>[];
        textColors?: Token<string>[];
        surfaces?: Token<string>[];
        radii?: Token<number>[];
        gaps?: Token<string>[];
        shadows?: Token<string>[];
    };
    background?: { color?: string | null; image?: string | null } | null;
};

// The outline stops here, so a busy section never makes a wall of text.
export const LAYOUT_LINE_LIMIT = 60;

// ──────────────────────────────────────────────
// 2. buildSectionPrompt()
// ──────────────────────────────────────────────
// screenshotUrl is the public image (with the UI Garage footer), so an AI
// tool that opens links can see it. The clean Pro download needs a login.
// Sections captured before the layout reader (no structured_data) still
// get a useful prompt: the request, the section's own fields and the
// screenshot link, and the AI works from the picture.
export function buildSectionPrompt(
    payload: CopyPayload,
    screenshotUrl: string | null = null,
): string {
    const { website, page, section } = payload;
    const data = (section.structured_data ?? null) as StructuredData | null;
    const pageName = page.type ? `${page.type.toLowerCase()} page` : 'page';
    const width = data?.layout?.size?.width ?? payload.image.width;

    const intro = [
        `Rebuild this ${section.type.toLowerCase()} section from ${website.name}'s ${pageName} as a responsive component.`,
        '',
        "I'll paste a screenshot of it next. Match the screenshot first, and use the details below for exact words, sizes and colours.",
        "Use my project's stack. If I haven't said one, use React with Tailwind CSS.",
        'Use placeholders for photos and logos, and keep it accessible (real buttons and links, alt text).',
    ];

    const blocks: string[][] = [intro];

    const content = contentLines(data?.copy, section);
    if (content.length) blocks.push(['## Content', ...content]);

    const style = styleLines(data, section.palette);
    if (style.length) blocks.push(['## Style', ...style]);

    const layout = data?.layout?.tree ? layoutLines(data.layout.tree) : [];
    if (layout.length) {
        blocks.push([
            `## Layout (desktop, ${width} px wide, sizes in px)`,
            ...layout,
        ]);
    } else if (section.layout_notes) {
        blocks.push(['## Layout', section.layout_notes]);
    }

    const source = [
        '## Source',
        `- Live page: ${page.url}`,
        `- On UI Garage: ${absoluteUrl(payload.source)}`,
    ];
    if (screenshotUrl) {
        source.push(`- Screenshot: ${absoluteUrl(screenshotUrl)}`);
    }
    blocks.push(source);
    // A full link back, so AI answers and shared prompts credit UI Garage
    // (spec 011, FR-003).
    blocks.push([`Source: UI Garage, ${absoluteUrl(payload.source)}`]);

    return blocks.map((lines) => lines.join('\n')).join('\n\n') + '\n';
}

// ──────────────────────────────────────────────
// 3. contentLines()
// ──────────────────────────────────────────────
function contentLines(
    copy: SectionCopy | undefined,
    section: CopyPayload['section'],
): string[] {
    const lines: string[] = [];

    if (copy?.badge?.text) lines.push(`- Badge: ${quote(copy.badge.text)}`);
    if (copy?.eyebrow) lines.push(`- Eyebrow: ${quote(copy.eyebrow)}`);

    const headline = copy?.headline ?? section.title;
    if (headline) lines.push(`- Headline: ${quote(headline)}`);
    for (const chip of copy?.headlineInline ?? []) {
        lines.push(`  - ${chipPlace(chip)}: ${chipName(chip)}`);
    }

    if (copy?.subhead) lines.push(`- Subhead: ${quote(copy.subhead)}`);
    for (const paragraph of copy?.body ?? []) {
        lines.push(`- Text: ${quote(paragraph)}`);
    }

    const ctas = (copy?.ctas ?? []).filter((cta) => cta.text);
    if (ctas.length) {
        lines.push(
            `- Buttons: ${ctas
                .map(
                    (cta) =>
                        `${quote(cta.text ?? '')} (${cta.filled ? 'filled' : 'outlined'})`,
                )
                .join(', ')}`,
        );
    }

    const icons = (copy?.iconLinks ?? [])
        .map((icon) => icon.label)
        .filter(Boolean);
    if (icons.length) lines.push(`- Icon links: ${icons.join(', ')}`);

    if (!copy && section.description) {
        lines.push(`- What it shows: ${section.description}`);
    }

    return lines;
}

function chipPlace(chip: InlineChip): string {
    return chip.after
        ? `Inline after ${quote(chip.after)}`
        : 'Inline at the start of the headline';
}

function chipName(chip: InlineChip): string {
    const kind =
        chip.media === 'photo'
            ? 'a small photo'
            : chip.media === 'graphic'
              ? 'a small graphic'
              : 'a small card';

    return chip.text ? `${kind} with ${quote(chip.text)}` : kind;
}

// ──────────────────────────────────────────────
// 4. styleLines()
// ──────────────────────────────────────────────
// Values are listed most used first, as the station counted them.
function styleLines(data: StructuredData | null, palette: string[]): string[] {
    const tokens = data?.tokens;
    const lines: string[] = [];

    const background = data?.background?.color;
    if (background) lines.push(`- Section background: ${background}`);

    const fonts = values(tokens?.fonts);
    if (fonts.length) {
        lines.push(
            `- Font: ${fonts.join(', ')} (use the closest font I have if it is not available)`,
        );
    }
    const sizes = values(tokens?.sizes);
    if (sizes.length) {
        const sorted = [...sizes].sort((a, b) => b - a);
        lines.push(`- Text sizes: ${sorted.join(', ')}`);
    }
    const weights = values(tokens?.weights);
    if (weights.length) lines.push(`- Weights: ${weights.join(', ')}`);

    const textColors = values(tokens?.textColors);
    if (textColors.length)
        lines.push(`- Text colours: ${textColors.join(', ')}`);
    const surfaces = values(tokens?.surfaces);
    if (surfaces.length) lines.push(`- Fills: ${surfaces.join(', ')}`);
    if (!tokens && palette.length)
        lines.push(`- Colours: ${palette.join(', ')}`);

    const radii = values(tokens?.radii);
    if (radii.length) lines.push(`- Corner radius: ${radii.join(', ')}`);
    const gaps = values(tokens?.gaps);
    if (gaps.length) lines.push(`- Gaps: ${gaps.join(', ')}`);
    const shadows = values(tokens?.shadows);
    if (shadows.length) lines.push(`- Shadows: ${shadows.join('; ')}`);

    return lines;
}

// ──────────────────────────────────────────────
// 5. layoutLines()
// ──────────────────────────────────────────────
// One line per node, indented by depth. Containers say how they lay out
// their children; leaves say what they show and how big they are.
export function layoutLines(tree: LayoutNode): string[] {
    const lines: string[] = [];
    const visit = (node: LayoutNode, depth: number) => {
        if (lines.length >= LAYOUT_LINE_LIMIT) return;
        lines.push(`${'  '.repeat(depth)}- ${describeNode(node)}`);
        for (const child of node.children ?? []) visit(child, depth + 1);
    };
    visit(tree, 0);

    if (lines.length >= LAYOUT_LINE_LIMIT) {
        lines.push('- (more inside, see the screenshot)');
    }

    return lines;
}

function describeNode(node: LayoutNode): string {
    const size = node.box ? `${node.box.w}x${node.box.h}` : '';
    const style = node.style ?? {};
    const textLook = [
        style.size && style.weight ? `${style.size}/${style.weight}` : '',
        style.color ?? '',
        style.align && style.align !== 'start' && style.align !== 'left'
            ? style.align
            : '',
    ]
        .filter(Boolean)
        .join(' ');

    switch (node.type) {
        case 'heading': {
            const chips = (node.inline ?? []).map(chipName);
            const inline = chips.length
                ? `, with ${chips.join(' and ')} inline`
                : '';

            return `h${node.level ?? 2} ${quote(node.text ?? '')} ${textLook}${inline}`;
        }
        case 'text':
        case 'link':
            return `${node.type} ${quote(node.text ?? '')} ${textLook}`;
        case 'button': {
            const fill = style.background ? ` on ${style.background}` : '';
            const radius = style.radius ? `, radius ${style.radius}` : '';

            return `button ${quote(node.text ?? '')} ${textLook}${fill}${radius}, ${size}`;
        }
        case 'icon-link':
            return `icon link ${quote(node.label ?? '')}, ${size}`;
        case 'illustration': {
            const sample = (node.sampleText ?? []).slice(0, 4).map(quote);

            return `illustration ${size} (a product mock-up${sample.length ? ` showing ${sample.join(', ')}` : ''})`;
        }
        case 'box':
            return describeBox(node, size);
        default:
            // image, icon, graphic, video, canvas, iframe
            return `${node.type} ${size}${node.alt ? ` ${quote(node.alt)}` : ''}`;
    }
}

function describeBox(node: LayoutNode, size: string): string {
    const parts = [`${node.tag ?? 'box'} ${size}`];
    const layout = node.layout;
    if (layout?.display?.includes('grid')) {
        parts.push(`grid ${layout.columns ?? ''} columns`.replace('  ', ' '));
    } else if (layout?.display?.includes('flex')) {
        parts.push(layout.direction === 'column' ? 'stack' : 'row');
    }
    if (layout?.gap && layout.gap !== '0') parts.push(`gap ${layout.gap}`);
    if (node.background) parts.push(`fill ${node.background}`);
    if (node.border) parts.push(`border ${node.border}`);
    if (node.radius) parts.push(`radius ${node.radius}`);
    if (node.padding?.some(Boolean)) {
        parts.push(`padding ${node.padding.join(' ')}`);
    }

    return parts.join(', ');
}

// ──────────────────────────────────────────────
// 6. Helpers
// ──────────────────────────────────────────────
function values<T>(tokens: Token<T>[] | undefined): T[] {
    return (tokens ?? []).map((token) => token.value);
}

function quote(text: string): string {
    return `"${text.replace(/"/g, "'")}"`;
}

// The screenshot link has to work outside UI Garage, so a path becomes a
// full address.
function absoluteUrl(url: string): string {
    if (typeof window === 'undefined') return url;

    return new URL(url, window.location.origin).toString();
}
