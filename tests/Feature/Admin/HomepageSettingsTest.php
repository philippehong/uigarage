<?php

/**
 * HomepageSettingsTest covers editing hero copy through Filament.
 * 1. Public rendering and reload after saving.
 * 2. Validation, hidden banners and panel access.
 */

namespace Tests\Feature\Admin;

use App\Filament\Pages\Homepage;
use App\Models\HomepageSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\TestCase;

class HomepageSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_editor_can_publish_homepage_copy_and_reopen_the_form(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->editor()->create());
        $this->get('/admin/homepage')->assertOk();

        // Save through the real form, then independently reload both readers.
        $values = ['tagline' => 'Explore real sites', 'description' => 'Find a design reference.',
            'banner_badge' => 'Latest', 'banner_copy' => 'See new pages', 'banner_path' => '/pages'];
        Livewire::test(Homepage::class)->fillForm($values)->call('save')->assertHasNoFormErrors();
        Livewire::test(Homepage::class)->assertFormSet($values);
        $this->get('/')->assertInertia(function (Assert $page) use ($values) {
            foreach ($values as $field => $value) {
                $page->where("hero.{$field}", $value);
            }
        });

        Livewire::test(Homepage::class)->fillForm(['banner_copy' => ''])->call('save')->assertHasNoFormErrors();
        $this->assertEmpty(HomepageSetting::current()->banner_copy);
    }

    public function test_invalid_edits_do_not_replace_the_saved_copy(): void
    {
        $this->actingAs(User::factory()->editor()->create());
        $original = HomepageSetting::current()->tagline;
        Livewire::test(Homepage::class)->fillForm(['tagline' => '', 'banner_path' => '//example.com'])
            ->call('save')->assertHasFormErrors(['tagline', 'banner_path']);
        $this->assertSame($original, HomepageSetting::current()->tagline);
    }

    public function test_members_cannot_open_the_editor(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/homepage')->assertForbidden();
    }
}
