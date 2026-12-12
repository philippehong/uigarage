<?php

/**
 * Homepage lets panel staff edit the copy rendered by HomeController.
 * 1. mount() loads the saved text.
 * 2. form() defines the hero fields and validation.
 * 3. save() publishes valid edits together.
 */

namespace App\Filament\Pages;

use App\Models\HomepageSetting;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;

/**
 * @property-read \Filament\Schemas\Schema $form
 */
class Homepage extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected string $view = 'filament.pages.homepage';

    /** @var array<string, mixed> */
    public array $data = [];

    // Reload saved values whenever an editor opens this page.
    public function mount(): void
    {
        $this->form->fill(HomepageSetting::current()->toArray());
    }

    public function form(Schema $schema): Schema
    {
        // Blank banner copy hides the whole pill. Links stay within this site.
        return $schema->statePath('data')->components([
            TextInput::make('banner_badge')->label('Banner badge')->maxLength(16),
            TextInput::make('banner_copy')->label('Banner copy')->maxLength(120)
                ->helperText('Leave blank to hide the banner.'),
            TextInput::make('banner_path')->label('Banner link')->maxLength(255)
                ->regex('~^/(?!/)[a-zA-Z0-9/_.?#%=&+-]*$~D')
                ->helperText('Use a site path such as /mcp-setup, or leave blank for a text-only banner.'),
            TextInput::make('tagline')->required()->maxLength(160),
            Textarea::make('description')->required()->maxLength(500)->rows(3),
        ]);
    }

    public function save(): void
    {
        // Validate the complete form before publishing any field.
        HomepageSetting::current()->update($this->form->getState());
        Notification::make()->success()->title('Homepage updated')->send();
    }
}
