<?php

namespace Database\Seeders;

use App\Models\Author;
use App\Models\Blog;
use App\Models\category;
use App\Models\Dimension;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\Material;
use App\Models\Media;
use App\Models\SubCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Demo catalogue built from the artwork images in public/images.
 * Safe to run more than once: rows are matched by name and not duplicated.
 * Users are not touched.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 */
class DemoDataSeeder extends Seeder
{
    public function run()
    {
        // Lookups
        $categories = [
            'Pen Sketch' => ['Nature', 'Village Life'],
            'Water Color' => ['Nature', 'Spiritual'],
            'Mixed Media' => ['Flowers', 'Countryside'],
        ];
        $cat = [];
        $sub = [];
        foreach ($categories as $name => $subs) {
            $cat[$name] = category::firstOrCreate(['name' => $name]);
            foreach ($subs as $subName) {
                $sub[$name][$subName] = SubCategory::firstOrCreate([
                    'name' => $subName,
                    'category_id' => $cat[$name]->id,
                ]);
            }
        }

        $media = [];
        foreach (['Paper', 'Canvas', 'Board'] as $name) {
            $media[$name] = Media::firstOrCreate(['name' => $name]);
        }
        $materials = [];
        foreach (['Ink', 'Watercolor', 'Acrylic'] as $name) {
            $materials[$name] = Material::firstOrCreate(['name' => $name]);
        }
        $dims = [];
        foreach ([[12, 16], [16, 20], [24, 36]] as [$w, $h]) {
            $dims["{$w}x{$h}"] = Dimension::firstOrCreate(
                ['width' => $w, 'height' => $h],
                ['depth' => null]
            );
        }

        // Fictional demo artists
        $authors = [
            'Rafi Ahmed' => Author::firstOrCreate(
                ['email' => 'rafi.ahmed@example.test'],
                ['name' => 'Rafi Ahmed', 'phone' => '01700000001']
            ),
            'Nila Rahman' => Author::firstOrCreate(
                ['email' => 'nila.rahman@example.test'],
                ['name' => 'Nila Rahman', 'phone' => '01700000002']
            ),
        ];

        // Items: [name, image, category, subcategory, price, portrait, media, material, dimension, author, stock, video]
        $items = [
            ['Bamboo Grove', '/images/art/sketch/bamboo.png', 'Pen Sketch', 'Nature', 1200, true, 'Paper', 'Ink', '12x16', 'Rafi Ahmed', 5, null],
            ['Boat at the Bay', '/images/art/sketch/boat-at-bay.png', 'Pen Sketch', 'Village Life', 1500, false, 'Paper', 'Ink', '16x20', 'Rafi Ahmed', 3, null],
            ['Sunny Home', '/images/art/sketch/sunny-home.png', 'Pen Sketch', 'Village Life', 1100, false, 'Paper', 'Ink', '12x16', 'Rafi Ahmed', 2, null],
            ['Two Boats', '/images/art/sketch/two-boat.png', 'Pen Sketch', 'Village Life', 1300, false, 'Paper', 'Ink', '16x20', 'Rafi Ahmed', 4, null],
            ['Wild Flowers', '/images/art/sketch/wild-flowers.png', 'Pen Sketch', 'Nature', 900, true, 'Paper', 'Ink', '12x16', 'Rafi Ahmed', 0, null],
            ['Tree Root', '/images/art/water-color/tree-root.png', 'Water Color', 'Nature', 2200, true, 'Paper', 'Watercolor', '16x20', 'Nila Rahman', 6, '/videoes/random/baby_with_busket.mp4'],
            ['Temple in the Field', '/images/art/water-color/temple.png', 'Water Color', 'Spiritual', 2500, false, 'Paper', 'Watercolor', '24x36', 'Nila Rahman', 2, null],
            ['Swan Bird', '/images/art/water-color/swan.png', 'Water Color', 'Nature', 1800, true, 'Paper', 'Watercolor', '16x20', 'Nila Rahman', 5, null],
            ['Togor with Green Leaf', '/images/random/togor.jpg', 'Mixed Media', 'Flowers', 950, true, 'Canvas', 'Acrylic', '12x16', 'Nila Rahman', 7, null],
            ['Hanging Flowers', '/images/random/joba.jpg', 'Mixed Media', 'Flowers', 1050, true, 'Canvas', 'Acrylic', '12x16', 'Nila Rahman', 1, null],
            ['Field Crop', '/images/random/field_crop.jpg', 'Mixed Media', 'Countryside', 1400, false, 'Board', 'Acrylic', '16x20', 'Rafi Ahmed', 4, null],
            ['Sweet Home', '/images/random/home_ground.jpg', 'Mixed Media', 'Countryside', 1600, false, 'Board', 'Acrylic', '24x36', 'Rafi Ahmed', 3, null],
        ];

        foreach ($items as [$name, $image, $catName, $subName, $price, $portrait, $mediaName, $materialName, $dim, $authorName, $stock, $video]) {
            $item = Item::firstOrCreate(['name' => $name], [
                'image' => $image,
                'video' => $video,
                'price' => $price,
                'description' => "{$name}: an original {$catName} artwork on {$mediaName}, created with {$materialName}.",
                'category_id' => $cat[$catName]->id,
                'subcategory_id' => $sub[$catName][$subName]->id,
                'is_portrait' => $portrait,
                'media_id' => $media[$mediaName]->id,
                'material_id' => $materials[$materialName]->id,
                'dimension_id' => $dims[$dim]->id,
                'author_id' => $authors[$authorName]->id,
            ]);
            ItemStock::firstOrCreate(['item_id' => $item->id], ['quantity' => $stock]);
        }

        // Blogs: images are served from storage/app/public, so copy them there.
        $blogs = [
            ['The Quiet Art of Pen Sketching', '/images/art/sketch/boat-at-bay.png',
                'Pen sketching teaches patience. Every line is permanent, so you learn to look twice and draw once. In this post we walk through how a simple river scene comes together, from the first horizon line to the final cross-hatching on the boats.'],
            ['Why Water Color Feels Alive', '/images/art/water-color/swan.png',
                'Water color is unpredictable, and that is exactly its charm. Pigment and water move in ways you cannot fully control, which gives every painting a soft, living quality. Here are a few tips for keeping your colours clean and your paper happy.'],
            ['Finding Art in Everyday Places', '/images/random/field_crop.jpg',
                'A field after harvest, a flower hanging by the gate, a familiar home in the afternoon light: some of the best subjects are the ones we walk past every day. This post collects a few of the everyday scenes behind our latest collection.'],
        ];
        foreach ($blogs as [$title, $source, $body]) {
            $stored = 'images/blog/' . basename($source);
            if (!Storage::disk('public')->exists($stored) && file_exists(public_path($source))) {
                Storage::disk('public')->put($stored, file_get_contents(public_path($source)));
            }
            Blog::firstOrCreate(['title' => $title], ['image' => $stored, 'body' => $body]);
        }
    }
}
