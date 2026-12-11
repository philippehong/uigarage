/**
 * text
 *
 * The words a section shows, for text search on the site (spec 006,
 * research R9). The browser part reads them on the page (measure.mjs);
 * this file tidies them into one string the server can index.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. MAX_TEXT      - the cap, matched by the server's validation
 * 2. sectionText() - join, collapse spaces, drop repeats, cap
 * 3. joinText()    - two section texts as one (merged sections)
 * ---------------------------------------------------------
 *
 * Used by: station/lib/sections.mjs
 * Tests: station/lib/text.test.mjs
 * Server side: App\Http\Requests\Station\PageResultRequest (max 5,000)
 */

// ──────────────────────────────────────────────
// 1. MAX_TEXT
// ──────────────────────────────────────────────
// 5,000 characters holds the copy of even a long pricing table. Footers
// with hundreds of links are cut there, which costs nothing in search.
export const MAX_TEXT = 5000;

// ──────────────────────────────────────────────
// 2. sectionText()
// ──────────────────────────────────────────────
// `parts` are the visible text, image alt texts and labels of buttons
// that only show an icon. A label often repeats words already in the
// text (a "Log in" button with aria-label "Log in"), so a part that is
// already in the text is not added twice.
export function sectionText(parts) {
    let text = '';

    for (const part of parts ?? []) {
        const clean = String(part ?? '')
            .replace(/\s+/g, ' ')
            .trim();
        if (clean === '' || text.toLowerCase().includes(clean.toLowerCase())) {
            continue;
        }
        text = text === '' ? clean : `${text} ${clean}`;
        if (text.length >= MAX_TEXT) {
            break;
        }
    }

    return cut(text);
}

// ──────────────────────────────────────────────
// 3. joinText()
// ──────────────────────────────────────────────
// Used when two sections of the same type become one.
export function joinText(first, second) {
    return sectionText([first, second]);
}

// Cuts at the last space before the cap, so no word is left half.
function cut(text) {
    if (text.length <= MAX_TEXT) {
        return text;
    }
    const slice = text.slice(0, MAX_TEXT);
    const space = slice.lastIndexOf(' ');
    return space > MAX_TEXT * 0.8 ? slice.slice(0, space) : slice;
}
