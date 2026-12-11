{{--
    master-preview

    The page's master image on each captured device, with every section
    drawn as a numbered box, so the editor checks the cuts at a glance.
    Clicking a box opens that section's settings below and scrolls to it.

    Table of Contents:
    1. Data   - captures and sections per device
    2. Tabs   - one per captured device
    3. Image  - master with boxes in percent of the CSS size
    4. jumpTo() - expand the section's repeater item and scroll to it

    Used by: App\Filament\Resources\Pages\Schemas\PageReviewForm
--}}
@php
    // ──────────────────────────────────────────────
    // 1. Data
    // ──────────────────────────────────────────────
    // Boxes are in CSS pixels. Percent positions make them line up at any
    // preview width, whatever the image density.
    $page?->loadMissing(['captures', 'sections.sectionType']);
    $captures = $page?->captures->sortBy(fn ($capture) => array_search($capture->device, \App\Enums\Device::cases()))->values() ?? collect();
@endphp

@if ($captures->isEmpty())
    <p style="font-size: 0.875rem; opacity: 0.7">No master image yet.</p>
@else
    {{-- 4. jumpTo(): each section card holds an anchor (section-crop view).
         Its repeater item is an Alpine component with expand(), so a
         collapsed card opens before we scroll to it. --}}
    <div
        x-data="{
            device: @js($captures->first()->device->value),
            jumpTo(id) {
                const anchor = document.getElementById('review-section-' + id);
                const item = anchor?.closest('[x-sortable-item]');
                if (! item) return;
                Alpine.$data(item).expand?.();
                this.$nextTick(() => item.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            },
        }"
        style="display: grid; gap: 0.75rem"
    >
        {{-- 2. Tabs (only when there is more than one device) --}}
        <div style="display: {{ $captures->count() > 1 ? 'flex' : 'none' }}; gap: 0.5rem">
            @foreach ($captures as $capture)
                <button
                    type="button"
                    x-on:click="device = @js($capture->device->value)"
                    x-bind:style="device === @js($capture->device->value) ? { background: 'var(--primary-500)', color: '#16150f' } : { background: 'rgba(127, 127, 127, 0.15)', color: 'inherit' }"
                    style="border-radius: 9999px; padding: 0.25rem 0.75rem; font-size: 0.875rem; font-weight: 500"
                >
                    {{ ucfirst($capture->device->value) }}
                </button>
            @endforeach
        </div>

        {{-- 3. Image --}}
        @foreach ($captures as $capture)
            @php($cssWidth = max(1, $capture->css_width))
            @php($cssHeight = max(1, $capture->cssHeight()))
            <div x-show="device === @js($capture->device->value)" x-cloak style="max-height: 70vh; overflow-y: auto; border-radius: 0.75rem; border: 1px solid rgba(127, 127, 127, 0.25)">
                <div style="position: relative; margin: 0 auto; max-width: {{ min($cssWidth, 900) }}px">
                    <img
                        src="{{ route('review.master', ['page' => $page, 'device' => $capture->device->value]) }}"
                        alt="{{ ucfirst($capture->device->value) }} master of {{ $page->url }}"
                        loading="lazy"
                        style="display: block; width: 100%"
                    >
                    @foreach ($page->sections as $section)
                        @php($box = $section->box($capture->device))
                        @continue($box === null)
                        <div
                            role="button"
                            tabindex="0"
                            title="Edit section {{ $section->position + 1 }}"
                            aria-label="Edit section {{ $section->position + 1 }}"
                            data-section-box="{{ $section->id }}"
                            x-on:click="jumpTo({{ $section->id }})"
                            x-on:keydown.enter.prevent="jumpTo({{ $section->id }})"
                            style="cursor: pointer; position: absolute; border: 2px {{ $section->is_hidden ? 'dashed rgb(156, 163, 175)' : 'solid var(--primary-500)' }}; left: {{ $box['x'] / $cssWidth * 100 }}%; top: {{ $box['y'] / $cssHeight * 100 }}%; width: {{ $box['width'] / $cssWidth * 100 }}%; height: {{ $box['height'] / $cssHeight * 100 }}%;"
                        >
                            <span style="position: absolute; left: 0.25rem; top: 0.25rem; border-radius: 9999px; background: var(--primary-500); color: #16150f; padding: 0.125rem 0.5rem; font-size: 0.75rem; font-weight: 600">
                                {{ $section->position + 1 }}. {{ $section->title ?: ($section->sectionType?->name ?? 'Untitled') }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
@endif
