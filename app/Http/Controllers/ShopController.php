<?php

namespace App\Http\Controllers;

use App\Http\Resources\ArtworkResource;
use App\Models\Category;
use App\Services\Catalog;
use App\Support\Seo;
use Illuminate\Http\Request;

/** The shop: every artwork for sale, or one category's, with filters and sorting (step 2.6). */
class ShopController extends Controller
{
    public function index(Request $request, Catalog $catalog)
    {
        return $this->page($request, $catalog, null);
    }

    public function category(Request $request, Category $category, Catalog $catalog)
    {
        abort_unless($category->is_active, 404);

        return $this->page($request, $catalog, $category);
    }

    private function page(Request $request, Catalog $catalog, ?Category $category)
    {
        $filters = $catalog->filters($request);
        $subcategory = null;
        $categoryIds = null;
        if ($category) {
            // A top category also shows its subcategories' artworks; ?subcategory_id= narrows it to one of them.
            $subcategory = $request->filled('subcategory_id')
                ? $category->children()->where('is_active', true)->whereKey($request->integer('subcategory_id'))->first()
                : null;
            $categoryIds = $subcategory ? [$subcategory->id] : $category->familyIds();
        }

        $artworks = $catalog->query($filters, $categoryIds)
            ->with(['mainVariant', 'media', 'artist.media', 'artist.user.media'])
            ->paginate(Catalog::PER_PAGE)
            ->withQueryString();

        $name = $category ? ($subcategory ?? $category)->translated('name') : __('All artworks');
        $base = $category ? route('categories.index', $category->id) . ($subcategory ? '?subcategory_id=' . $subcategory->id : '') : route('shop');
        $seo = Seo::make([
            'title' => isset($filters['q']) ? __('Search: :q', ['q' => $filters['q']]) : $name,
            'description' => __(':name: original art by artists from Bangladesh, delivered to your door.', ['name' => $name]),
            'image' => $artworks->first()?->imageUrl('large'),
            // Filtered and sorted copies point search engines to the plain list; search results aren't listed at all.
            'url' => $base,
            'noindex' => isset($filters['q']),
        ]);

        return inertia('Shop', [
            'items' => ArtworkResource::collection($artworks)->response()->getData(true),
            'filters' => $filters,
            'options' => $catalog->options($categoryIds),
            'category' => $category ? [
                'id' => $category->id,
                'name' => $category->translated('name'),
                'slug' => $category->slug,
                'subcategory' => $subcategory ? ['id' => $subcategory->id, 'name' => $subcategory->translated('name')] : null,
            ] : null,
        ])->withViewData('seo', $seo);
    }
}
