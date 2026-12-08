<?php

namespace App\Http\Controllers;

use App\Http\Resources\ArtworkResource;
use App\Models\Artwork;
use App\Models\Category;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index(Request $request, Category $category)
    {
        // A subcategory page shows its own artworks; a top category also shows its children's.
        $categoryIds = $request->filled('subcategory_id')
            ? $category->children()->whereKey($request->integer('subcategory_id'))->pluck('id')->all()
            : $category->familyIds();

        $query = Artwork::published()
            ->with(['mainVariant', 'media', 'artist.media', 'artist.user.media'])
            ->whereIn('category_id', $categoryIds);

        if (in_array($request->input('orientation'), ['portrait', 'landscape', 'square'], true)) {
            $query->where('orientation', $request->input('orientation'));
        }
        if ($request->filled('price_min') && $request->filled('price_max')) {
            $query->whereHas('mainVariant', fn ($q) => $q->whereBetween('price', [
                (float) $request->price_min, (float) $request->price_max,
            ]));
        }

        $artworks = $query->latest('published_at')->paginate(12)->withQueryString();

        return inertia('Category', [
            'items' => ArtworkResource::collection($artworks)->response()->getData(true),
            'category' => ['id' => $category->id, 'name' => $category->translated('name'), 'slug' => $category->slug],
            'filters' => $request->only('subcategory_id', 'orientation', 'price_min', 'price_max'),
        ]);
    }
}
