<?php

/**
 * CollectionController
 *
 * Saved > collections (spec 009, US3): list, open, create, rename and
 * delete. Every collection is private: someone else's id answers 404.
 * Reading needs only an account (collections stay, locked, when Pro
 * ends); every change needs Pro (route middleware).
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. index()   - the person's collections with a cover and count
 * 2. show()    - one collection's visible items (locked when not Pro)
 * 3. store()   - create, optionally with a first item
 * 4. update()  - rename
 * 5. destroy() - delete with its items
 * 6. owned() / visibleItems() - helpers
 * ---------------------------------------------------------
 *
 * @see resources/js/pages/saved/index.tsx, resources/js/pages/saved/show.tsx
 */

namespace App\Http\Controllers\Saves;

use App\Http\Controllers\Controller;
use App\Http\Presenters\SavedItemPresenter;
use App\Http\Requests\Saves\CollectionRequest;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Page;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CollectionController extends Controller
{
    // ──────────────────────────────────────────────
    // 1. index()
    // ──────────────────────────────────────────────
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $collections = $user->collections()
            ->withCount(['items' => fn (Builder $query) => self::visible($query)])
            ->orderByDesc('updated_at')
            ->get();

        return Inertia::render('saved/index', [
            'locked' => ! $user->isPro(),
            'collections' => $collections->map(function (Collection $collection) {
                $latest = self::visibleItems($collection->items())->latest('id')->first();

                return [
                    'id' => $collection->id,
                    'name' => $collection->name,
                    'items_count' => (int) $collection->items_count,
                    'updated_at' => $collection->updated_at?->toIso8601String(),
                    'cover' => SavedItemPresenter::cover($latest),
                ];
            })->values()->all(),
        ]);
    }

    // ──────────────────────────────────────────────
    // 2. show()
    // ──────────────────────────────────────────────
    // Not Pro: the name and count only. The items stay on the server until
    // Pro starts again.
    public function show(Request $request, Collection $collection): Response
    {
        $user = $this->owned($request, $collection);
        $locked = ! $user->isPro();

        $items = $locked ? collect() : self::visibleItems($collection->items())->latest('id')->get();

        return Inertia::render('saved/show', [
            'locked' => $locked,
            'collection' => [
                'id' => $collection->id,
                'name' => $collection->name,
                'items_count' => $locked ? self::visibleItems($collection->items())->count() : $items->count(),
            ],
            'items' => $items->map(fn (CollectionItem $item) => SavedItemPresenter::present($item))->values()->all(),
        ]);
    }

    // ──────────────────────────────────────────────
    // 3. store()
    // ──────────────────────────────────────────────
    public function store(CollectionRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $collection = $user->collections()->create(['name' => $request->string('name')->toString()]);

        if ($item = $request->firstItem()) {
            $collection->items()->create($item);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $item ? "Saved to {$collection->name}." : "Created {$collection->name}."]);

        return back();
    }

    // ──────────────────────────────────────────────
    // 4. update()
    // ──────────────────────────────────────────────
    public function update(CollectionRequest $request, Collection $collection): RedirectResponse
    {
        $this->owned($request, $collection);
        $collection->update(['name' => $request->string('name')->toString()]);

        return back();
    }

    // ──────────────────────────────────────────────
    // 5. destroy()
    // ──────────────────────────────────────────────
    public function destroy(Request $request, Collection $collection): RedirectResponse
    {
        $this->owned($request, $collection);
        $name = $collection->name;
        $collection->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Deleted {$name}."]);

        return to_route('saved.index');
    }

    // ──────────────────────────────────────────────
    // 6. Helpers
    // ──────────────────────────────────────────────
    // 404, not 403: a stranger must not learn that the id exists.
    private function owned(Request $request, Collection $collection): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($collection->user_id === $user->id, 404);

        return $user;
    }

    /**
     * Items whose page is public and, for a section, the section too.
     *
     * @param  HasMany<CollectionItem, Collection>  $items
     * @return HasMany<CollectionItem, Collection>
     */
    public static function visibleItems(HasMany $items): HasMany
    {
        self::visible($items->getQuery());

        return $items->with(['page.website', 'page.pageType', 'section.sectionType']);
    }

    /** @param  Builder<CollectionItem>  $query */
    private static function visible(Builder $query): void
    {
        $query
            ->whereHas('page', fn (Builder $page) => $page->publiclyVisible())
            ->where(fn (Builder $inner) => $inner
                ->whereNull('section_id')
                ->orWhereHas('section', fn (Builder $section) => $section->publiclyVisible()));
    }
}
