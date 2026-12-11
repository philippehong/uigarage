{{--
    section-crop

    A preview of one section, cut from the master with CSS only, so the
    editor sees the section next to its tags without any image processing.

    Table of Contents:
    1. Data    - first device the section has a box on
    2. Preview - the master shifted inside a box of the section's size

    Used by: App\Filament\Resources\Pages\Schemas\PageReviewForm
--}}
@php
    // ──────────────────────────────────────────────
    // 1. Data
    // ──────────────────────────────────────────────
    $device = $section?->devices()[0] ?? null;
    $box = $device ? $section->box($device) : null;
    $capture = $device ? $page?->capture($device) : null;
@endphp

{{-- Anchor for the master preview: clicking a box there scrolls here. --}}
<span id="review-section-{{ $section?->id }}" style="display: block; scroll-margin-top: 6rem"></span>

@if ($box === null || $capture === null)
    <p style="font-size: 0.875rem; opacity: 0.7">No preview for this section.</p>
@else
    {{-- 2. Preview --}}
    {{-- Vertical margins in percent are relative to the width, so the same
         maths works for left and top. The image is the full page width
         divided by the section width. --}}
    <div style="max-width: 720px; max-height: 20rem; overflow: hidden; border-radius: 0.75rem; border: 1px solid rgba(127, 127, 127, 0.25)">
        <div style="position: relative; overflow: hidden; aspect-ratio: {{ $box['width'] }} / {{ $box['height'] }}">
            <img
                src="{{ route('review.master', ['page' => $page, 'device' => $device->value]) }}"
                alt="Section {{ $section->position + 1 }} preview"
                loading="lazy"
                style="display: block; max-width: none; width: {{ $capture->css_width / $box['width'] * 100 }}%; margin-left: -{{ $box['x'] / $box['width'] * 100 }}%; margin-top: -{{ $box['y'] / $box['width'] * 100 }}%;"
            >
        </div>
    </div>
@endif
