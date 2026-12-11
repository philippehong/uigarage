/**
 * search-api
 *
 * The data side of the global search dialog (spec 005): the token shape,
 * the query string the server reads, the two JSON calls and the /pages
 * link behind "Show N pages". No React here, so it is easy to test.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types           - tokens, suggestion rows, browse view, preview
 * 2. filterParams()  - tokens and device to URLSearchParams
 * 3. resultsHref()   - the /pages link for the picked tokens
 * 4. getJson()       - fetch with a timeout and a clear error
 * 5. fetchSuggest() / fetchPreview() - the two endpoints
 * 6. tokensFromProps() - picked filters on /pages back into tokens
 * 7. addToken() / removeToken() - list helpers
 * ---------------------------------------------------------
 *
 * Endpoints: GET /search/suggest, GET /search/preview
 * (App\Http\Controllers\PublicSite\SearchController)
 */

import { buildHref, FILTER_ORDER } from '@/lib/browse-url';
import type { LinkState } from '@/lib/browse-url';
import type {
    ActiveFilters,
    Device,
    FilterOption,
    PageCard,
} from '@/types/public';
import type { SearchType, TokenType } from './filter-icon';

// ──────────────────────────────────────────────
// 1. Types
// ──────────────────────────────────────────────
// One picked filter. `value` is the slug the URL carries; for a word
// search it is the word itself.
export type SearchToken = {
    type: TokenType;
    value: string;
    label: string;
    swatch?: string | null;
};

export type SuggestItem = {
    type: TokenType;
    value: string;
    label: string;
    sub: string | null;
    count: number;
    swatch: string | null;
};

export type SuggestGroup = {
    key: TokenType;
    title: string;
    items: SuggestItem[];
};

export type BrowseView = {
    websites: {
        slug: string;
        name: string;
        icon: string | null;
        count: number;
    }[];
    industries: FilterOption[];
    pills: { key: SearchType; title: string; items: FilterOption[] }[];
};

export type SuggestResponse = {
    groups: SuggestGroup[];
    browse: BrowseView | null;
};

export type PreviewResponse = { total: number; items: PageCard[] };

// ──────────────────────────────────────────────
// 2. filterParams()
// ──────────────────────────────────────────────
// Same names and comma lists as the /pages URL, so the server reads both
// with one BrowseFilters::fromQuery().
export function filterParams(
    tokens: SearchToken[],
    device: Device | null,
): URLSearchParams {
    const params = new URLSearchParams();

    for (const name of FILTER_ORDER) {
        const values = tokens
            .filter((token) => token.type === name)
            .map((token) => token.value);

        if (values.length > 0) {
            params.set(name, values.join(','));
        }
    }

    const word = tokens.find((token) => token.type === 'text');

    if (word) {
        params.set('q', word.value);
    }

    if (device) {
        params.set('device', device);
    }

    return params;
}

// ──────────────────────────────────────────────
// 3. resultsHref()
// ──────────────────────────────────────────────
// Built by buildHref, so one page type still lands on its clean landing
// page (/pages/pricing) and the URL matches what the filter bar makes.
export function resultsHref(
    tokens: SearchToken[],
    device: Device | null,
): string {
    const state: LinkState = { device };

    for (const name of FILTER_ORDER) {
        state[name] = tokens
            .filter((token) => token.type === name)
            .map((token) => token.value);
    }

    state.q = tokens.find((token) => token.type === 'text')?.value ?? null;

    return buildHref('pages', state);
}

// ──────────────────────────────────────────────
// 4. getJson()
// ──────────────────────────────────────────────
// The caller passes an AbortSignal so a newer keystroke cancels the older
// request. Aborts are not errors: the caller checks signal.aborted.
async function getJson<T>(url: string, signal: AbortSignal): Promise<T> {
    const response = await fetch(url, {
        signal,
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });

    if (!response.ok) {
        throw new Error(`Search returned ${response.status}`);
    }

    return (await response.json()) as T;
}

// ──────────────────────────────────────────────
// 5. fetchSuggest() / fetchPreview()
// ──────────────────────────────────────────────
// `term` is what is typed right now; `q` (in the params) is a word the
// person already turned into a filter.
export function fetchSuggest(
    tokens: SearchToken[],
    device: Device | null,
    term: string,
    scope: SearchType | null,
    signal: AbortSignal,
): Promise<SuggestResponse> {
    const params = filterParams(tokens, device);

    if (term.trim() !== '') {
        params.set('term', term.trim());
    }

    if (scope) {
        params.set('scope', scope);
    }

    return getJson<SuggestResponse>(`/search/suggest?${params}`, signal);
}

export function fetchPreview(
    tokens: SearchToken[],
    device: Device | null,
    signal: AbortSignal,
): Promise<PreviewResponse> {
    return getJson<PreviewResponse>(
        `/search/preview?${filterParams(tokens, device)}`,
        signal,
    );
}

// ──────────────────────────────────────────────
// 6. tokensFromProps()
// ──────────────────────────────────────────────
// Opening the dialog on /pages starts from what the list already shows,
// so the dialog edits the current search instead of starting over. The
// colour options carry the swatches, so picked colours keep their dot.
export function tokensFromProps(
    active: ActiveFilters | undefined,
    search: string | null | undefined,
    colors: FilterOption[] = [],
): SearchToken[] {
    const tokens: SearchToken[] = [];

    if (search) {
        tokens.push({ type: 'text', value: search, label: search });
    }

    if (!active) {
        return tokens;
    }

    for (const name of FILTER_ORDER) {
        for (const item of active[name] ?? []) {
            tokens.push({
                type: name,
                value: item.slug,
                label: item.name,
                swatch:
                    name === 'color'
                        ? (colors.find((color) => color.slug === item.slug)
                              ?.swatch ?? null)
                        : null,
            });
        }
    }

    return tokens;
}

// ──────────────────────────────────────────────
// 7. addToken() / removeToken()
// ──────────────────────────────────────────────
// Only one word search at a time: a new word replaces the old one. Any
// other value is added once.
export function addToken(
    tokens: SearchToken[],
    token: SearchToken,
): SearchToken[] {
    if (token.type === 'text') {
        return [...tokens.filter((item) => item.type !== 'text'), token];
    }

    const exists = tokens.some(
        (item) => item.type === token.type && item.value === token.value,
    );

    return exists ? tokens : [...tokens, token];
}

export function removeToken(
    tokens: SearchToken[],
    token: SearchToken,
): SearchToken[] {
    return tokens.filter(
        (item) => !(item.type === token.type && item.value === token.value),
    );
}
