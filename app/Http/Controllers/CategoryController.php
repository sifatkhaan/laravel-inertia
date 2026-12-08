<?php

namespace App\Http\Controllers;

use App\Models\category;
use App\Models\Item;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index(Request $request, $categoryId)
    {
        $category = category::findOrFail($categoryId);
        $query = Item::where('category_id', $categoryId);

        if ($request->filled('subcategory_id')) {
            $query->where('subcategory_id', $request->subcategory_id);
        }
        if ($request->filled('isPortrait')) {
            $query->where('is_portrait', $request->boolean('isPortrait'));
        }
        if ($request->filled('price_min') && $request->filled('price_max')) {
            $query->whereBetween('price', [(float) $request->price_min, (float) $request->price_max]);
        }

        $items = $query->latest()->paginate(4)->withQueryString();

        return inertia('Category', [
            'items' => $items,
            'category' => $category,
            'filters' => $request->only('subcategory_id', 'isPortrait', 'price_min', 'price_max'),
        ]);
    }
}
