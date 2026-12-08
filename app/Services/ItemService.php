<?php

namespace App\Services;

use App\Models\category;
use App\Models\Item;
use Illuminate\Http\Request;

class ItemService
{
    public function storeItem(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'image' => 'required|image|mimes:jpeg,png,jpg,gif|max:6048',
            'description' => 'required|string',
            'category_id' => 'required|exists:categories,id',
            'is_portrait' => 'required|boolean',
            // Path returned by uploadVideo() (the video is uploaded separately first).
            'video' => ['nullable', 'string', 'max:255', 'regex:/^videos\/[\w\-.]+$/'],
            'subcategory_id' => 'nullable|exists:sub_categories,id',
            'media_id' => 'nullable|exists:media,id',
            'material_id' => 'nullable|exists:materials,id',
            'dimension_id' => 'nullable|exists:dimensions,id',
            'author_id' => 'nullable|exists:authors,id',
        ]);

        $categoryName = category::where('id', $request->category_id)->value('name');
        $folderPath = match ($categoryName) {
            'Pen Sketch' => 'images/art/sketch',
            'Water Color' => 'images/art/water-color',
            default => 'images/random',
        };

        $fileName = time() . '_' . $request->file('image')->hashName();
        $validated['image'] = $request->file('image')->storeAs($folderPath, $fileName, 'public');

        return Item::create($validated);
    }

    /**
     * Store an uploaded video on the public disk and return its relative path.
     */
    public function uploadVideo(Request $request): string
    {
        $request->validate([
            'video' => 'required|file|mimes:mp4,mov,avi|max:302400',
        ]);

        return $request->file('video')->store('videos', 'public');
    }
}
