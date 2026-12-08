<?php

namespace App\Http\Controllers;

use App\Models\Author;
use App\Models\category;
use App\Models\Dimension;
use App\Models\Item;
use App\Models\Material;
use App\Models\Media;
use App\Services\ItemService;
use Illuminate\Http\Request;

class ItemController extends Controller
{
    /**
     * Sortable columns: request key => SQL column.
     */
    private const SORTABLE = [
        'id' => 'items.id',
        'name' => 'items.name',
        'price' => 'items.price',
        'created_at' => 'items.created_at',
    ];

    protected $itemService;

    public function __construct(ItemService $itemService)
    {
        $this->itemService = $itemService;
    }

    public function adminIndex(Request $request)
    {
        $query = Item::select(
            'items.id',
            'items.name',
            'items.price',
            'items.image',
            'items.description',
            'items.is_portrait',
            'categories.name as categoryName',
            'sub_categories.name as subcategoryName',
            'authors.name as authorName',
            'media.name as mediaName',
            'materials.name as materialsName',
            'dimensions.width as width',
            'dimensions.height as height'
        )
            ->leftJoin('categories', 'categories.id', '=', 'items.category_id')
            ->leftJoin('sub_categories', 'sub_categories.id', '=', 'items.subcategory_id')
            ->leftJoin('authors', 'authors.id', '=', 'items.author_id')
            ->leftJoin('media', 'media.id', '=', 'items.media_id')
            ->leftJoin('materials', 'materials.id', '=', 'items.material_id')
            ->leftJoin('dimensions', 'dimensions.id', '=', 'items.dimension_id');

        if ($request->filled('search')) {
            $query->where('items.name', 'like', '%' . $request->search . '%');
        }

        $sortBy = $request->input('sortBy', 'id');
        if (!array_key_exists($sortBy, self::SORTABLE)) {
            $sortBy = 'id';
        }
        $sortOrder = strtolower((string) $request->input('sortOrder', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query->orderBy(self::SORTABLE[$sortBy], $sortOrder);

        $allItems = $query->paginate(10)->withQueryString();

        return inertia('Admin/item-details/ItemList', [
            'adminItems' => $allItems,
            'search' => $request->search,
            'sortBy' => $sortBy,
            'sortOrder' => $sortOrder,
        ]);
    }

    public function create()
    {
        $categories = category::with('subcategories:id,name,category_id')->select('id', 'name')->get();
        return inertia('Admin/item-details/AddItem', [
            'categories' => $categories,
            'dimensions' => Dimension::select('id', 'height', 'width', 'depth')->get(),
            'authors' => Author::select('id', 'name')->get(),
            'materials' => Material::select('id', 'name')->get(),
            'media' => Media::select('id', 'name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->itemService->storeItem($request);
        return redirect()->route('admin.item.index')->with('success', 'Data saved successfully.');
    }

    public function uploadVideo(Request $request)
    {
        $path = $this->itemService->uploadVideo($request);
        return response()->json(['path' => $path, 'url' => asset('storage/' . $path)]);
    }

    public function show(Item $item)
    {
        $item->load(['category', 'material', 'media', 'author', 'author.authorRating', 'stock']);
        return inertia('ItemShow', ['item' => $item]);
    }
}
