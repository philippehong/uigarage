{{--
    master-preview

    The page's master image on each captured device, with every section
    drawn as a numbered box, so the editor checks the cuts at a glance.
    Clicking a box opens that section's card and scrolls to it. On a page
    in review, "Edit cuts" turns on the cut editor (spec 007): drag a line
    to move a cut, click inside a section to add one, x to merge two.
    Areas no section covers show striped, with "Add section" on them, and
    "Remove" on a section deletes it, leaving its area striped.

    Table of Contents:
    1. Data      - captures, sections per device, the editor's start state
    2. Tabs      - one per captured device
    3. Toolbar   - Edit cuts, or Save cuts and Cancel while editing
    4. Image     - master with boxes in percent of the CSS size
    5. Editor    - section bands, lines, guide line (edit mode only)
    6. jumpTo()  - expand the section's card and scroll to it

    Used by: App\Filament\Resources\Pages\Schemas\PageReviewForm
    Editor logic: resources/js/filament/cut-editor.js (Alpine component)
    Saves through: App\Filament\Resources\Pages\Pages\ReviewPage::saveCuts()
--}}
@php
    use Filament\Support\Facades\FilamentAsset;

    // ──────────────────────────────────────────────
    // 1. Data
    // ──────────────────────────────────────────────
    // Boxes are in CSS pixels. Percent positions make them line up at any
    // preview width, whatever the image density.
    $page?->loadMissing(['captures', 'sections.sectionType']);
    $captures = $page?->captures->sortBy(fn ($capture) => array_search($capture->device, \App\Enums\Device::cases()))->values() ?? collect();
    $canEditCuts = $page?->status === \App\Enums\PageStatus::InReview;

    // What the cut editor starts from on one device: the sections that
    // have a box there, top to bottom.
    $segmentsFor = fn ($capture) => $page->sections
        ->filter(fn ($section) => $section->box($capture->device) !== null)
        ->sortBy(fn ($section) => $section->box($capture->device)['y'])
        ->values()
        ->map(fn ($section) => [
            'id' => $section->id,
            'splitFrom' => null,
            'top' => $section->box($capture->device)['y'],
            'bottom' => $section->box($capture->device)['y'] + $section->box($capture->device)['height'],
            'label' => $section->title ?: ($section->sectionType?->name ?? 'Untitled'),
            'hidden' => $section->is_hidden,
        ])
        ->all();

    // Types for the picker on an added section, in the same groups as the
    // card's type select. Navbar and Footer are the usual misses at the
    // page top and bottom, so the editor starts with them there.
    $sectionTypes = \App\Models\SectionTypeGroup::query()
        ->with(['types' => fn ($query) => $query->orderBy('position')])
        ->orderBy('position')
        ->get()
        ->flatMap(fn ($group) => $group->types->map(fn ($type) => ['id' => $type->id, 'name' => $type->name, 'group' => $group->name]))
        ->values()
        ->all();
    $typeIdFor = fn (string $slug) => \App\Models\SectionType::query()->where('slug', $slug)->value('id');
    $navbarTypeId = $canEditCuts ? $typeIdFor('navbar') : null;
    $footerTypeId = $canEditCuts ? $typeIdFor('footer') : null;
@endphp

{{-- Labels sit on the page text, so they stay faint until the pointer
     is on them; then they are fully readable and clickable. Plain CSS:
     the panel has no Tailwind build for custom views. --}}
<style>
    .ug-cut-labels { opacity: 0.45; transition: opacity 120ms ease-out; }
    .ug-cut-labels:hover, .ug-cut-labels:focus-within { opacity: 1; }
    @media (hover: none) { .ug-cut-labels { opacity: 0.85; } }
</style>

@if ($captures->isEmpty())
    <p style="font-size: 0.875rem; opacity: 0.7">No master image yet.</p>
@else
    {{-- 6. jumpTo(): each section card holds an anchor (section-crop view).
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

        @foreach ($captures as $capture)
            @php($cssWidth = max(1, $capture->css_width))
            @php($cssHeight = max(1, $capture->cssHeight()))
            @php($segments = $segmentsFor($capture))
            @php($src = route('review.master', ['page' => $page, 'device' => $capture->device->value]))
            {{-- The key changes whenever the saved cuts change, so the
                 editor starts again from the saved state after a save. --}}
            <div
                wire:key="cut-editor-{{ $capture->device->value }}-{{ md5(json_encode($segments)) }}"
                x-show="device === @js($capture->device->value)"
                x-cloak
                x-load
                x-load-src="{{ FilamentAsset::getAlpineComponentSrc('cut-editor', 'app') }}"
                x-data="cutEditor({
                    device: @js($capture->device->value),
                    src: @js($src),
                    cssWidth: @js($cssWidth),
                    cssHeight: @js($cssHeight),
                    segments: @js($segments),
                    types: @js($canEditCuts ? $sectionTypes : []),
                    navbarTypeId: @js($navbarTypeId),
                    footerTypeId: @js($footerTypeId),
                })"
                x-on:keydown.escape="editing && cancel()"
                style="display: grid; gap: 0.5rem"
            >
                {{-- 3. Toolbar --}}
                @if ($canEditCuts)
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; min-height: 2rem">
                        <button
                            type="button"
                            x-show="! editing"
                            x-on:click="start()"
                            style="border-radius: 9999px; padding: 0.375rem 0.875rem; font-size: 0.875rem; font-weight: 600; background: rgba(127, 127, 127, 0.15)"
                        >
                            Edit cuts
                        </button>
                        <template x-if="editing">
                            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem">
                                <button
                                    type="button"
                                    x-on:click="save()"
                                    x-bind:disabled="! dirty || saving || missingType"
                                    x-bind:title="missingType ? 'Pick a type for each added section first.' : ''"
                                    x-bind:style="{ opacity: (! dirty || saving || missingType) ? 0.5 : 1 }"
                                    style="border-radius: 9999px; padding: 0.375rem 0.875rem; font-size: 0.875rem; font-weight: 600; background: var(--primary-500); color: #16150f"
                                    x-text="saving ? 'Saving...' : 'Save cuts'"
                                ></button>
                                <button
                                    type="button"
                                    x-on:click="cancel()"
                                    style="border-radius: 9999px; padding: 0.375rem 0.875rem; font-size: 0.875rem; font-weight: 500; background: rgba(127, 127, 127, 0.15)"
                                >
                                    Cancel
                                </button>
                                <span style="font-size: 0.8125rem; opacity: 0.75">
                                    Drag a line to move it. Click inside a section to cut it. x merges two sections. Remove deletes a section. Striped areas are in no section: click one to add a section there.
                                    <span x-text="snapStatus"></span>
                                    <strong x-show="overlaps > 0" x-text="overlaps + (overlaps === 1 ? ' pair of sections overlapped' : ' pairs of sections overlapped') + '. Each now shares one line in blank space. Save cuts to keep it.'"></strong>
                                </span>
                            </div>
                        </template>
                    </div>
                @endif

                {{-- 4. Image --}}
                <div style="max-height: calc(100vh - 12rem); overflow-y: auto; border-radius: 0.75rem; border: 1px solid rgba(127, 127, 127, 0.25)">
                    <div x-ref="stage" style="position: relative; margin: 0 auto; max-width: {{ min($cssWidth, 1200) }}px; user-select: none">
                        <img
                            src="{{ $src }}"
                            alt="{{ ucfirst($capture->device->value) }} master of {{ $page->url }}"
                            loading="lazy"
                            draggable="false"
                            style="display: block; width: 100%"
                        >

                        {{-- Saved boxes, shown when not editing --}}
                        <div x-show="! editing">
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
                                    <span class="ug-cut-labels" style="position: absolute; left: 0.25rem; top: 0.25rem; border-radius: 9999px; background: var(--primary-500); color: #16150f; padding: 0.125rem 0.5rem; font-size: 0.75rem; font-weight: 600">
                                        {{ $section->position + 1 }}. {{ $section->title ?: ($section->sectionType?->name ?? 'Untitled') }}
                                    </span>
                                </div>
                            @endforeach
                        </div>

                        {{-- 5. Editor --}}
                        {{-- Pointer events on the overlay: moving shows the
                             guide line or drags a grabbed line; a click on
                             the image (not a line) splits there. --}}
                        <template x-if="editing">
                            <div
                                data-cut-editor
                                x-on:pointermove="drag($event)"
                                x-on:pointerup="drop()"
                                x-on:pointerleave="guide = null"
                                x-on:click="split($event)"
                                style="position: absolute; inset: 0; cursor: crosshair; touch-action: none"
                            >
                                {{-- Gaps are striped and hold "Add section". An added
                                     section has a dashed edge, a type picker and
                                     Remove. Controls take pointer events; the
                                     rest of a band lets clicks through to split. --}}
                                <template x-for="(segment, index) in segments" :key="index + '-' + segment.top + '-' + (segment.kind ?? 'section')">
                                    <div
                                        x-bind:data-segment-kind="segment.kind ?? 'section'"
                                        x-bind:style="{
                                            top: percent(segment.top),
                                            height: percent(segment.bottom - segment.top),
                                            background: isGap(segment)
                                                ? 'repeating-linear-gradient(45deg, rgba(239, 68, 68, 0.28) 0 10px, rgba(239, 68, 68, 0.10) 10px 20px)'
                                                : (index % 2 ? 'rgba(255, 218, 24, 0.10)' : 'rgba(255, 218, 24, 0.03)'),
                                            outline: isAdded(segment) ? '2px dashed var(--primary-500)' : 'none',
                                            outlineOffset: '-2px',
                                        }"
                                        style="position: absolute; left: 0; right: 0; pointer-events: none"
                                    >
                                        {{-- z-index 3 keeps labels and buttons above the
                                             cut lines (z-index 2), so a line on a short
                                             section never covers them. --}}
                                        <div class="ug-cut-labels" style="position: absolute; left: 0.25rem; top: 0.25rem; z-index: 3; display: flex; flex-wrap: wrap; align-items: center; gap: 0.375rem">
                                            <span
                                                x-show="! isGap(segment)"
                                                x-text="number(index) + '. ' + segment.label + (segment.hidden ? ' (rejected)' : '')"
                                                style="border-radius: 9999px; padding: 0.125rem 0.5rem; font-size: 0.75rem; font-weight: 600; background: var(--primary-500); color: #16150f"
                                            ></span>
                                            <button
                                                type="button"
                                                x-show="isGap(segment)"
                                                title="Add a section over this area"
                                                x-on:pointerdown.stop
                                                x-on:click.stop="add(index)"
                                                style="pointer-events: auto; border-radius: 9999px; padding: 0.125rem 0.5rem; font-size: 0.75rem; font-weight: 600; background: rgb(220, 38, 38); color: #fff; cursor: pointer"
                                            >Not in any section</button>
                                            <button
                                                type="button"
                                                x-show="isGap(segment)"
                                                data-add-section
                                                x-on:pointerdown.stop
                                                x-on:click.stop="add(index)"
                                                style="pointer-events: auto; border-radius: 9999px; padding: 0.125rem 0.625rem; font-size: 0.75rem; font-weight: 600; background: var(--primary-500); color: #16150f; cursor: pointer"
                                            >+ Add section</button>
                                            <template x-if="isAdded(segment)">
                                                <select
                                                    aria-label="Type of the added section"
                                                    data-added-type
                                                    x-on:pointerdown.stop
                                                    x-on:click.stop
                                                    x-on:change="setType(index, $event.target.value)"
                                                    style="pointer-events: auto; border-radius: 9999px; padding: 0.125rem 1.75rem 0.125rem 0.5rem; font-size: 0.75rem; background-color: #16150f; color: #fff; border: 1px solid var(--primary-500)"
                                                >
                                                    <option value="" x-bind:selected="! segment.typeId" disabled>Pick a type</option>
                                                    <template x-for="type in types" :key="type.id">
                                                        <option x-bind:value="type.id" x-bind:selected="Number(segment.typeId) === type.id" x-text="type.group + ': ' + type.name"></option>
                                                    </template>
                                                </select>
                                            </template>
                                            <button
                                                type="button"
                                                x-show="! isGap(segment)"
                                                data-remove-section
                                                title="Remove this section. Its area is left without a section."
                                                x-bind:aria-label="'Remove section ' + number(index)"
                                                x-on:pointerdown.stop
                                                x-on:click.stop="remove(index)"
                                                style="pointer-events: auto; border-radius: 9999px; padding: 0.125rem 0.5rem; font-size: 0.75rem; background: #16150f; color: #fff; cursor: pointer"
                                            >Remove</button>
                                        </div>
                                    </div>
                                </template>

                                <template x-for="(line, index) in lines" :key="'line-' + index">
                                    <div
                                        role="separator"
                                        tabindex="0"
                                        aria-orientation="horizontal"
                                        x-bind:aria-label="'Cut between section ' + (index + 1) + ' and ' + (index + 2) + '. Arrow keys move it, Delete merges.'"
                                        x-bind:aria-valuenow="line"
                                        x-bind:style="{ top: percent(line) }"
                                        x-on:pointerdown.stop="grab(index, $event)"
                                        x-on:click.stop
                                        x-on:keydown.up.prevent="nudge(index, $event.shiftKey ? -10 : -1)"
                                        x-on:keydown.down.prevent="nudge(index, $event.shiftKey ? 10 : 1)"
                                        x-on:keydown.delete.prevent="merge(index)"
                                        x-on:keydown.backspace.prevent="merge(index)"
                                        style="position: absolute; z-index: 2; left: 0; right: 0; height: 14px; margin-top: -7px; cursor: row-resize; display: flex; align-items: center; outline-offset: 2px"
                                    >
                                        <div style="height: 3px; width: 100%; background: var(--primary-500); box-shadow: 0 0 0 1px rgba(22, 21, 15, 0.6)"></div>
                                        <button
                                            type="button"
                                            title="Merge these two sections"
                                            x-bind:aria-label="'Merge section ' + (index + 1) + ' and ' + (index + 2)"
                                            x-on:pointerdown.stop
                                            x-on:click.stop="merge(index)"
                                            style="position: absolute; right: 0.5rem; width: 1.5rem; height: 1.5rem; border-radius: 9999px; background: #16150f; color: #fff; font-size: 0.875rem; line-height: 1; cursor: pointer"
                                        >&times;</button>
                                    </div>
                                </template>

                                <div
                                    x-show="guide !== null && dragging === null"
                                    x-bind:style="{ top: percent(guide ?? 0) }"
                                    style="position: absolute; left: 0; right: 0; height: 0; border-top: 2px dashed var(--primary-500); pointer-events: none"
                                ></div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
