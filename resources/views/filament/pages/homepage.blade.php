{{-- Homepage settings view. The Filament Homepage class supplies the fields and save action. --}}
<x-filament-panels::page>
    <form wire:submit="save" class="fi-sc fi-sc-has-gap">
        {{ $this->form }}
        <div><x-filament::button type="submit">Save homepage</x-filament::button></div>
    </form>
</x-filament-panels::page>
