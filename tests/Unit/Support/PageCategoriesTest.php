<?php

/**
 * PageCategoriesTest
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. of()   - known types, unknown types and no type
 * 2. name() - display names and the fallback
 * ---------------------------------------------------------
 */

namespace Tests\Unit\Support;

use App\Support\PageCategories;
use PHPUnit\Framework\TestCase;

class PageCategoriesTest extends TestCase
{
    // ──────────────────────────────────────────────
    // 1. of()
    // ──────────────────────────────────────────────
    public function test_page_types_map_to_their_category(): void
    {
        $this->assertSame('landing', PageCategories::of('home'));
        $this->assertSame('blog', PageCategories::of('blog-post'));
        $this->assertSame('support', PageCategories::of('contact'));
        $this->assertSame('other', PageCategories::of('something-new'));
        $this->assertSame('other', PageCategories::of(null));
    }

    public function test_every_page_type_is_in_one_category_only(): void
    {
        $types = array_merge(...array_column(PageCategories::CATEGORIES, 'types'));

        $this->assertSame(count($types), count(array_unique($types)));
    }

    // ──────────────────────────────────────────────
    // 2. name()
    // ──────────────────────────────────────────────
    public function test_names_fall_back_to_other(): void
    {
        $this->assertSame('Landing pages', PageCategories::name('landing'));
        $this->assertSame('Other', PageCategories::name('nope'));
    }
}
