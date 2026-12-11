<?php

namespace App\Services;

use App\Enums\ArtistStatus;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\Category;
use App\Models\Material;
use App\Models\Tag;
use App\Support\Bangladesh;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The shop's filters and sorts (step 2.6). Everything in the address bar is read through a fixed list of allowed
 * values, so a shared link always works and nothing typed into the URL reaches the database as SQL or widens what
 * is shown: only published artworks by approved artists are ever listed.
 */
class Catalog
{
    public const PER_PAGE = 24;

    /** 'relevance' (best match) is the default while searching, 'newest' otherwise. */
    public const SORTS = ['relevance', 'newest', 'price_asc', 'price_desc', 'popular', 'rating'];

    /** How many of each kind the search box suggests while typing. */
    public const SUGGEST = ['artworks' => 6, 'artists' => 3, 'categories' => 3];

    public const SIZES = ['small', 'medium', 'large'];

    public const ORIENTATIONS = ['portrait', 'landscape', 'square'];

    public const COLORS = ['red', 'orange', 'yellow', 'green', 'blue', 'purple', 'pink', 'brown', 'black', 'white', 'grey'];

    public const EDITIONS = ['original', 'print'];

    public const SHIP_DAYS = [3, 7, 14];

    public const RATINGS = [3, 4];

    private const MAX_PRICE = 100000000;

    private const MAX_CHOICES = 20;

    private const MAX_WORDS = 5;

    /**
     * The filters in the request, cleaned. Unknown values are dropped rather than refused, so an old link still opens.
     *
     * @return array<string, mixed>
     */
    public function filters(Request $request): array
    {
        $priceMin = $this->price($request->input('price_min'));
        $priceMax = $this->price($request->input('price_max'));
        if ($priceMin !== null && $priceMax !== null && $priceMin > $priceMax) {
            [$priceMin, $priceMax] = [$priceMax, $priceMin];
        }
        $ship = (int) $request->input('ship');
        $rating = (int) $request->input('rating');

        $q = $this->searchText($request->input('q'));
        $sort = $request->input('sort');
        $defaultSort = $q ? 'relevance' : 'newest';

        return array_filter([
            'q' => $q,
            'kind' => $this->choices($request->input('kind'), Artwork::KINDS),
            'material' => $this->slugs($request->input('material')),
            'style' => $this->slugs($request->input('style')),
            'subject' => $this->slugs($request->input('subject')),
            'size' => $this->choices($request->input('size'), self::SIZES),
            'orientation' => $this->choices($request->input('orientation'), self::ORIENTATIONS),
            'color' => $this->choices($request->input('color'), self::COLORS),
            'artist' => $this->slugs($request->input('artist')),
            'district' => $this->choices($request->input('district'), Bangladesh::districts(), lower: false),
            'edition' => in_array($request->input('edition'), self::EDITIONS, true) ? $request->input('edition') : null,
            'framed' => in_array($request->input('framed'), ['yes', 'no'], true) ? $request->input('framed') : null,
            'available' => in_array($request->input('available'), ['in_stock', 'sold'], true) ? $request->input('available') : null,
            'sale' => $request->input('sale') === '1' ? '1' : null,
            'rating' => in_array($rating, self::RATINGS, true) ? $rating : null,
            'ship' => in_array($ship, self::SHIP_DAYS, true) ? $ship : null,
            'price_min' => $priceMin,
            'price_max' => $priceMax,
            'sort' => in_array($sort, self::SORTS, true) && $sort !== $defaultSort && ($sort !== 'relevance' || $q) ? $sort : null,
        ], fn ($value) => $value !== null && $value !== []);
    }

    /**
     * Published artworks matching the filters, sorted.
     *
     * @param  int[]|null  $categoryIds  null for the whole shop
     */
    public function query(array $f, ?array $categoryIds = null): Builder
    {
        $edition = $f['edition'] ?? null;
        // Price, stock and "on sale" look at the variants that can be bought (originals, prints, or either).
        $buyable = fn ($q) => $q->where('is_active', true)->when($edition, fn ($q) => $q->where('type', $edition));

        $query = Artwork::published()
            ->when($categoryIds !== null, fn ($q) => $q->whereIn('category_id', $categoryIds))
            ->when($f['q'] ?? null, fn ($q, $text) => $this->search($q, $text))
            ->when($f['kind'] ?? null, fn ($q, $v) => $q->whereIn('kind', $v))
            ->when($f['size'] ?? null, fn ($q, $v) => $q->whereIn('size_class', $v))
            ->when($f['orientation'] ?? null, fn ($q, $v) => $q->whereIn('orientation', $v))
            ->when($f['color'] ?? null, fn ($q, $v) => $q->whereIn('color_family', $v))
            ->when($f['material'] ?? null, fn ($q, $v) => $q->whereHas('materials', fn ($m) => $m->whereIn('slug', $v)))
            ->when($f['style'] ?? null, fn ($q, $v) => $q->whereHas('tags', fn ($t) => $t->where('type', 'style')->whereIn('slug', $v)))
            ->when($f['subject'] ?? null, fn ($q, $v) => $q->whereHas('tags', fn ($t) => $t->where('type', 'subject')->whereIn('slug', $v)))
            ->when($f['artist'] ?? null, fn ($q, $v) => $q->whereHas('artist', fn ($a) => $a->whereIn('slug', $v)))
            ->when($f['district'] ?? null, fn ($q, $v) => $q->whereHas('artist', fn ($a) => $a->whereIn('district', $v)))
            ->when(($f['framed'] ?? null) !== null, fn ($q) => $q->where('is_framed', $f['framed'] === 'yes'))
            ->when($f['rating'] ?? null, fn ($q, $v) => $q->where('rating_count', '>', 0)->where('rating_avg', '>=', $v))
            ->when($f['ship'] ?? null, fn ($q, $v) => $q->where('ready_to_ship_days', '<=', $v))
            ->whereHas('variants', $buyable)
            // The cheapest print still for sale, so a sold original with prints doesn't look sold out (step 5.5).
            ->withMin(['variants as prints_from' => fn ($v) => $v->where('type', 'print')->where('is_active', true)->where('stock', '>', 0)], 'price')
            ->when(isset($f['price_min']) || isset($f['price_max']), fn ($q) => $q->whereHas('variants', fn ($v) => $buyable($v)
                ->when(isset($f['price_min']), fn ($v) => $v->where('price', '>=', $f['price_min']))
                ->when(isset($f['price_max']), fn ($v) => $v->where('price', '<=', $f['price_max']))))
            ->when($f['sale'] ?? null, fn ($q) => $q->whereHas('variants', fn ($v) => $buyable($v)
                ->whereNotNull('compare_at_price')->whereColumn('compare_at_price', '>', 'price')))
            ->when(($f['available'] ?? null) === 'in_stock', fn ($q) => $q->whereHas('variants', fn ($v) => $buyable($v)->where('stock', '>', 0)))
            ->when(($f['available'] ?? null) === 'sold', fn ($q) => $q->whereDoesntHave('variants', fn ($v) => $buyable($v)->where('stock', '>', 0)));

        $price = DB::table('artwork_variants')->selectRaw('min(price)')->whereColumn('artwork_variants.artwork_id', 'artworks.id')
            ->where('is_active', true)->when($edition, fn ($q) => $q->where('type', $edition));

        match ($f['sort'] ?? (isset($f['q']) ? 'relevance' : 'newest')) {
            'relevance' => isset($f['q']) ? $this->byRelevance($query, $f['q'])->orderByDesc('published_at') : $query->orderByDesc('published_at'),
            'price_asc' => $query->orderBy($price, 'asc'),
            'price_desc' => $query->orderBy($price, 'desc'),
            'popular' => $query->orderByDesc('sold_count')->orderByDesc('views_count')->orderByDesc('rating_count'),
            'rating' => $query->orderByDesc('rating_avg')->orderByDesc('rating_count'),
            default => $query->orderByDesc('published_at'),
        };

        return $query->orderByDesc('artworks.id');
    }

    /**
     * What the filter panel offers: only choices that have at least one artwork here, with how many.
     * Cached for a few minutes per page (the shop or one category); the language is part of the key.
     *
     * @param  int[]|null  $categoryIds
     */
    public function options(?array $categoryIds = null): array
    {
        $key = 'catalog-options:' . app()->getLocale() . ':' . ($categoryIds === null ? 'all' : md5(implode(',', $categoryIds)));

        return Cache::remember($key, now()->addMinutes(5), function () use ($categoryIds) {
            $ids = Artwork::published()->when($categoryIds !== null, fn ($q) => $q->whereIn('category_id', $categoryIds))->select('artworks.id');
            $in = fn ($q) => $q->whereIn('artworks.id', $ids);
            $count = fn (string $column) => Artwork::whereIn('id', $ids)->whereNotNull($column)
                ->selectRaw("{$column} as value, count(*) as total")->groupBy($column)->pluck('total', 'value');
            $ordered = fn (array $allowed, $counts) => collect($allowed)->filter(fn ($v) => isset($counts[$v]))
                ->map(fn ($v) => ['value' => $v, 'count' => (int) $counts[$v]])->values()->all();
            $tags = fn (string $type) => Tag::where('type', $type)->whereHas('artworks', $in)->withCount(['artworks' => $in])->orderBy('name')->get()
                ->map(fn (Tag $t) => ['value' => $t->slug, 'label' => $t->translated('name'), 'count' => $t->artworks_count])->all();

            $artists = ArtistProfile::where('status', ArtistStatus::Approved)
                ->whereHas('artworks', $in)->withCount(['artworks' => $in])
                ->orderBy('display_name')->get(['id', 'display_name', 'slug', 'district']);
            $prices = DB::table('artwork_variants')->whereIn('artwork_id', $ids)->where('is_active', true)
                ->selectRaw('min(price) as low, max(price) as high')->first();

            return [
                'kind' => $ordered(Artwork::KINDS, $count('kind')),
                'size' => $ordered(self::SIZES, $count('size_class')),
                'orientation' => $ordered(self::ORIENTATIONS, $count('orientation')),
                'color' => $ordered(self::COLORS, $count('color_family')),
                'material' => Material::whereHas('artworks', $in)->withCount(['artworks' => $in])->orderBy('name')->get()
                    ->map(fn (Material $m) => ['value' => $m->slug, 'label' => $m->translated('name'), 'count' => $m->artworks_count])->all(),
                'style' => $tags('style'),
                'subject' => $tags('subject'),
                'artist' => $artists->map(fn (ArtistProfile $a) => ['value' => $a->slug, 'label' => $a->display_name, 'count' => $a->artworks_count])->all(),
                'district' => $artists->whereNotNull('district')->groupBy('district')
                    ->map(fn ($group, $district) => ['value' => $district, 'label' => Bangladesh::districtName($district), 'count' => $group->sum('artworks_count')])
                    ->sortBy('label')->values()->all(),
                'edition' => DB::table('artwork_variants')->whereIn('artwork_id', $ids)->where('is_active', true)
                    ->distinct()->pluck('type')->intersect(self::EDITIONS)->values()->all(),
                'price' => [
                    'min' => (int) floor((float) ($prices->low ?? 0) / 100) * 100,
                    'max' => (int) ceil((float) ($prices->high ?? 0) / 100) * 100,
                ],
            ];
        });
    }

    /**
     * Every word must appear somewhere: the title or description (Bangla or English), the artist's name, the
     * collection, a medium, style or subject. Words are matched as plain text (% and _ have no special meaning).
     */
    private function search(Builder $query, string $text): void
    {
        $words = array_slice(array_unique(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY)), 0, self::MAX_WORDS);
        foreach ($words as $word) {
            $like = '%' . addcslashes($word, '%_\\') . '%';
            $named = fn ($q) => $q->where('name', 'like', $like)->orWhere('name_bn', 'like', $like);
            $query->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('title_bn', 'like', $like)
                ->orWhere('description', 'like', $like)->orWhere('description_bn', 'like', $like)
                ->orWhereHas('artist', fn ($a) => $a->where('display_name', 'like', $like))
                ->orWhereHas('category', $named)
                ->orWhereHas('materials', $named)
                ->orWhereHas('tags', $named));
        }
    }

    /**
     * Best match first: work that can still be bought, then a title that starts with the words, then a title that
     * contains them, then the artist's name, then everything else that matched (description, medium, subject…).
     */
    private function byRelevance(Builder $query, string $text): Builder
    {
        $phrase = addcslashes(mb_strtolower($text), '%_\\');
        $artist = DB::table('artist_profiles')->select(DB::raw(1))->whereColumn('artist_profiles.id', 'artworks.artist_profile_id')
            ->whereRaw('lower(display_name) like ?', ['%' . $phrase . '%']);
        $inStock = DB::table('artwork_variants')->select(DB::raw(1))->whereColumn('artwork_variants.artwork_id', 'artworks.id')
            ->where('is_active', true)->where('stock', '>', 0);

        return $query
            ->orderByRaw('case when exists (' . $inStock->toSql() . ') then 0 else 1 end', $inStock->getBindings())
            ->orderByRaw('case when lower(artworks.title) like ? or lower(artworks.title_bn) like ? then 0
                when lower(artworks.title) like ? or lower(artworks.title_bn) like ? then 1
                when exists (' . $artist->toSql() . ') then 2 else 3 end',
                [$phrase . '%', $phrase . '%', '%' . $phrase . '%', '%' . $phrase . '%', ...$artist->getBindings()]);
    }

    /**
     * What the search box shows while someone types: the best-matching artworks, artists and collections.
     * Only public things; the browser prints every value as plain text.
     */
    public function suggest(string $text): array
    {
        $artworks = Artwork::published()->with(['mainVariant', 'media', 'artist'])
            ->tap(fn ($q) => $this->search($q, $text))
            ->tap(fn ($q) => $this->byRelevance($q, $text))
            ->orderByDesc('published_at')->limit(self::SUGGEST['artworks'])->get();

        $words = array_slice(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY), 0, self::MAX_WORDS);
        $likeAll = function ($query, array $columns) use ($words) {
            foreach ($words as $word) {
                $like = '%' . addcslashes($word, '%_\\') . '%';
                $query->where(function ($w) use ($columns, $like) {
                    foreach ($columns as $column) {
                        $w->orWhere($column, 'like', $like);
                    }
                });
            }
        };

        $artists = ArtistProfile::where('status', ArtistStatus::Approved)->whereNotNull('slug')
            ->whereHas('artworks', fn ($q) => $q->published())
            ->tap(fn ($q) => $likeAll($q, ['display_name']))
            ->withCount(['artworks' => fn ($q) => $q->published()])
            ->orderByDesc('artworks_count')->limit(self::SUGGEST['artists'])->get();

        $categories = Category::where('is_active', true)->tap(fn ($q) => $likeAll($q, ['name', 'name_bn']))
            ->with('parent:id,name,name_bn')->orderByRaw('parent_id is not null')->orderBy('id')
            ->limit(self::SUGGEST['categories'])->get();

        return [
            'artworks' => $artworks->map(fn (Artwork $a) => [
                'title' => $a->translated('title'),
                'artist' => $a->artist?->display_name,
                'url' => $a->publicUrl(false),
                'image' => $a->imageUrl('thumb'),
                'price' => $a->mainVariant?->price,
                'sold_out' => !$a->mainVariant || $a->mainVariant->stock < 1,
            ])->values()->all(),
            'artists' => $artists->map(fn (ArtistProfile $a) => [
                'name' => $a->display_name,
                'url' => route('artists.show', $a->slug, false),
                'count' => $a->artworks_count,
            ])->values()->all(),
            'categories' => $categories->map(fn (Category $c) => [
                'name' => $c->translated('name'),
                'parent' => $c->parent?->translated('name'),
                'url' => $c->parent_id ? '/category/' . $c->parent_id . '?subcategory_id=' . $c->id : '/category/' . $c->id,
            ])->values()->all(),
        ];
    }

    /** What the visitor typed, tidied: one line, at most 80 characters, no control characters. */
    public function searchText(mixed $value): ?string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            return null;
        }
        $text = trim(preg_replace('/[\p{Cc}\s]+/u', ' ', $value) ?? '');

        return $text === '' ? null : mb_substr($text, 0, 80);
    }

    // ---------------------------------------------------------------------------------------------

    /** "a,b" or ["a", "b"] → the allowed values among them, each once. */
    private function choices(mixed $value, array $allowed, bool $lower = true): array
    {
        return collect($this->list($value))->map(fn ($v) => $lower ? strtolower($v) : $v)
            ->filter(fn ($v) => in_array($v, $allowed, true))->unique()->take(self::MAX_CHOICES)->values()->all();
    }

    /** Slugs only (lowercase letters, digits and dashes), for lists that live in the database. */
    private function slugs(mixed $value): array
    {
        return collect($this->list($value))->map(fn ($v) => strtolower($v))
            ->filter(fn ($v) => strlen($v) <= 80 && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $v))
            ->unique()->take(self::MAX_CHOICES)->values()->all();
    }

    /** @return string[] */
    private function list(mixed $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value, self::MAX_CHOICES * 2);
        }

        return is_array($value) ? array_values(array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', $value), 'strlen')) : [];
    }

    private function price(mixed $value): ?int
    {
        if (!is_scalar($value) || !preg_match('/^\d{1,9}$/', (string) $value)) {
            return null;
        }

        return min((int) $value, self::MAX_PRICE);
    }
}
