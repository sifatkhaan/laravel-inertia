<?php

namespace Database\Seeders;

use App\Enums\ArtistStatus;
use App\Enums\ArtworkStatus;
use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\Blog;
use App\Models\Category;
use App\Models\Material;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Demo marketplace built from the artwork images in public/images:
 * two fictional artists, categories with subcategories, materials, 12 artworks, 3 blog posts.
 * Safe to run more than once: rows are matched by slug or email and not duplicated.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'Pen Sketch' => ['পেন স্কেচ', ['Nature', 'Village Life']],
            'Water Color' => ['জলরং', ['Nature', 'Spiritual']],
            'Mixed Media' => ['মিশ্র মাধ্যম', ['Flowers', 'Countryside']],
        ];
        $childNamesBn = ['Nature' => 'প্রকৃতি', 'Village Life' => 'গ্রামের জীবন', 'Spiritual' => 'আধ্যাত্মিক',
            'Flowers' => 'ফুল', 'Countryside' => 'গ্রামবাংলা'];
        $sub = [];
        foreach ($categories as $name => [$nameBn, $children]) {
            $parent = $this->withBangla(Category::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name]), $nameBn);
            foreach ($children as $child) {
                $sub[$name][$child] = $this->withBangla(Category::firstOrCreate(
                    ['parent_id' => $parent->id, 'name' => $child],
                    ['slug' => $this->freeSlug(Category::class, Str::slug("{$name} {$child}"))],
                ), $childNamesBn[$child] ?? null);
            }
        }

        $materials = [];
        foreach (['Ink' => 'কালি', 'Watercolor' => 'জলরং', 'Acrylic' => 'অ্যাক্রিলিক'] as $name => $nameBn) {
            $materials[$name] = $this->withBangla(Material::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name]), $nameBn);
        }

        // Fictional demo artists (they set a password with "forgot password").
        $artists = [
            'Rafi Ahmed' => $this->artist('Rafi Ahmed', 'rafi.ahmed@example.test', 'Chattogram', 'Pen-and-ink scenes of rivers, boats and village life.'),
            'Nila Rahman' => $this->artist('Nila Rahman', 'nila.rahman@example.test', 'Dhaka', 'Soft watercolors of birds, flowers and quiet places.'),
        ];

        // [title, image, category, subcategory, price, orientation, surface, material, [width, height], artist, stock, video]
        $artworks = [
            ['Bamboo Grove', '/images/art/sketch/bamboo.png', 'Pen Sketch', 'Nature', 1200, 'portrait', 'paper', 'Ink', [12, 16], 'Rafi Ahmed', 5, null],
            ['Boat at the Bay', '/images/art/sketch/boat-at-bay.png', 'Pen Sketch', 'Village Life', 1500, 'landscape', 'paper', 'Ink', [16, 20], 'Rafi Ahmed', 3, null],
            ['Sunny Home', '/images/art/sketch/sunny-home.png', 'Pen Sketch', 'Village Life', 1100, 'landscape', 'paper', 'Ink', [12, 16], 'Rafi Ahmed', 2, null],
            ['Two Boats', '/images/art/sketch/two-boat.png', 'Pen Sketch', 'Village Life', 1300, 'landscape', 'paper', 'Ink', [16, 20], 'Rafi Ahmed', 4, null],
            ['Wild Flowers', '/images/art/sketch/wild-flowers.png', 'Pen Sketch', 'Nature', 900, 'portrait', 'paper', 'Ink', [12, 16], 'Rafi Ahmed', 0, null],
            ['Tree Root', '/images/art/water-color/tree-root.png', 'Water Color', 'Nature', 2200, 'portrait', 'paper', 'Watercolor', [16, 20], 'Nila Rahman', 6, '/videoes/random/baby_with_busket.mp4'],
            ['Temple in the Field', '/images/art/water-color/temple.png', 'Water Color', 'Spiritual', 2500, 'landscape', 'paper', 'Watercolor', [24, 36], 'Nila Rahman', 2, null],
            ['Swan Bird', '/images/art/water-color/swan.png', 'Water Color', 'Nature', 1800, 'portrait', 'paper', 'Watercolor', [16, 20], 'Nila Rahman', 5, null],
            ['Togor with Green Leaf', '/images/random/togor.jpg', 'Mixed Media', 'Flowers', 950, 'portrait', 'canvas', 'Acrylic', [12, 16], 'Nila Rahman', 7, null],
            ['Hanging Flowers', '/images/random/joba.jpg', 'Mixed Media', 'Flowers', 1050, 'portrait', 'canvas', 'Acrylic', [12, 16], 'Nila Rahman', 1, null],
            ['Field Crop', '/images/random/field_crop.jpg', 'Mixed Media', 'Countryside', 1400, 'landscape', 'board', 'Acrylic', [16, 20], 'Rafi Ahmed', 4, null],
            ['Sweet Home', '/images/random/home_ground.jpg', 'Mixed Media', 'Countryside', 1600, 'landscape', 'board', 'Acrylic', [24, 36], 'Rafi Ahmed', 3, null],
        ];

        // Bangla titles, shown on Bangla pages.
        $banglaTitles = [
            'Bamboo Grove' => 'বাঁশঝাড়',
            'Boat at the Bay' => 'উপসাগরে নৌকা',
            'Sunny Home' => 'রোদেলা বাড়ি',
            'Two Boats' => 'দুটি নৌকা',
            'Wild Flowers' => 'বুনো ফুল',
            'Tree Root' => 'গাছের শিকড়',
            'Temple in the Field' => 'মাঠের মাঝে মন্দির',
            'Swan Bird' => 'রাজহাঁস',
            'Togor with Green Leaf' => 'সবুজ পাতায় টগর',
            'Hanging Flowers' => 'ঝুলন্ত জবা',
            'Field Crop' => 'মাঠের ফসল',
            'Sweet Home' => 'মধুর বাড়ি',
        ];

        foreach ($artworks as [$title, $image, $catName, $subName, $price, $orientation, $surface, $material, [$width, $height], $artistName, $stock, $video]) {
            $artwork = Artwork::where('slug', Str::slug($title))->first();
            if ($artwork) {
                // Earlier runs: only add the Bangla title if it is missing.
                if (blank($artwork->title_bn)) {
                    $artwork->update(['title_bn' => $banglaTitles[$title] ?? null]);
                }
                continue;
            }

            $artwork = new Artwork([
                'artist_profile_id' => $artists[$artistName]->id,
                'category_id' => $sub[$catName][$subName]->id,
                'title' => $title,
                'title_bn' => $banglaTitles[$title] ?? null,
                'slug' => Str::slug($title),
                'description' => "{$title}: an original {$catName} artwork on {$surface}, created with {$material}.",
                'kind' => $catName === 'Pen Sketch' ? 'sketch' : 'painting',
                'surface' => $surface,
                'width' => $width,
                'height' => $height,
                'unit' => 'inch',
                'orientation' => $orientation,
                'has_video' => false, // set when the queue has made the shop copy
            ]);
            $artwork->forceFill(['status' => ArtworkStatus::Approved, 'reviewed_at' => now(), 'published_at' => now()])->save();
            $artwork->variants()->create(['type' => 'original', 'label' => 'Original', 'price' => $price, 'stock' => $stock]);
            $artwork->materials()->sync([$materials[$material]->id]);

            // Copies of the files in public/; resized versions are made by the queue.
            foreach (['images' => $image, 'video' => $video] as $collection => $path) {
                if ($path && is_file(public_path(ltrim($path, '/')))) {
                    $media = $artwork->addMedia(public_path(ltrim($path, '/')))->preservingOriginal()->toMediaCollection($collection);
                    if ($collection === 'video') {
                        app(\App\Services\ArtworkVideos::class)->markProcessing($media);
                        \App\Jobs\ProcessArtworkVideo::dispatch($media);
                    }
                }
            }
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

    private function artist(string $name, string $email, string $district, string $bio): ArtistProfile
    {
        $user = User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => Str::random(40)]);
        $user->assignRole(Role::Artist->value);

        $profile = ArtistProfile::firstOrNew(['user_id' => $user->id]);
        if (!$profile->exists) {
            $profile->fill(['slug' => $this->freeSlug(ArtistProfile::class, Str::slug($name)), 'display_name' => $name, 'district' => $district, 'bio' => $bio]);
            $profile->forceFill(['user_id' => $user->id, 'status' => ArtistStatus::Approved, 'reviewed_at' => now()])->save();
        }

        return $profile;
    }

    /** Adds the Bangla name when a row (also from an earlier run) has none. */
    private function withBangla(Category|Material $row, ?string $nameBn): Category|Material
    {
        if ($nameBn && blank($row->name_bn)) {
            $row->update(['name_bn' => $nameBn]);
        }

        return $row;
    }

    /** @param class-string<\Illuminate\Database\Eloquent\Model> $model */
    private function freeSlug(string $model, string $base): string
    {
        $slug = $base;
        for ($i = 2; $model::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
