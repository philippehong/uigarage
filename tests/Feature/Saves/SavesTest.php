<?php

/**
 * SavesTest
 *
 * Saves and collections (spec 009, US3, FR-013 to FR-017): who may save,
 * that every collection is private to its owner, that only visible pages
 * and sections can be saved, and what a member sees once Pro ends.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. setUp() and helpers - preview flags on, Pro and free members
 * 2. Flag and access     - flag off 404, guests log in, free 403
 * 3. Collections         - create with first item, rename, unique names, delete
 * 4. Items               - save is idempotent, remove, visibility rules
 * 5. Ownership           - another member's collection answers 404
 * 6. Page props          - saves state on the page view, flag off null
 * 7. Lists               - index and show, locked after Pro ends
 * 8. Route coverage      - every saved.* route carries auth + flag
 * 9. Deletes             - deleting a page or section drops its saves
 * ---------------------------------------------------------
 */

namespace Tests\Feature\Saves;

use App\Models\Collection;
use App\Models\Page;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Concerns\CreatesPublicPages;
use Tests\TestCase;

class SavesTest extends TestCase
{
    use CreatesPublicPages;
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. setUp() and helpers
    // ──────────────────────────────────────────────
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['uigarage.preview_flags' => true]);
        Feature::flushCache();
    }

    private function proMember(): User
    {
        $user = User::factory()->create(['stripe_id' => 'cus_'.fake()->unique()->lexify('????')]);
        $user->subscriptions()->create(['type' => 'pro', 'stripe_id' => 'sub_'.fake()->unique()->lexify('????'), 'stripe_status' => 'active']);

        return $user;
    }

    private function pageUrl(Page $page): string
    {
        return "/sites/{$page->website->slug}/{$page->slug}";
    }

    // ──────────────────────────────────────────────
    // 2. Flag and access
    // ──────────────────────────────────────────────
    public function test_routes_answer_404_when_the_flag_is_off(): void
    {
        config(['uigarage.preview_flags' => false]);
        Feature::flushCache();

        $this->actingAs($this->proMember())->get('/saved')->assertNotFound();
    }

    public function test_guests_are_sent_to_log_in(): void
    {
        $this->get('/saved')->assertRedirect('/login');
        $this->post('/saved', ['name' => 'Heroes'])->assertRedirect('/login');
    }

    // Saves are free for every verified member since spec 011.
    public function test_free_members_can_save(): void
    {
        $page = $this->publishedPage();
        $member = User::factory()->create();

        $this->actingAs($member)->post('/saved', ['name' => 'Heroes', 'item' => ['type' => 'page', 'id' => $page->id]])
            ->assertRedirect();
        $this->assertSame(1, Collection::count());
    }

    public function test_unverified_members_cannot_save(): void
    {
        $member = User::factory()->unverified()->create();

        $this->actingAs($member)->post('/saved', ['name' => 'Heroes'])->assertRedirect('/email/verify');
        $this->assertSame(0, Collection::count());
    }

    public function test_staff_count_as_pro(): void
    {
        $this->actingAs(User::factory()->editor()->create())
            ->post('/saved', ['name' => 'Team picks'])
            ->assertRedirect();

        $this->assertSame(1, Collection::count());
    }

    // ──────────────────────────────────────────────
    // 3. Collections
    // ──────────────────────────────────────────────
    public function test_creating_a_collection_can_save_the_first_item(): void
    {
        $member = $this->proMember();
        $page = $this->publishedPage();

        $this->actingAs($member)
            ->post('/saved', ['name' => '  Pricing ideas ', 'item' => ['type' => 'page', 'id' => $page->id]])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $collection = $member->collections()->sole();
        $this->assertSame('Pricing ideas', $collection->name);
        $this->assertSame(["page:{$page->id}"], $collection->items()->pluck('item_key')->all());
    }

    public function test_names_are_required_short_and_unique_per_member(): void
    {
        $member = $this->proMember();
        $member->collections()->create(['name' => 'Heroes']);

        $this->actingAs($member)->post('/saved', ['name' => ''])->assertSessionHasErrors('name');
        $this->actingAs($member)->post('/saved', ['name' => str_repeat('a', 61)])->assertSessionHasErrors('name');
        $this->actingAs($member)->post('/saved', ['name' => 'Heroes'])->assertSessionHasErrors('name');

        // Another member may use the same name.
        $this->actingAs($this->proMember())->post('/saved', ['name' => 'Heroes'])->assertSessionHasNoErrors();
    }

    public function test_rename_keeps_its_own_name_valid_and_delete_removes_items(): void
    {
        $member = $this->proMember();
        $page = $this->publishedPage();
        $collection = $member->collections()->create(['name' => 'Heroes']);
        $collection->items()->create(['page_id' => $page->id, 'item_key' => "page:{$page->id}"]);

        $this->actingAs($member)->patch("/saved/{$collection->id}", ['name' => 'Heroes'])->assertSessionHasNoErrors();
        $this->actingAs($member)->patch("/saved/{$collection->id}", ['name' => 'Hero sections'])->assertSessionHasNoErrors();
        $this->assertSame('Hero sections', $collection->fresh()->name);

        $this->actingAs($member)->delete("/saved/{$collection->id}")->assertRedirect('/saved');
        $this->assertSame(0, Collection::count());
        $this->assertSame(0, DB::table('collection_items')->count());
        $this->assertNotNull($page->fresh(), 'Deleting a collection never deletes the page.');
    }

    // ──────────────────────────────────────────────
    // 4. Items
    // ──────────────────────────────────────────────
    public function test_saving_twice_keeps_one_item_and_remove_deletes_it(): void
    {
        $member = $this->proMember();
        $page = $this->publishedPage();
        $section = $this->publishedSection($page);
        $collection = $member->collections()->create(['name' => 'Heroes']);
        $url = "/saved/{$collection->id}/items";

        $this->actingAs($member)->post($url, ['type' => 'section', 'id' => $section->id])->assertSessionHasNoErrors();
        $this->actingAs($member)->post($url, ['type' => 'section', 'id' => $section->id])->assertSessionHasNoErrors();
        $this->assertSame(1, $collection->items()->count());
        $this->assertSame($page->id, $collection->items()->sole()->page_id);

        $this->actingAs($member)->delete($url, ['type' => 'section', 'id' => $section->id])->assertRedirect();
        $this->assertSame(0, $collection->items()->count());
    }

    public function test_only_visible_pages_and_sections_can_be_saved(): void
    {
        $member = $this->proMember();
        $collection = $member->collections()->create(['name' => 'Heroes']);
        $url = "/saved/{$collection->id}/items";

        $inReview = Page::factory()->inReview()->for(Website::factory()->published())->create();
        $hiddenSection = $this->publishedSection($this->publishedPage(), ['is_hidden' => true]);

        $this->actingAs($member)->post($url, ['type' => 'page', 'id' => $inReview->id])->assertSessionHasErrors('id');
        $this->actingAs($member)->post($url, ['type' => 'section', 'id' => $hiddenSection->id])->assertSessionHasErrors('id');
        $this->actingAs($member)->post($url, ['type' => 'site', 'id' => 1])->assertSessionHasErrors('type');
        $this->assertSame(0, $collection->items()->count());
    }

    // ──────────────────────────────────────────────
    // 5. Ownership
    // ──────────────────────────────────────────────
    public function test_another_members_collection_answers_404(): void
    {
        $owner = $this->proMember();
        $page = $this->publishedPage();
        $collection = $owner->collections()->create(['name' => 'Mine']);
        $stranger = $this->proMember();

        $this->actingAs($stranger)->get("/saved/{$collection->id}")->assertNotFound();
        $this->actingAs($stranger)->patch("/saved/{$collection->id}", ['name' => 'Taken'])->assertNotFound();
        $this->actingAs($stranger)->delete("/saved/{$collection->id}")->assertNotFound();
        $this->actingAs($stranger)->post("/saved/{$collection->id}/items", ['type' => 'page', 'id' => $page->id])->assertNotFound();

        $this->assertSame('Mine', $collection->fresh()->name);
        $this->assertSame(0, $collection->items()->count());
    }

    // ──────────────────────────────────────────────
    // 6. Page props
    // ──────────────────────────────────────────────
    public function test_the_page_view_sends_save_state(): void
    {
        $member = $this->proMember();
        $page = $this->publishedPage();
        $section = $this->publishedSection($page);
        $heroes = $member->collections()->create(['name' => 'Heroes']);
        $member->collections()->create(['name' => 'Empty']);
        $heroes->items()->create(['page_id' => $page->id, 'section_id' => $section->id, 'item_key' => "section:{$section->id}"]);

        $this->actingAs($member)->get($this->pageUrl($page))
            ->assertInertia(fn (Assert $view) => $view
                ->where('saves.can_save', true)
                ->has('saves.collections', 2)
                ->where("saves.saved.section:{$section->id}", [$heroes->id])
                ->where('page.sections.0.id', $section->id));
    }

    public function test_visitors_get_a_sign_in_save_and_members_can_save(): void
    {
        $page = $this->publishedPage();

        $this->get($this->pageUrl($page))
            ->assertInertia(fn (Assert $view) => $view->where('saves.can_save', false)->has('saves.collections', 0));
        $this->actingAs(User::factory()->create())->get($this->pageUrl($page))
            ->assertInertia(fn (Assert $view) => $view->where('saves.can_save', true));
    }

    public function test_save_state_is_null_when_the_flag_is_off(): void
    {
        config(['uigarage.preview_flags' => false]);
        Feature::flushCache();
        $page = $this->publishedPage();

        $this->actingAs($this->proMember())->get($this->pageUrl($page))
            ->assertInertia(fn (Assert $view) => $view->where('saves', null));
    }

    // ──────────────────────────────────────────────
    // 7. Lists
    // ──────────────────────────────────────────────
    public function test_index_and_show_list_only_visible_items(): void
    {
        $member = $this->proMember();
        $visible = $this->publishedPage();
        $collection = $member->collections()->create(['name' => 'Heroes']);
        $collection->items()->create(['page_id' => $visible->id, 'item_key' => "page:{$visible->id}"]);

        // A page that was later unpublished stays saved but is not shown.
        $gone = $this->publishedPage();
        $collection->items()->create(['page_id' => $gone->id, 'item_key' => "page:{$gone->id}"]);
        $gone->forceFill(['published_at' => null])->save();

        $this->actingAs($member)->get('/saved')
            ->assertInertia(fn (Assert $view) => $view->component('saved/index')
                ->where('locked', false)
                ->where('collections.0.items_count', 1));

        $this->actingAs($member)->get("/saved/{$collection->id}")
            ->assertInertia(fn (Assert $view) => $view->component('saved/show')
                ->has('items', 1)
                ->where('items.0.key', "page:{$visible->id}"));
    }

    public function test_free_members_see_and_edit_their_collections(): void
    {
        $member = User::factory()->create();
        $page = $this->publishedPage();
        $collection = $member->collections()->create(['name' => 'Kept']);
        $collection->items()->create(['page_id' => $page->id, 'item_key' => "page:{$page->id}"]);

        $this->actingAs($member)->get('/saved')
            ->assertInertia(fn (Assert $view) => $view->where('locked', false)->has('collections', 1));

        $this->actingAs($member)->get("/saved/{$collection->id}")
            ->assertInertia(fn (Assert $view) => $view->where('locked', false)
                ->where('collection.items_count', 1)
                ->has('items', 1));

        $this->actingAs($member)->patch("/saved/{$collection->id}", ['name' => 'Renamed'])->assertRedirect();
    }

    // ──────────────────────────────────────────────
    // 8. Route coverage
    // ──────────────────────────────────────────────
    public function test_every_saved_route_carries_auth_and_the_flag(): void
    {
        $found = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with((string) $route->getName(), 'saved.')) {
                continue;
            }

            $found++;
            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth', $middleware, "No auth: {$route->uri()}");
            $this->assertContains('flag:saves', $middleware, "Unflagged: {$route->uri()}");

            if (! in_array('GET', $route->methods(), true)) {
                $this->assertContains('verified', $middleware, "Not verified-only: {$route->uri()}");
                $this->assertNotContains('pro', $middleware, "Still Pro-only: {$route->uri()}");
            }
        }

        $this->assertSame(7, $found);
    }

    // ──────────────────────────────────────────────
    // 9. Deletes
    // ──────────────────────────────────────────────
    // The foreign keys cascade, so the Delete page / Delete website
    // actions need no extra step to keep collections clean.
    public function test_deleting_a_page_or_section_drops_its_saves(): void
    {
        $member = $this->proMember();
        $page = $this->publishedPage();
        $section = $this->publishedSection($page);
        $other = $this->publishedPage();
        $collection = $member->collections()->create(['name' => 'Heroes']);
        $collection->items()->create(['page_id' => $page->id, 'section_id' => $section->id, 'item_key' => "section:{$section->id}"]);
        $collection->items()->create(['page_id' => $other->id, 'item_key' => "page:{$other->id}"]);

        $section->delete();
        $this->assertSame(["page:{$other->id}"], $collection->items()->pluck('item_key')->all());

        $other->delete();
        $this->assertSame(0, $collection->items()->count());
        $this->assertNotNull($collection->fresh(), 'The collection itself stays.');
    }
}
