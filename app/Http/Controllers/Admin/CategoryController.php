<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Artwork;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The shop's categories, two levels deep (needs "manage catalog"). Changes are in the activity log. */
class CategoryController extends Controller
{
    public function index()
    {
        $counts = Artwork::withTrashed()->groupBy('category_id')->selectRaw('category_id, count(*) as total')->pluck('total', 'category_id');
        $row = fn (Category $c) => [
            'id' => $c->id, 'name' => $c->name, 'name_bn' => $c->name_bn, 'slug' => $c->slug, 'parent_id' => $c->parent_id,
            'sort_order' => $c->sort_order, 'is_active' => $c->is_active, 'artworks' => (int) ($counts[$c->id] ?? 0),
        ];

        return inertia('Admin/Categories', [
            'categories' => Category::whereNull('parent_id')->with('children')->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (Category $c) => $row($c) + ['children' => $c->children->map($row)->all()]),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        // The address is made once and never changes, so links already shared keep working.
        $base = Str::limit(Str::slug($data['name']) ?: 'category', 80, '');
        $slug = $base;
        for ($i = 2; Category::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }
        Category::create($data + ['slug' => $slug]);

        return back()->with('success', __('Category added.'));
    }

    public function update(Request $request, Category $category)
    {
        $data = $this->validated($request, $category);
        if ($data['parent_id'] && $category->children()->exists()) {
            throw ValidationException::withMessages(['parent_id' => __('This category has subcategories, so it can\'t go under another one.')]);
        }
        $category->update($data);

        return back()->with('success', __('Category saved.'));
    }

    public function destroy(Category $category)
    {
        // Artworks would be left without a category, so only an empty one can go. Others can be switched off.
        if ($category->children()->exists() || Artwork::withTrashed()->where('category_id', $category->id)->exists()) {
            throw ValidationException::withMessages(['category' => __('This category has artworks or subcategories. Switch it off instead.')]);
        }
        $category->delete();

        return back()->with('success', __('Category removed.'));
    }

    private function validated(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('categories')->where('parent_id', $request->input('parent_id'))->ignore($category?->id)],
            'name_bn' => ['nullable', 'string', 'max:60'],
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->whereNull('parent_id'), Rule::notIn([$category?->id ?? 0])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['required', 'boolean'],
        ]);

        return ['parent_id' => $data['parent_id'] ?? null, 'sort_order' => $data['sort_order'] ?? 0, 'name_bn' => $data['name_bn'] ?? null] + $data;
    }
}
