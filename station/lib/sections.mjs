/**
 * sections
 *
 * Turns the blocks measured in the browser into the "sections" list the
 * station API expects: a section type guess, boxes per device that always
 * fit inside the master image, colours and structured data for Copy prompt.
 *
 * This is the "heuristic" tagger: rules on the DOM, no AI. Every guess
 * that is not certain is listed in uncertain_fields, so the review queue
 * shows the editor what to check first.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. classifyBlock()  - section type slug from measured block features
 * 2. clampBox()       - full-width CSS px box that fits the master, or null
 * 3. colorsFor()      - background bucket, accent bucket and tone
 * 4. mergeIntroBlocks() - join heading-only and tiny strips to a neighbour
 *    blockKey()       - one id per (merged) block, for structures
 *    isTitleOnly()    - a heading or eyebrow with nothing else
 *    isFilterBar()    - a row of tabs or filter chips, joins what it sorts
 *    tidyBlocks()     - after mergeIntroBlocks(): taller title-only
 *                       blocks and empty spacers join a neighbour, so
 *                       no section is only a small title
 *    dropWrappers()   - a block that only wraps 2+ other blocks is not
 *                       a section: it is removed
 *    groupBlocks()    - wrappers out, intro merge, lesson skips, tidy:
 *                       the blocks each section is made of
 *    titleOnlyLeft()  - final check: title-only groups left (0 normally)
 * 5. buildSections()  - the final list for POST /pages/{page}/result,
 *                      with the lessons learned from review applied
 * 5b. mergeSameType() - join neighbours of the same type into one section
 * 6. headingKey()     - normalised heading, shared with the server
 * ---------------------------------------------------------
 *
 * Used by: station/capture.mjs (features come from station/lib/measure.mjs)
 * Tests: station/lib/sections.test.mjs
 * Contract: specs/001-first-real-slice/contracts/station-api.md
 */

import { hueBucket, parseCssColor, toneOf } from './colors.mjs';
import { structuredData } from './layout.mjs';
import { joinText, sectionText } from './text.mjs';

export const MAX_SECTIONS = 60;

// ──────────────────────────────────────────────
// 1. classifyBlock()
// ──────────────────────────────────────────────
// Rules run from most to least specific, and the first match wins. Only
// landmarks (<header>, <footer>) are trusted enough to be "certain".
// Every slug returned here must exist in section_types (TaxonomySeeder).
// A plan price is a price per period ("$20/mo", "per user per month").
// A bare amount is not enough: product mockups and stats show amounts too.
const PLAN_PRICE_PATTERN =
    /(?:\/\s?(?:mo|month|yr|year|user|seat)\b)|(?:per (?:month|year|user|seat))|(?:billed (?:monthly|annually|yearly))/gi;
const STAT_PATTERN = /\b\d[\d,.]*\s?(?:%|\+|k\b|m\b|b\b|x\b|million|billion)/gi;

function countMatches(text, pattern) {
    return (String(text).match(pattern) ?? []).length;
}

export function classifyBlock(block) {
    const heading = (block.headings[0] ?? '').toLowerCase();
    const text = String(block.text ?? '').toLowerCase();
    const isLandmarkHeader = block.tag === 'header' || block.role === 'banner';
    const isLandmarkFooter =
        block.tag === 'footer' || block.role === 'contentinfo';

    if (isLandmarkHeader && block.isFirst)
        return { type: 'navbar', certain: true };
    if (isLandmarkFooter) return { type: 'footer', certain: true };
    if (
        block.isFirst &&
        block.top < 10 &&
        block.height <= 160 &&
        block.links >= 3
    )
        return { type: 'navbar', certain: false };
    if (block.isLast && block.links >= 8)
        return { type: 'footer', certain: false };
    if (block.isFirstContent) return { type: 'hero', certain: false };

    if (
        countMatches(text, PLAN_PRICE_PATTERN) >= 2 ||
        /\bpricing\b|\b(?:choose|compare) (?:a |your )?plans?\b/.test(heading)
    ) {
        return { type: 'pricing-table', certain: false };
    }
    if (block.details >= 3 || /faq|frequently asked|questions/.test(heading)) {
        return { type: 'faq', certain: false };
    }
    if (block.emailInputs >= 1 && block.inputs <= 3)
        return { type: 'newsletter-signup', certain: false };
    if (block.inputs >= 3) return { type: 'contact-form', certain: false };
    if (
        block.quotes >= 1 ||
        /testimonial|customers say|loved by|what .{0,30} say/.test(heading)
    ) {
        return { type: 'testimonials', certain: false };
    }
    if (
        block.images >= 5 &&
        block.headings.length <= 1 &&
        block.textLength < 300
    )
        return { type: 'logo-cloud', certain: false };
    if (
        /trusted by|used by|backed by|our customers/.test(heading) &&
        block.images >= 3
    ) {
        return { type: 'logo-cloud', certain: false };
    }
    if (countMatches(text, STAT_PATTERN) >= 3 && block.textLength < 700)
        return { type: 'stats-and-metrics', certain: false };
    if (/integrat/.test(heading))
        return { type: 'integrations', certain: false };
    if (/how it works|in \d+ (?:simple )?steps/.test(heading))
        return { type: 'how-it-works', certain: false };
    if (block.videos >= 1 && block.textLength < 400)
        return { type: 'video', certain: false };
    if (block.isBeforeFooter && block.buttons >= 1 && block.textLength < 600)
        return { type: 'cta-banner', certain: false };
    if (block.headings.length >= 4)
        return { type: 'features-grid', certain: false };

    return { type: 'feature-highlight', certain: false };
}

// ──────────────────────────────────────────────
// 2. clampBox()
// ──────────────────────────────────────────────
// Rule: every section spans the full page width (x 0, the device's CSS
// width). Only top and height come from the block, so sections in a
// centered container are as wide as full-bleed ones. The server applies
// the same rule (App\Support\SectionBoxes).
// The server refuses a box that leaves the master (y + height > master
// height / density). Pages can be cut at the height limit, so boxes are
// trimmed, and a box that starts below the cut, or ends up thinner than
// 24 px, is dropped. So is a block that lies wholly beside the page (an
// off-screen carousel slide): widened, it would become a full-width
// section over content that is really something else.
const MIN_BOX_HEIGHT = 24;

export function clampBox(rect, cssWidth, pageHeight) {
    const y = Math.max(0, Math.floor(rect.y));
    const isBesideThePage = rect.x >= cssWidth || rect.x + rect.width <= 0;

    if (isBesideThePage || y >= pageHeight) {
        return null;
    }

    const height = Math.min(
        Math.ceil(rect.y + rect.height) - y,
        pageHeight - y,
    );

    if (height < MIN_BOX_HEIGHT) {
        return null;
    }

    return { x: 0, y, width: cssWidth, height };
}

// ──────────────────────────────────────────────
// 3. colorsFor()
// ──────────────────────────────────────────────
// Background is the block's own painted colour (the browser code already
// walked up to the first non-transparent one). Accent is the first
// button colour that differs from the background.
export function colorsFor(block) {
    const background = parseCssColor(block.background);
    if (!background || background.a < 0.5) {
        return { colors: null, palette: [] };
    }

    const backgroundBucket = hueBucket(background);
    const accent = (block.accents ?? [])
        .map(parseCssColor)
        .find(
            (color) =>
                color &&
                color.a >= 0.5 &&
                hueBucket(color) !== backgroundBucket,
        );

    return {
        colors: {
            background: backgroundBucket,
            accent: accent ? hueBucket(accent) : null,
            tones: [toneOf(background)],
        },
        palette: [],
    };
}

// ──────────────────────────────────────────────
// 4. mergeIntroBlocks()
// ──────────────────────────────────────────────
// Many sites put a section's heading in its own short wrapper above the
// content ("Powering businesses of all sizes." then the cards). Alone it
// would be a useless 70 px section, so a short block with no images is
// joined to the block below it. Boxes are joined per device.
// Any block under 120 px is joined too, even with a search box or tabs
// ("Explore pricing for all products" plus a filter). Never into the
// footer: a tiny block right above it joins the block above instead.
const INTRO_MAX_HEIGHT = 200;
// Below this height a block is never a section of its own, whatever it
// holds: a title with a small search box or tab bar is still just the
// heading of the content around it.
const TINY_MAX_HEIGHT = 120;

function unionRect(a, b) {
    const x = Math.min(a.x, b.x);
    const y = Math.min(a.y, b.y);
    return {
        x,
        y,
        width: Math.max(a.x + a.width, b.x + b.width) - x,
        height: Math.max(a.y + a.height, b.y + b.height) - y,
    };
}

// `upper` sits above `lower` on the page; the result covers both.
// `keep` names the block whose identity wins (tag, path, background and
// lesson key): the lower one by default, as a title belongs to the
// content under it; the upper one when a spacer joins the block above.
function joinBlocks(upper, lower, keep = 'lower') {
    const boxes = { ...upper.boxes };
    for (const [device, rect] of Object.entries(lower.boxes)) {
        boxes[device] = boxes[device] ? unionRect(boxes[device], rect) : rect;
    }

    return {
        ...(keep === 'upper' ? upper : lower),
        isFirst: upper.isFirst,
        isLast: lower.isLast,
        videos: (upper.videos ?? 0) + (lower.videos ?? 0),
        top: upper.top,
        height: lower.top + lower.height - upper.top,
        boxes,
        headings: [...upper.headings, ...lower.headings],
        buttonLabels: [...upper.buttonLabels, ...lower.buttonLabels],
        buttons: upper.buttons + lower.buttons,
        links: upper.links + lower.links,
        images: upper.images + lower.images,
        inputs: upper.inputs + lower.inputs,
        text: `${upper.text} ${lower.text}`,
        textLength: upper.textLength + lower.textLength + 1,
        searchParts: [
            ...(upper.searchParts ?? [upper.text]),
            ...(lower.searchParts ?? [lower.text]),
        ],
        // Every element the joined block came from, in page order, so
        // the structure reader can walk all of them as one section.
        paths: [
            ...(upper.paths ?? [upper.path]),
            ...(lower.paths ?? [lower.path]),
        ],
    };
}

export function mergeIntroBlocks(blocks) {
    const merged = [];

    for (let index = 0; index < blocks.length; index++) {
        const block = blocks[index];
        const next = blocks[index + 1];
        const isLandmark = ['header', 'footer', 'nav'].includes(block.tag);
        const isTiny =
            !block.isFirst && !isLandmark && block.height < TINY_MAX_HEIGHT;
        const nextIsLandmark =
            next && ['header', 'footer', 'nav'].includes(next.tag);
        const isIntro =
            !block.isFirst &&
            !isLandmark &&
            next &&
            !nextIsLandmark &&
            ((block.height < INTRO_MAX_HEIGHT &&
                block.images === 0 &&
                block.inputs === 0) ||
                isTiny);

        // A tiny block with no content block after it (last, or right
        // above the footer) joins the block above it instead.
        const previous = merged[merged.length - 1];
        if (
            !isIntro &&
            isTiny &&
            previous &&
            !['header', 'footer', 'nav'].includes(previous.tag)
        ) {
            merged[merged.length - 1] = joinBlocks(previous, block, 'upper');
            continue;
        }

        if (!isIntro) {
            merged.push(block);
            continue;
        }

        // The joined block replaces `next`, so the loop handles it next.
        blocks[index + 1] = joinBlocks(block, next);
    }

    return merged;
}

// The same id whether a block was merged or not: capture.mjs keys the
// structure it reads with it, and buildSections() looks it up the same way.
export function blockKey(block) {
    return (block.paths ?? [block.path]).join(' + ');
}

// ──────────────────────────────────────────────
// 4b. tidyBlocks()
// ──────────────────────────────────────────────
// Editors reject a section that is "just a small title".
// mergeIntroBlocks() already joins every block under 120 px, and those
// under 200 px with no pictures or form fields. These rules, from the
// Mac mini prototype, catch what is left: a title with a line of text up
// to about half a screen, and empty spacers. They run after it. All sizes are desktop CSS px: blocks are measured
// on the 1440 x 900 desktop view.
//   titleMaxPx   a title block is under about half a screen (0.45 x 900)
//   titleMaxText a title block has little text (a heading, one line)
//   eyebrowMaxText  a block with no heading but this little text is an
//                eyebrow label ("COMPANIES USING GITHUB")
//   titleMaxButtons  a title row may carry a button or two ("Contact
//                sales"); more is a toolbar or a menu, not a title
//   spacerMaxPx  an empty block under half a screen is a spacer
export const TIDY = {
    titleMaxButtons: 2,
    titleMaxPx: 405,
    titleMaxText: 320,
    eyebrowMaxText: 80,
    spacerMaxPx: 450,
    filterBarMaxPx: 120,
    filterBarMaxText: 160,
};

const isLandmarkBlock = (block) =>
    ['header', 'footer', 'nav'].includes(block.tag) ||
    block.role === 'contentinfo';
const isFooterBlock = (block) =>
    block.tag === 'footer' || block.role === 'contentinfo';
const hasMedia = (block) => block.images > 0 || (block.videos ?? 0) > 0;

// One heading (or a short eyebrow label) and little else: no pictures,
// video or form fields, at most two buttons, little text, and short.
// Landmarks and the first block (the navbar or hero) never count.
export function isTitleOnly(block) {
    // Two or more headings are a title with items under it ("More ways to
    // get started" then "Custom pricing"): a small section, not a title.
    if (block.headings.length > 1) return false;
    const hasHeading = block.headings.length === 1;
    const isEyebrow =
        !hasHeading &&
        block.textLength > 0 &&
        block.textLength <= TIDY.eyebrowMaxText;
    return (
        !block.isFirst &&
        !isLandmarkBlock(block) &&
        (hasHeading || isEyebrow) &&
        block.height < TIDY.titleMaxPx &&
        block.textLength < TIDY.titleMaxText &&
        !hasMedia(block) &&
        block.buttons <= TIDY.titleMaxButtons &&
        block.inputs === 0
    );
}

// A row of short tabs or filter chips with no heading ("All, Corporate,
// Engineering, Product" above a blog list). It only sorts the content
// under it, so it joins that content like a title does. Many buttons, so
// isTitleOnly() would not take it.
export function isFilterBar(block) {
    const items = block.buttons + block.links;
    return (
        !block.isFirst &&
        !isLandmarkBlock(block) &&
        block.headings.length === 0 &&
        items >= 2 &&
        block.height <= TIDY.filterBarMaxPx &&
        block.textLength > 0 &&
        block.textLength <= TIDY.filterBarMaxText &&
        !hasMedia(block) &&
        block.inputs <= 1
    );
}

// No words and no pictures: an empty slider track or a spacer div.
function isSpacer(block) {
    return (
        !block.isFirst &&
        !isLandmarkBlock(block) &&
        block.textLength < 3 &&
        !hasMedia(block) &&
        block.inputs === 0 &&
        block.height < TIDY.spacerMaxPx
    );
}

export function tidyBlocks(input) {
    // Joined blocks replace their neighbour in the working copy, so the
    // caller's array is left as it was.
    const list = [...input];

    // A title-only block joins the content below it, or the block above
    // when the next one is the footer or there is none. Two titles in a
    // row join each other first, then the joined block is checked again
    // when the loop reaches it. Spacers join the block above.
    const tidy = [];
    for (let index = 0; index < list.length; index++) {
        const block = list[index];
        const prev = tidy[tidy.length - 1];
        const next = list[index + 1];
        // A title with buttons right above the footer is a closing call
        // to action ("Ready to start? [Sign up]"), a section of its own.
        const isClosingCta = block.buttons > 0 && next && isFooterBlock(next);
        // Two titles joined still make a title (two headings, nothing
        // else), so the pair carries on down to the content.
        const isTitle =
            isTitleOnly(block) ||
            isFilterBar(block) ||
            block.isTitlePair === true;
        if (isTitle && !isClosingCta) {
            if (next && !isFooterBlock(next)) {
                list[index + 1] = {
                    ...joinBlocks(block, next, 'lower'),
                    isTitlePair: isTitleOnly(next),
                };
                continue;
            }
            if (prev) {
                tidy[tidy.length - 1] = joinBlocks(prev, block, 'upper');
                continue;
            }
        } else if (prev && isSpacer(block)) {
            tidy[tidy.length - 1] = joinBlocks(prev, block, 'upper');
            continue;
        }
        tidy.push(block);
    }

    return tidy;
}

// ──────────────────────────────────────────────
// 4c. groupBlocks()
// ──────────────────────────────────────────────
// The measured blocks grouped into sections: intro merge, lesson skips,
// then tidyBlocks(). buildSections() and capture.mjs (readStructures)
// both use it, so a structure is read for exactly the blocks a section
// is made of. Inputs are copied, never changed.
//
// Lessons are matched on each block's first heading after the intro
// merge, as before. The key is fixed here so the title merge (which puts
// a title's heading first) does not change which block a lesson applies
// to. Skipped blocks are removed before tidying, so their neighbours can
// still join each other.
export function groupBlocks(blocks, lessons = {}) {
    const skip = new Set(lessons.skip_headings ?? []);
    const kept = mergeIntroBlocks(
        dropWrappers(
            blocks.map((block) => ({ ...block, boxes: { ...block.boxes } })),
        ),
    )
        .map((block) => ({
            ...block,
            lessonKey: headingKey(block.headings[0]),
        }))
        .filter(
            (block) => !(block.lessonKey !== '' && skip.has(block.lessonKey)),
        );

    // Again after tidying: a join can make a block that spans others.
    return dropWrappers(tidyBlocks(kept));
}

// ──────────────────────────────────────────────
// 4d. dropWrappers()
// ──────────────────────────────────────────────
// Some pages put a long run of sections inside one wrapper element, and
// both the wrapper and the sections in it come out as blocks. Stripe
// Enterprise: one "feature highlight" from under the hero to the bottom,
// footer included, holding 6 real sections. The wrapper is the same
// pixels twice, so it is dropped and the blocks inside are kept.
//
// A block is a wrapper when at least 2 other blocks sit fully inside it
// (on desktop) and together cover most of its height. A hero with a
// navbar laid over its top holds only 1 block, so it stays.
export const WRAPPER = {
    minInside: 2,
    minCover: 0.8,
    // Rounding: a block may stick out this much and still be inside.
    slackPx: 4,
};

const desktopBox = (block) => block.boxes?.desktop ?? block.rect ?? null;

export function dropWrappers(blocks) {
    return blocks.filter((outer) => {
        const o = desktopBox(outer);
        if (!o || o.height <= 0) return true;

        const inside = blocks
            .filter((inner) => inner !== outer)
            .map(desktopBox)
            .filter(
                (i) =>
                    i &&
                    i.height < o.height &&
                    i.y >= o.y - WRAPPER.slackPx &&
                    i.y + i.height <= o.y + o.height + WRAPPER.slackPx,
            )
            .sort((a, b) => a.y - b.y);
        if (inside.length < WRAPPER.minInside) return true;

        // Height covered by the blocks inside, overlaps counted once.
        let covered = 0;
        let reached = o.y;
        for (const i of inside) {
            const top = Math.max(i.y, reached);
            const bottom = Math.min(i.y + i.height, o.y + o.height);
            if (bottom > top) covered += bottom - top;
            reached = Math.max(reached, bottom);
        }

        return covered / o.height < WRAPPER.minCover;
    });
}

// The final check: how many title-only groups are left after grouping.
// Only a closing call to action above the footer, or a page that is just
// a title, may keep one; capture.mjs logs the number for every page.
export function titleOnlyLeft(blocks, lessons = {}) {
    const groups = groupBlocks(blocks, lessons);
    return groups.filter((group, index) => {
        const next = groups[index + 1];
        const isClosingCta = group.buttons > 0 && next && isFooterBlock(next);
        return isTitleOnly(group) && !isClosingCta;
    }).length;
}

// ──────────────────────────────────────────────
// 5. buildSections()
// ──────────────────────────────────────────────
// `blocks` are the desktop blocks in page order. Each carries `boxes`,
// the rects measured on every device where the same element was visible.
// `sizes` holds the CSS width and captured height of each device master.
// `lessons` come from the server (App\Services\Station\CaptureLessons):
// headings editors rejected are skipped, and headings whose type an
// editor corrected get that type. Both stay marked uncertain, so an
// editor still checks them.
// `structures` (optional) maps blockKey() to what structure.mjs read on
// desktop; it adds layout, tokens and richer copy to structured_data.
export function buildSections(blocks, sizes, lessons = {}, structures = {}) {
    const learnedTypes = lessons.type_by_heading ?? {};
    const sections = [];
    let hasContent = false;

    for (const block of groupBlocks(blocks, lessons)) {
        const boxes = {};
        for (const [device, rect] of Object.entries(block.boxes)) {
            const size = sizes[device];
            const box = size
                ? clampBox(rect, size.cssWidth, size.height)
                : null;
            if (box) {
                boxes[device] = box;
            }
        }

        // Desktop is the reference view; a block that does not fit there
        // (below the height cut) is left out entirely.
        if (!boxes.desktop) {
            continue;
        }

        const key = block.lessonKey;

        // The first block that is not the navbar is taken as the hero.
        const classified = classifyBlock({
            ...block,
            isFirstContent: !hasContent,
        });
        // A landmark (real <header>/<footer>) is certain and beats a lesson.
        const learned =
            !classified.certain && key !== '' ? learnedTypes[key] : undefined;
        const type = learned ?? classified.type;
        const certain = classified.certain;
        hasContent = hasContent || type !== 'navbar';
        const { colors, palette } = colorsFor(block);
        const extra = structuredData(structures[blockKey(block)]);
        // The words on screen, for text search. Blocks from an older
        // measure step have only the short `text`.
        const words = sectionText(block.searchParts ?? [block.text]);
        // No title from the page's own heading: "GitHub Platform" only
        // fits one site. A section is named by its generic type (Hero,
        // Logo cloud), which is also the filter. The headings stay in
        // structured_data.copy for search and Copy prompt.
        const title = null;

        sections.push({
            position: sections.length + 1,
            section_type: type,
            title,
            description: null,
            layout_notes: null,
            landmark: [
                'header',
                'nav',
                'main',
                'section',
                'footer',
                'form',
                'aside',
            ].includes(block.tag)
                ? block.tag
                : 'div',
            boxes,
            styles: [],
            keywords: [],
            palette,
            ...(colors ? { colors } : {}),
            structured_data: {
                copy: {
                    headings: block.headings.slice(0, 6),
                    buttons: block.buttonLabels.slice(0, 6),
                    ...extra?.copy,
                },
                counts: {
                    links: block.links,
                    images: block.images,
                    buttons: block.buttons,
                    inputs: block.inputs,
                },
                ...(words !== '' ? { text: words } : {}),
                ...(extra
                    ? {
                          layout: extra.layout,
                          tokens: extra.tokens,
                          background: extra.background,
                      }
                    : {}),
            },
            uncertain_fields: [
                ...(certain ? [] : ['section_type']),
                'description',
                'styles',
            ],
        });

        if (sections.length === MAX_SECTIONS) {
            break;
        }
    }

    // Order: titles were joined to their content block by block above
    // (groupBlocks); same-type neighbours are joined last, on whole
    // sections. A title is never merged twice: once joined, it is part of
    // a content block and moves with it.
    return mergeSameType(sections);
}

// ──────────────────────────────────────────────
// 5b. mergeSameType()
// ──────────────────────────────────────────────
// Two sections of the same type in a row are one section split by the
// page's own wrappers (a pricing table, then more pricing cards). They
// are joined: boxes per device, copy and counts added up, positions
// renumbered. Example: Hero, Pricing table, Pricing table, Footer
// becomes Hero, Pricing table, Footer.
export function mergeSameType(sections) {
    const merged = [];

    for (const section of sections) {
        const previous = merged[merged.length - 1];
        if (!previous || previous.section_type !== section.section_type) {
            merged.push(section);
            continue;
        }

        // A device only one of the two was seen on keeps that one box.
        const boxes = { ...previous.boxes };
        for (const [device, box] of Object.entries(section.boxes)) {
            boxes[device] = boxes[device] ? unionRect(boxes[device], box) : box;
        }
        const copy = (key) =>
            [
                ...previous.structured_data.copy[key],
                ...section.structured_data.copy[key],
            ].slice(0, 6);
        const count = (key) =>
            previous.structured_data.counts[key] +
            section.structured_data.counts[key];

        merged[merged.length - 1] = {
            ...previous,
            boxes,
            structured_data: {
                ...previous.structured_data,
                // The first half's richer copy (headline, body) stays.
                copy: {
                    ...previous.structured_data.copy,
                    headings: copy('headings'),
                    buttons: copy('buttons'),
                },
                counts: {
                    links: count('links'),
                    images: count('images'),
                    buttons: count('buttons'),
                    inputs: count('inputs'),
                },
                ...(previous.structured_data.text ||
                section.structured_data.text
                    ? {
                          text: joinText(
                              previous.structured_data.text,
                              section.structured_data.text,
                          ),
                      }
                    : {}),
            },
            // Unsure if either half was unsure.
            uncertain_fields: [
                ...new Set([
                    ...previous.uncertain_fields,
                    ...section.uncertain_fields,
                ]),
            ],
        };
    }

    return merged.map((section, index) => ({
        ...section,
        position: index + 1,
    }));
}

// ──────────────────────────────────────────────
// 6. headingKey()
// ──────────────────────────────────────────────
// Lowercase, spaces collapsed, 120 chars. Must match
// CaptureLessons::headingKey() on the server, or lessons never match.
export function headingKey(heading) {
    return String(heading ?? '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim()
        .slice(0, 120);
}
