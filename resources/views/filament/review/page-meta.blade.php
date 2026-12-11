{{--
    page-meta

    The page's own head tags, read-only in review (spec 006, US6): meta
    description, Open Graph title and text, and our stored copy of the OG
    image. The editor sees what the site says about itself while naming
    and typing the page.

    Table of Contents:
    1. Data  - values and the image URL
    2. List  - one row per value, the image last

    Used by: App\Filament\Resources\Pages\Schemas\PageReviewForm::pageFields()
--}}
@php
    // ──────────────────────────────────────────────
    // 1. Data
    // ──────────────────────────────────────────────
    $rows = array_filter([
        'Meta description' => $page?->meta_description,
        'OG title' => $page?->og_title,
        'OG description' => $page?->og_description,
    ]);
    $image = $page?->og_image ? \App\Http\Presenters\PublicImage::url($page->og_image['path']) : null;
@endphp

{{-- 2. List --}}
@if ($rows === [] && $image === null)
    <p style="font-size: 0.875rem; opacity: 0.7">
        {{ $page?->meta_checked_at ? 'This page has no meta description or OG tags.' : 'Meta tags not read yet. Run php artisan pages:fetch-meta.' }}
    </p>
@else
    <dl style="display: grid; gap: 0.5rem; font-size: 0.875rem">
        @foreach ($rows as $label => $value)
            <div>
                <dt style="opacity: 0.7">{{ $label }}</dt>
                <dd style="margin: 0">{{ $value }}</dd>
            </div>
        @endforeach
        @if ($image)
            <div>
                <dt style="opacity: 0.7">OG image</dt>
                <dd style="margin: 0.25rem 0 0">
                    <img src="{{ $image }}" alt="OG image of this page" loading="lazy"
                         style="display: block; width: 100%; max-width: 24rem; height: auto; border-radius: 0.5rem; border: 1px solid rgba(127, 127, 127, 0.3)">
                </dd>
            </div>
        @endif
    </dl>
@endif
