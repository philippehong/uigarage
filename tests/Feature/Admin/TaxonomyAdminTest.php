<?php

/**
 * TaxonomyAdminTest
 *
 * The "Categories" screens in /admin: editors open every list, add and
 * rename values, and cannot change a saved slug; only admins delete, and
 * a delete moves tags to the chosen replacement. Two-level lists add
 * values inside a group.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Access      - every list opens for editors, members are refused
 * 2. Create      - new value gets the next position, slugs are unique
 * 3. Edit        - rename works, the slug stays
 * 4. Delete      - admins only, replacement moves the tags
 * 5. Groups      - add an industry inside a group
 * ---------------------------------------------------------
 *
 * @see App\Filament\Support\TaxonomyTable
 * @see App\Filament\Actions\DeleteTermAction
 */

namespace Tests\Feature\Admin;

use App\Filament\Resources\ColorBuckets\ColorBucketResource;
use App\Filament\Resources\Industries\IndustryResource;
use App\Filament\Resources\Industries\Pages\EditIndustry;
use App\Filament\Resources\Industries\RelationManagers\ChildrenRelationManager;
use App\Filament\Resources\Keywords\KeywordResource;
use App\Filament\Resources\PageTypes\Pages\ManagePageTypes;
use App\Filament\Resources\PageTypes\PageTypeResource;
use App\Filament\Resources\SectionTypeGroups\SectionTypeGroupResource;
use App\Filament\Resources\Styles\StyleResource;
use App\Models\Industry;
use App\Models\Page;
use App\Models\PageType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TaxonomyAdminTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────
    // 1. Access
    // ──────────────────────────────────────────────
    public function test_editors_can_open_every_category_list(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $group = Industry::factory()->create();

        // Act + Assert
        foreach ([PageTypeResource::class, IndustryResource::class, SectionTypeGroupResource::class,
            StyleResource::class, ColorBucketResource::class, KeywordResource::class] as $resource) {
            $this->get($resource::getUrl('index'))->assertOk();
        }
        $this->get(IndustryResource::getUrl('edit', ['record' => $group]))->assertOk();
    }

    public function test_members_cannot_open_the_category_lists(): void
    {
        // Arrange
        $this->actingAs(User::factory()->create());

        // Act + Assert
        $this->get(PageTypeResource::getUrl('index'))->assertForbidden();
    }

    // ──────────────────────────────────────────────
    // 2. Create
    // ──────────────────────────────────────────────
    public function test_an_editor_adds_a_page_type_at_the_end_of_the_list(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        PageType::factory()->create(['slug' => 'first', 'position' => 4]);

        // Act
        Livewire::test(ManagePageTypes::class)
            ->callAction('create', data: ['name' => 'Partner program', 'slug' => 'partner-program'])
            ->assertHasNoActionErrors();

        // Assert
        $this->assertDatabaseHas('page_types', ['name' => 'Partner program', 'slug' => 'partner-program', 'position' => 5]);
    }

    public function test_a_slug_already_taken_is_refused(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        PageType::factory()->create(['slug' => 'partner-program']);

        // Act + Assert
        Livewire::test(ManagePageTypes::class)
            ->callAction('create', data: ['name' => 'Partners', 'slug' => 'partner-program'])
            ->assertHasActionErrors(['slug' => 'unique']);
    }

    // ──────────────────────────────────────────────
    // 3. Edit
    // ──────────────────────────────────────────────
    public function test_renaming_keeps_the_slug(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $type = PageType::factory()->create(['name' => 'Partners', 'slug' => 'partners']);

        // Act - a slug sent anyway is ignored
        Livewire::test(ManagePageTypes::class)
            ->callTableAction('edit', $type, data: ['name' => 'Partner program', 'slug' => 'changed'])
            ->assertHasNoTableActionErrors();

        // Assert
        $this->assertSame('Partner program', $type->fresh()->name);
        $this->assertSame('partners', $type->fresh()->slug);
    }

    // ──────────────────────────────────────────────
    // 4. Delete
    // ──────────────────────────────────────────────
    public function test_editors_do_not_see_delete(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $type = PageType::factory()->create(['slug' => 'partners']);

        // Act + Assert
        Livewire::test(ManagePageTypes::class)->assertTableActionHidden('deleteTerm', $type);
    }

    public function test_an_admin_deletes_a_page_type_and_moves_its_pages(): void
    {
        // Arrange
        $this->actingAs(User::factory()->admin()->create());
        $old = PageType::factory()->create(['slug' => 'partners']);
        $new = PageType::factory()->create(['slug' => 'partner-program']);
        $page = Page::factory()->create(['page_type_id' => $old->id]);

        // Act
        Livewire::test(ManagePageTypes::class)
            ->callTableAction('deleteTerm', $old, data: ['replacement_id' => $new->id])
            ->assertHasNoTableActionErrors();

        // Assert
        $this->assertModelMissing($old);
        $this->assertSame($new->id, $page->fresh()->page_type_id);
    }

    public function test_a_station_page_type_is_not_deleted(): void
    {
        // Arrange
        $this->actingAs(User::factory()->admin()->create());
        $pricing = PageType::factory()->create(['slug' => 'pricing']);

        // Act
        Livewire::test(ManagePageTypes::class)->callTableAction('deleteTerm', $pricing);

        // Assert
        $this->assertModelExists($pricing);
    }

    // ──────────────────────────────────────────────
    // 5. Groups
    // ──────────────────────────────────────────────
    public function test_an_editor_adds_an_industry_inside_a_group(): void
    {
        // Arrange
        $this->actingAs(User::factory()->editor()->create());
        $group = Industry::factory()->create(['name' => 'Fintech', 'slug' => 'fintech']);

        // Act
        Livewire::test(ChildrenRelationManager::class, ['ownerRecord' => $group, 'pageClass' => EditIndustry::class])
            ->callTableAction('create', data: ['name' => 'Neobanks', 'slug' => 'neobanks', 'parent_id' => $group->id])
            ->assertHasNoTableActionErrors();

        // Assert
        $this->assertDatabaseHas('industries', ['slug' => 'neobanks', 'parent_id' => $group->id]);
    }
}
