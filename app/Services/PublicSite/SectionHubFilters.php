<?php

/**
 * SectionHubFilters
 *
 * Reads the hub filters from the query string, applies them to the
 * section query and builds the filter options with result counts.
 * One choice per category in this slice (spec clarification 4).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. fromQuery()     - resolve ?industry= &style= &color= &device=
 * 2. isFiltered()    - any filter in the query string
 * 3. baseQuery()     - published, visible sections, optional type
 * 4. apply()         - narrow a query by the active filters
 * 5. options()       - values per category with counts, zero hidden
 * 6. active()        - the active filters for the page props
 * ---------------------------------------------------------
 *
 * @see App\Http\Controllers\PublicSite\SectionHubController
 */

namespace App\Services\PublicSite;

use App\Enums\ColorBucketKind;
use App\Enums\Device;
use App\Models\ColorBucket;
use App\Models\Industry;
use App\Models\Section;
use App\Models\SectionType;
use App\Models\Style;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class SectionHubFilters
{
    public ?Industry $industry = null;

    public ?Style $style = null;

    public ?ColorBucket $color = null;

    public ?Device $device = null;

    private bool $hasQueryFilter = false;

    public function __construct(public readonly ?SectionType $type) {}

    // ──────────────────────────────────────────────
    // 1. fromQuery()
    // ──────────────────────────────────────────────
    // Values are looked up by slug. An unknown value is dropped, so a stale
    // link shows the unfiltered hub instead of an error.
    public static function fromQuery(Request $request, ?SectionType $type): self
    {
        $filters = new self($type);
        $slug = fn (string $key): ?string => is_string($request->query($key)) && $request->query($key) !== '' ? (string) $request->query($key) : null;

        $filters->hasQueryFilter = collect(['industry', 'style', 'color', 'device'])->contains(fn (string $key) => $slug($key) !== null);
        $filters->industry = ($value = $slug('industry')) ? Industry::query()->where('slug', $value)->first() : null;
        $filters->style = ($value = $slug('style')) ? Style::query()->where('slug', $value)->first() : null;
        $filters->color = ($value = $slug('color'))
            ? ColorBucket::query()->where('kind', ColorBucketKind::Hue)->where('slug', $value)->first()
            : null;
        $filters->device = ($value = $slug('device')) ? Device::tryFrom($value) : null;

        return $filters;
    }

    // ──────────────────────────────────────────────
    // 2. isFiltered()
    // ──────────────────────────────────────────────
    // Any filter in the URL makes the page noindex (FR-029), even an
    // unknown one, so search engines never index query-string variants.
    public function isFiltered(): bool
    {
        return $this->hasQueryFilter;
    }

    // ──────────────────────────────────────────────
    // 3. baseQuery()
    // ──────────────────────────────────────────────
    /** @return Builder<Section> */
    public function baseQuery(): Builder
    {
        return Section::query()
            ->publiclyVisible()
            ->when($this->type, fn (Builder $query, SectionType $type) => $query->where('sections.section_type_id', $type->id));
    }

    // ──────────────────────────────────────────────
    // 4. apply()
    // ──────────────────────────────────────────────
    // A parent industry ("Finance") matches its children too, because
    // websites are tagged with the precise child.
    /**
     * @param  Builder<Section>  $query
     * @return Builder<Section>
     */
    public function apply(Builder $query, ?string $except = null): Builder
    {
        if ($this->industry && $except !== 'industry') {
            $ids = [$this->industry->id, ...$this->industry->children()->pluck('id')->all()];
            $query->whereHas('page.website', fn (Builder $website) => $website->whereIn('industry_id', $ids));
        }

        if ($this->style && $except !== 'style') {
            $query->whereHas('styles', fn (Builder $style) => $style->whereKey($this->style->id));
        }

        if ($this->color && $except !== 'color') {
            $query->whereHas('colorBuckets', fn (Builder $bucket) => $bucket->whereKey($this->color->id));
        }

        if ($this->device && $except !== 'device') {
            $query->whereNotNull("sections.images->{$this->device->value}");
        }

        return $query;
    }

    // ──────────────────────────────────────────────
    // 5. options()
    // ──────────────────────────────────────────────
    // Each category counts with the other filters applied but not its own,
    // so picking "Blue" still shows how many results "Green" would give.
    /** @return array<string, list<array<string, mixed>>> */
    public function options(): array
    {
        return [
            'industries' => $this->industryOptions(),
            'styles' => $this->styleOptions(),
            'colors' => $this->colorOptions(),
            'devices' => $this->deviceOptions(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function industryOptions(): array
    {
        $counts = $this->apply($this->baseQuery(), except: 'industry')
            ->join('pages', 'pages.id', '=', 'sections.page_id')
            ->join('websites', 'websites.id', '=', 'pages.website_id')
            ->whereNotNull('websites.industry_id')
            ->groupBy('websites.industry_id')
            ->selectRaw('websites.industry_id as industry_id, count(*) as total')
            ->pluck('total', 'industry_id');

        return array_values(Industry::query()
            ->with('parent')
            ->whereIn('id', $counts->keys())
            ->orderBy('name')
            ->get()
            ->map(fn (Industry $industry) => [
                'slug' => $industry->slug,
                'name' => $industry->name,
                'group' => $industry->parent?->name,
                'count' => (int) $counts[$industry->id],
            ])->all());
    }

    /** @return list<array<string, mixed>> */
    private function styleOptions(): array
    {
        $counts = $this->apply($this->baseQuery(), except: 'style')
            ->join('section_style', 'section_style.section_id', '=', 'sections.id')
            ->groupBy('section_style.style_id')
            ->selectRaw('section_style.style_id as style_id, count(*) as total')
            ->pluck('total', 'style_id');

        return array_values(Style::query()
            ->whereIn('id', $counts->keys())
            ->orderBy('name')
            ->get()
            ->map(fn (Style $style) => ['slug' => $style->slug, 'name' => $style->name, 'count' => (int) $counts[$style->id]])
            ->all());
    }

    /** @return list<array<string, mixed>> */
    private function colorOptions(): array
    {
        $counts = $this->apply($this->baseQuery(), except: 'color')
            ->join('color_bucket_section', 'color_bucket_section.section_id', '=', 'sections.id')
            ->groupBy('color_bucket_section.color_bucket_id')
            ->selectRaw('color_bucket_section.color_bucket_id as bucket_id, count(distinct sections.id) as total')
            ->pluck('total', 'bucket_id');

        return array_values(ColorBucket::query()
            ->where('kind', ColorBucketKind::Hue)
            ->whereIn('id', $counts->keys())
            ->orderBy('position')
            ->get()
            ->map(fn (ColorBucket $bucket) => [
                'slug' => $bucket->slug,
                'name' => $bucket->name,
                'swatch' => $bucket->swatch,
                'count' => (int) $counts[$bucket->id],
            ])->all());
    }

    /** @return list<array<string, mixed>> */
    private function deviceOptions(): array
    {
        $options = [];

        foreach (Device::cases() as $device) {
            $count = $this->apply($this->baseQuery(), except: 'device')->whereNotNull("sections.images->{$device->value}")->count();

            if ($count > 0) {
                $options[] = ['slug' => $device->value, 'name' => ucfirst($device->value), 'count' => $count];
            }
        }

        return $options;
    }

    // ──────────────────────────────────────────────
    // 6. active()
    // ──────────────────────────────────────────────
    /** @return array{industry: array{slug: string, name: string}|null, style: array{slug: string, name: string}|null, color: array{slug: string, name: string}|null, device: array{slug: string, name: string}|null} */
    public function active(): array
    {
        return [
            'industry' => $this->industry ? ['slug' => $this->industry->slug, 'name' => $this->industry->name] : null,
            'style' => $this->style ? ['slug' => $this->style->slug, 'name' => $this->style->name] : null,
            'color' => $this->color ? ['slug' => $this->color->slug, 'name' => $this->color->name] : null,
            'device' => $this->device ? ['slug' => $this->device->value, 'name' => ucfirst($this->device->value)] : null,
        ];
    }
}
