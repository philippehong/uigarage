<?php

/**
 * PageResultRequest
 *
 * Validates a whole page result from the station before anything is
 * saved: every list value must exist and every box must sit inside the
 * master it points at.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. rules()        - shape and bounds of the JSON body
 * 2. after()        - checks that need the database: list values, masters, boxes
 * 3. checkBoxes()   - one section's boxes against the page's captures
 * 4. result()       - the validated body in the typed shape the writer reads
 * 5. meta()         - head tags, trimmed to the column sizes (spec 006 US6)
 * ---------------------------------------------------------
 *
 * @see specs/001-first-real-slice/contracts/station-api.md "POST /pages/{page}/result"
 */

namespace App\Http\Requests\Station;

use App\Enums\Device;
use App\Models\Capture;
use App\Models\ColorBucket;
use App\Models\Page;
use App\Models\PageType;
use App\Models\SectionType;
use App\Models\Style;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

class PageResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // ──────────────────────────────────────────────
    // 1. rules()
    // ──────────────────────────────────────────────
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $devices = implode(',', array_map(fn (Device $device) => $device->value, Device::cases()));

        return [
            'title' => ['nullable', 'string', 'max:255'],
            'page_type' => ['nullable', 'string', 'max:64'],
            'is_truncated' => ['sometimes', 'boolean'],
            'tagger' => ['nullable', 'array'],
            'tagger.driver' => ['nullable', 'string', 'max:32'],
            'tagger.model' => ['nullable', 'string', 'max:64'],
            'tagger.prompt_version' => ['nullable', 'string', 'max:32'],

            // Fonts that draw the page's text (spec 006). Optional, so an
            // older station keeps working.
            // Head tags are the site's own text, so they are trimmed in
            // meta() rather than refused: a long description must never
            // cost us the whole page.
            'meta' => ['sometimes', 'nullable', 'array'],
            'meta.description' => ['nullable', 'string', 'max:20000'],
            'meta.og_title' => ['nullable', 'string', 'max:20000'],
            'meta.og_description' => ['nullable', 'string', 'max:20000'],
            'meta.og_image' => ['nullable', 'string', 'max:20000'],
            'meta.h1' => ['nullable', 'string', 'max:20000'],
            'fonts' => ['sometimes', 'array', 'max:20'],
            'fonts.*.family' => ['required', 'string', 'max:120'],
            'fonts.*.role' => ['required', 'string', 'in:heading,body,button,code,other'],
            'fonts.*.weights' => ['sometimes', 'array', 'max:12'],
            'fonts.*.weights.*' => ['integer', 'between:1,1000'],
            'fonts.*.uses' => ['sometimes', 'integer', 'min:0'],
            'fonts.*.source' => ['nullable', 'string', 'in:google,adobe,fontshare,bunny,self_hosted,system,unknown'],
            'fonts.*.file_host' => ['nullable', 'string', 'max:255'],
            'fonts.*.uncertain' => ['sometimes', 'boolean'],
            // CSS generic family at the end of the stack (spec 012). Older
            // stations do not send it; anything unexpected is dropped later.
            'fonts.*.fallback' => ['nullable', 'string', 'max:40'],

            'sections' => ['required', 'array', 'min:1', 'max:60'],
            'sections.*.position' => ['required', 'integer', 'min:1', 'distinct'],
            'sections.*.section_type' => ['required', 'string', 'max:64'],
            'sections.*.title' => ['nullable', 'string', 'max:255'],
            'sections.*.description' => ['nullable', 'string', 'max:2000'],
            'sections.*.layout_notes' => ['nullable', 'string', 'max:2000'],
            'sections.*.landmark' => ['nullable', 'string', 'in:header,nav,main,section,footer,form,aside,div'],
            // Box keys must be known devices, so a typo such as "desktp"
            // fails validation instead of being stored silently.
            'sections.*.boxes' => ['required', 'array', 'min:1', 'array:'.$devices],
            'sections.*.boxes.*' => ['array:x,y,width,height'],
            'sections.*.boxes.*.x' => ['required', 'integer', 'min:0'],
            'sections.*.boxes.*.y' => ['required', 'integer', 'min:0'],
            'sections.*.boxes.*.width' => ['required', 'integer', 'min:1'],
            'sections.*.boxes.*.height' => ['required', 'integer', 'min:1'],
            'sections.*.styles' => ['sometimes', 'array', 'max:3'],
            'sections.*.styles.*' => ['string', 'max:64'],
            'sections.*.keywords' => ['sometimes', 'array', 'max:15'],
            'sections.*.keywords.*' => ['string', 'max:40'],
            'sections.*.palette' => ['sometimes', 'array', 'max:6'],
            'sections.*.palette.*.hex' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sections.*.palette.*.share' => ['required', 'numeric', 'between:0,1'],
            'sections.*.colors' => ['sometimes', 'array'],
            'sections.*.colors.background' => ['nullable', 'string', 'max:32'],
            'sections.*.colors.accent' => ['nullable', 'string', 'max:32'],
            'sections.*.colors.tones' => ['sometimes', 'array', 'max:2'],
            'sections.*.colors.tones.*' => ['string', 'max:32'],
            // The words on screen (structured_data.text) feed text search;
            // station/lib/text.mjs caps them at 5,000. Checked by a closure,
            // because a rule on a child key would make validated() keep
            // only that child and drop the rest of structured_data.
            'sections.*.structured_data' => ['nullable', 'array', function (string $attribute, mixed $value, Closure $fail) {
                $text = is_array($value) ? ($value['text'] ?? null) : null;
                if ($text !== null && (! is_string($text) || mb_strlen($text) > 5000)) {
                    $fail('The section text must be a string of at most 5,000 characters.');
                }
            }],
            'sections.*.uncertain_fields' => ['sometimes', 'array'],
            'sections.*.uncertain_fields.*' => ['string', 'in:section_type,title,description,styles,keywords,colors,layout_notes'],
        ];
    }

    // ──────────────────────────────────────────────
    // 2. after()
    // ──────────────────────────────────────────────
    // One query per list, not one per section, so a 60-section page costs
    // the same few queries as a 5-section page.
    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Page $page */
            $page = $this->route('page');
            $sections = collect((array) $this->input('sections'));

            $pageType = $this->input('page_type');
            if (is_string($pageType) && ! PageType::where('slug', $pageType)->exists()) {
                $validator->errors()->add('page_type', "Unknown page type \"{$pageType}\".");
            }

            $this->checkKnown($validator, $sections->pluck('section_type'), SectionType::class, 'section_type', 'section type');
            $this->checkKnown($validator, $sections->pluck('styles')->flatten(), Style::class, 'styles', 'style');
            $this->checkKnown(
                $validator,
                $sections->pluck('colors')->map(fn ($colors) => [
                    $colors['background'] ?? null,
                    $colors['accent'] ?? null,
                    ...($colors['tones'] ?? []),
                ])->flatten()->filter(),
                ColorBucket::class,
                'colors',
                'colour bucket',
            );

            $captures = $page->captures()->get()->keyBy(fn (Capture $capture) => $capture->device->value);

            foreach ($sections as $index => $section) {
                $this->checkBoxes($validator, $index, (array) $section['boxes'], $captures);
            }
        }];
    }

    // Adds one error per unknown slug, naming it, so the station log says
    // exactly which list value is missing.
    /**
     * @param  Collection<int, mixed>  $slugs
     * @param  class-string<SectionType|Style|ColorBucket>  $modelClass
     */
    private function checkKnown(Validator $validator, Collection $slugs, string $modelClass, string $key, string $label): void
    {
        $wanted = $slugs->filter(fn ($slug) => is_string($slug))->unique()->values();

        if ($wanted->isEmpty()) {
            return;
        }

        $known = $modelClass::query()->whereIn('slug', $wanted)->pluck('slug');

        foreach ($wanted->diff($known) as $unknown) {
            $validator->errors()->add("sections.{$key}", "Unknown {$label} \"{$unknown}\".");
        }
    }

    // ──────────────────────────────────────────────
    // 3. checkBoxes()
    // ──────────────────────────────────────────────
    // Boxes are CSS px. A box needs a master for its device, and must fit
    // inside it: x + width within the CSS width, y + height within the CSS
    // height (image height divided by density).
    /**
     * @param  array<string, array{x: int, y: int, width: int, height: int}>  $boxes
     * @param  Collection<string, Capture>  $captures
     */
    private function checkBoxes(Validator $validator, int $index, array $boxes, Collection $captures): void
    {
        foreach ($boxes as $device => $box) {
            $capture = $captures->get($device);

            if ($capture === null) {
                $validator->errors()->add("sections.{$index}.boxes.{$device}", "No {$device} master was uploaded for this page.");

                continue;
            }

            $fitsWidth = $capture->css_width >= $box['x'] + $box['width'];
            $fitsHeight = $capture->cssHeight() >= $box['y'] + $box['height'];

            if (! $fitsWidth || ! $fitsHeight) {
                $validator->errors()->add("sections.{$index}.boxes.{$device}", "The {$device} box is outside the master.");
            }
        }
    }

    // ──────────────────────────────────────────────
    // 4. result()
    // ──────────────────────────────────────────────
    // Builds the writer's input field by field from validated data, so the
    // writer works with a known shape and never sees unvalidated keys.
    /**
     * @return array{sections: list<array<string, mixed>>, title: string|null, page_type: string|null, is_truncated: bool, tagger: array{driver: string|null, model: string|null, prompt_version: string|null}, fonts: list<array{family: string, role: string, weights?: list<int>, uses?: int, source?: string|null, file_host?: string|null, uncertain?: bool, fallback?: string|null}>|null, meta: array{description: string|null, og_title: string|null, og_description: string|null, og_image: string|null, h1: string|null}|null}
     */
    public function result(): array
    {
        $sections = [];
        foreach ((array) $this->validated('sections', []) as $section) {
            $sections[] = (array) $section;
        }

        // null (not sent) is different from [] (sent, no fonts): the writer
        // works fonts out from the sections only when nothing was sent.
        $fonts = null;
        if ($this->has('fonts')) {
            $fonts = [];
            foreach ((array) $this->validated('fonts', []) as $font) {
                $font = (array) $font;
                $fonts[] = [
                    'family' => (string) $font['family'],
                    'role' => (string) $font['role'],
                    'weights' => array_values(array_map('intval', (array) ($font['weights'] ?? []))),
                    'uses' => (int) ($font['uses'] ?? 0),
                    'source' => isset($font['source']) ? (string) $font['source'] : null,
                    'file_host' => isset($font['file_host']) ? (string) $font['file_host'] : null,
                    'uncertain' => (bool) ($font['uncertain'] ?? false),
                    'fallback' => isset($font['fallback']) ? (string) $font['fallback'] : null,
                ];
            }
        }

        return [
            'sections' => $sections,
            'fonts' => $fonts,
            'meta' => $this->meta(),
            'title' => $this->filled('title') ? (string) $this->validated('title') : null,
            'page_type' => $this->filled('page_type') ? (string) $this->validated('page_type') : null,
            'is_truncated' => $this->boolean('is_truncated'),
            'tagger' => [
                'driver' => $this->filled('tagger.driver') ? (string) $this->validated('tagger.driver') : null,
                'model' => $this->filled('tagger.model') ? (string) $this->validated('tagger.model') : null,
                'prompt_version' => $this->filled('tagger.prompt_version') ? (string) $this->validated('tagger.prompt_version') : null,
            ],
        ];
    }

    // ──────────────────────────────────────────────
    // 5. meta()
    // ──────────────────────────────────────────────
    // null when the station sent no meta (older builds), so the writer keeps
    // what the page had. Text is cut to the 500-character columns; an image
    // address is kept only when it is a web address that fits its column.
    /** @return array{description: string|null, og_title: string|null, og_description: string|null, og_image: string|null, h1: string|null}|null */
    private function meta(): ?array
    {
        if (! is_array($this->input('meta'))) {
            return null;
        }

        $text = function (string $key): ?string {
            $value = trim((string) $this->validated("meta.{$key}", ''));

            return $value === '' ? null : mb_substr($value, 0, 500);
        };

        $image = trim((string) $this->validated('meta.og_image', ''));
        $imageIsUsable = $image !== ''
            && strlen($image) <= 2048
            && preg_match('#^https?://#i', $image) === 1;

        return [
            'description' => $text('description'),
            'og_title' => $text('og_title'),
            'og_description' => $text('og_description'),
            'og_image' => $imageIsUsable ? $image : null,
            'h1' => $text('h1'),
        ];
    }
}
