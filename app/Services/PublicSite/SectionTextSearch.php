<?php

/**
 * SectionTextSearch
 *
 * Finds pages by the words in their screenshots (spec 006, US3): the
 * section text (sections.search_text), plus the page's own title, saved
 * name and meta description. Used by the /pages list, the search dialog
 * preview and its "Words in screenshots" count.
 *
 * MySQL reads the FULLTEXT index first and then checks every word with
 * LIKE, so short words and stopwords still have to be there. SQLite has
 * no FULLTEXT index, so it checks with LIKE alone. Same results, one is
 * faster.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. words()          - the search split into words
 * 2. whereSections()  - sections that hold every word
 * 3. wherePageText()  - pages whose title or meta hold every word
 * 4. firstMatches()   - per page: the first matching section + snippet
 * 5. snippet()        - a short excerpt around the first word
 * ---------------------------------------------------------
 *
 * @see App\Services\PublicSite\BrowseFilters::applySearch()
 * @see App\Http\Presenters\PageCardPresenter - adds the match to cards
 * @see App\Support\SectionText                - what search_text holds
 */

namespace App\Services\PublicSite;

use App\Models\Page;
use App\Models\Section;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SectionTextSearch
{
    // MySQL's FULLTEXT index skips words under 3 letters and common
    // English words. Those are still checked, by LIKE.
    private const MIN_INDEXED = 3;

    private const STOPWORDS = [
        'about', 'are', 'com', 'for', 'from', 'how', 'that', 'the', 'this', 'was', 'what',
        'when', 'where', 'who', 'will', 'with', 'und', 'www', 'and', 'you', 'your',
    ];

    private const MAX_WORDS = 8;

    // ──────────────────────────────────────────────
    // 1. words()
    // ──────────────────────────────────────────────
    // Letters and digits only: "pay-as-you-go" becomes four words, which
    // is how the index stores it too.
    /** @return list<string> */
    public static function words(string $search): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', Str::lower($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique($words)), 0, self::MAX_WORDS);
    }

    // ──────────────────────────────────────────────
    // 2. whereSections()
    // ──────────────────────────────────────────────
    // Every word must be in the same section, so "free trial" finds the
    // section that offers one, not a page with "free" at the top and
    // "trial" in the footer.
    /**
     * @param  Builder<Section>  $sections
     * @param  list<string>  $words
     * @return Builder<Section>
     */
    public static function whereSections(Builder $sections, array $words): Builder
    {
        $column = $sections->qualifyColumn('search_text');
        $indexed = array_values(array_filter(
            $words,
            fn (string $word) => mb_strlen($word) >= self::MIN_INDEXED && ! in_array($word, self::STOPWORDS, true),
        ));

        if ($indexed !== [] && in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            // "+word*" = must contain a word starting with these letters.
            $sections->whereFullText($column, implode(' ', array_map(fn (string $word) => "+{$word}*", $indexed)), ['mode' => 'boolean']);
        }

        foreach ($words as $word) {
            $sections->where($column, 'like', self::like($word));
        }

        return $sections;
    }

    // ──────────────────────────────────────────────
    // 3. wherePageText()
    // ──────────────────────────────────────────────
    // The page's own words: its title, the name it was saved under and
    // the meta description the site wrote. Each word may be in any of
    // them. The pages table is small, so LIKE is enough.
    /**
     * @param  Builder<Page>  $pages
     * @param  list<string>  $words
     * @return Builder<Page>
     */
    public static function wherePageText(Builder $pages, array $words): Builder
    {
        foreach ($words as $word) {
            $like = self::like($word);
            $pages->where(fn (Builder $any) => $any
                ->where('pages.title', 'like', $like)
                ->orWhere('pages.original_title', 'like', $like)
                ->orWhere('pages.meta_description', 'like', $like));
        }

        return $pages;
    }

    // ──────────────────────────────────────────────
    // 4. firstMatches()
    // ──────────────────────────────────────────────
    // For a page of results (a dozen cards at most): the first public
    // section, top to bottom, that holds every word. The card then links
    // straight to it (#slug) and quotes it. One query for all the pages.
    /**
     * @param  array<int, int|string>  $pageIds  page keys from modelKeys()
     * @return array<int, array{section: string, snippet: string}>
     */
    public static function firstMatches(array $pageIds, string $search): array
    {
        $words = self::words($search);

        if ($pageIds === [] || $words === []) {
            return [];
        }

        $sections = self::whereSections(Section::query()->publiclyVisible(), $words)
            ->whereIn('sections.page_id', $pageIds)
            ->orderBy('sections.page_id')
            ->orderBy('sections.position')
            ->get(['sections.id', 'sections.page_id', 'sections.position', 'sections.slug', 'sections.search_text']);

        $matches = [];
        foreach ($sections as $section) {
            $matches[$section->page_id] ??= [
                'section' => $section->slug,
                'snippet' => self::snippet((string) $section->search_text, $words),
            ];
        }

        return $matches;
    }

    // ──────────────────────────────────────────────
    // 5. snippet()
    // ──────────────────────────────────────────────
    // About 140 characters around the first word found, cut at spaces.
    // Plain text: React escapes it, and the card bolds nothing, so no
    // HTML from a captured site can reach the page.
    /** @param  list<string>  $words */
    public static function snippet(string $text, array $words, int $length = 140): string
    {
        $lower = Str::lower($text);
        $at = null;

        foreach ($words as $word) {
            $found = mb_strpos($lower, $word);
            if ($found !== false && ($at === null || $found < $at)) {
                $at = $found;
            }
        }

        $start = max(0, ($at ?? 0) - 40);
        if ($start > 0) {
            // Start on a whole word.
            $space = mb_strpos($text, ' ', $start);
            $start = $space !== false && $space < ($at ?? 0) ? $space + 1 : $start;
        }

        $excerpt = mb_substr($text, $start, $length);
        $cutEnd = $start + $length < mb_strlen($text);

        if ($cutEnd && ($space = mb_strrpos($excerpt, ' ')) !== false && $space > $length / 2) {
            $excerpt = mb_substr($excerpt, 0, $space);
        }

        return ($start > 0 ? '...' : '').trim($excerpt).($cutEnd ? '...' : '');
    }

    // % and _ are wildcards in LIKE; words() already removed them, but a
    // caller may pass its own words.
    private static function like(string $word): string
    {
        return '%'.addcslashes($word, '%_\\').'%';
    }
}
