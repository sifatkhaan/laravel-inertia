<?php

use App\Support\RolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Copies the old shop data into the marketplace tables:
 *   sub_categories            -> categories (children, parent_id)
 *   authors                   -> users (artist role) + artist_profiles (approved)
 *   items + item_stocks       -> artworks (same id, so /items/{id} links keep working) + artwork_variants
 *   media / dimensions        -> artworks.surface / width, height, depth (inches)
 *   materials (one per item)  -> artwork_material pivot
 *   sales                     -> completed orders + shipments + order_items
 * The old tables are dropped by the next migration.
 */
return new class extends Migration
{
    private array $categoryIdForSub = [];

    private array $artistIdForAuthor = [];

    private ?int $houseArtistId = null;

    public function up(): void
    {
        if (!Schema::hasTable('items')) {
            return;
        }

        DB::transaction(function () {
            RolesAndPermissions::sync();
            $this->moveSubcategories();
            $this->moveAuthors();
            $this->moveItems();
            $this->moveSales();
        });
    }

    public function down(): void
    {
        // Rolled back together with the next migration, which restores nothing:
        // restore storage/app/backups/before-step-0.4.sql instead.
    }

    private function moveSubcategories(): void
    {
        foreach (DB::table('sub_categories')->orderBy('id')->get() as $sub) {
            $this->categoryIdForSub[$sub->id] = DB::table('categories')->insertGetId([
                'parent_id' => $sub->category_id,
                'name' => $sub->name,
                'slug' => $this->uniqueSlug('categories', $sub->name),
                'created_at' => $sub->created_at ?? now(),
                'updated_at' => $sub->updated_at ?? now(),
            ]);
        }
    }

    private function moveAuthors(): void
    {
        foreach (DB::table('authors')->orderBy('id')->get() as $author) {
            $email = filter_var(trim((string) $author->email), FILTER_VALIDATE_EMAIL)
                ?: "author-{$author->id}@legacy.invalid";
            $userId = DB::table('users')->where('email', $email)->value('id')
                ?? $this->createUser($author->name, $email, $author->phone, $author->image);

            $this->artistIdForAuthor[$author->id] = $this->createArtistProfile($userId, $author->name);
        }
    }

    /** Owner of old items that had no author. */
    private function houseArtist(): int
    {
        if ($this->houseArtistId === null) {
            $userId = $this->createUser('Borno Bilash Collection', 'collection@borno-bilash.invalid', null, null);
            $this->houseArtistId = $this->createArtistProfile($userId, 'Borno Bilash Collection');
        }

        return $this->houseArtistId;
    }

    private function createUser(string $name, string $email, ?string $phone, ?string $image): int
    {
        $phone = trim((string) $phone) ?: null;
        if ($phone && DB::table('users')->where('phone', $phone)->exists()) {
            $phone = null;
        }

        return DB::table('users')->insertGetId([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'image' => $image,
            // Nobody knows this password; the artist sets one with "forgot password".
            'password' => Hash::make(Str::random(40)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createArtistProfile(int $userId, string $name): int
    {
        $roleId = DB::table('roles')->where('name', 'artist')->where('guard_name', 'web')->value('id');
        DB::table('model_has_roles')->insertOrIgnore([
            'role_id' => $roleId, 'model_type' => 'App\\Models\\User', 'model_id' => $userId,
        ]);

        return DB::table('artist_profiles')->insertGetId([
            'user_id' => $userId,
            'slug' => $this->uniqueSlug('artist_profiles', $name),
            'display_name' => $name,
            'status' => 'approved',
            'reviewed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function moveItems(): void
    {
        $surfaces = DB::table('media')->pluck('name', 'id')
            ->map(fn ($name) => in_array($s = Str::lower(trim($name)), ['paper', 'canvas', 'board', 'wood', 'metal'], true) ? $s : 'other');
        $dimensions = DB::table('dimensions')->get()->keyBy('id');
        $categoryNames = DB::table('categories')->pluck('name', 'id');

        foreach (DB::table('items')->orderBy('id')->get() as $item) {
            $dimension = $dimensions[$item->dimension_id] ?? null;
            $createdAt = $item->created_at ?? now();

            DB::table('artworks')->insert([
                'id' => $item->id,
                'artist_profile_id' => $this->artistIdForAuthor[$item->author_id] ?? $this->houseArtist(),
                'category_id' => $this->categoryIdForSub[$item->subcategory_id] ?? $item->category_id,
                'title' => $item->name,
                'slug' => $this->uniqueSlug('artworks', $item->name),
                'description' => $item->description,
                'kind' => Str::contains(Str::lower($categoryNames[$item->category_id] ?? ''), 'sketch') ? 'sketch' : 'painting',
                'surface' => $surfaces[$item->media_id] ?? null,
                'width' => $dimension?->width,
                'height' => $dimension?->height,
                'depth' => $dimension?->depth,
                'unit' => 'inch',
                'orientation' => $item->is_portrait ? 'portrait' : 'landscape',
                'status' => 'approved',
                'reviewed_at' => now(),
                'published_at' => $createdAt,
                'image_path' => $item->image,
                'video_path' => $item->video,
                'has_video' => !empty($item->video),
                'created_at' => $createdAt,
                'updated_at' => $item->updated_at ?? $createdAt,
            ]);

            DB::table('artwork_variants')->insert([
                'artwork_id' => $item->id,
                'type' => 'original',
                'label' => 'Original',
                'price' => $item->price,
                'stock' => max(0, (int) DB::table('item_stocks')->where('item_id', $item->id)->sum('quantity')),
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            if ($item->material_id) {
                DB::table('artwork_material')->insertOrIgnore(['artwork_id' => $item->id, 'material_id' => $item->material_id]);
            }
        }
    }

    private function moveSales(): void
    {
        foreach (DB::table('sales')->orderBy('id')->get() as $sale) {
            $artwork = DB::table('artworks')->find($sale->item_id);
            if (!$artwork) {
                continue;
            }
            $variantId = DB::table('artwork_variants')->where('artwork_id', $artwork->id)->value('id');
            $at = $sale->created_at ?? now();
            $total = $sale->total_price;
            $quantity = max(1, (int) $sale->quantity);

            $orderId = DB::table('orders')->insertGetId([
                'number' => sprintf('LEGACY-%05d', $sale->id),
                'phone' => '',
                'status' => 'completed',
                'payment_status' => 'paid',
                'payment_method' => 'cod',
                'subtotal' => $total,
                'grand_total' => $total,
                'shipping_address' => json_encode(['note' => 'Imported from the old sales table']),
                'placed_at' => $at,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
            $shipmentId = DB::table('shipments')->insertGetId([
                'order_id' => $orderId,
                'artist_profile_id' => $artwork->artist_profile_id,
                'status' => 'completed',
                'courier' => 'manual',
                'declared_value' => $total,
                'completed_at' => $at,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
            DB::table('order_items')->insert([
                'order_id' => $orderId,
                'shipment_id' => $shipmentId,
                'artwork_variant_id' => $variantId,
                'artist_profile_id' => $artwork->artist_profile_id,
                'title' => $artwork->title,
                'unit_price' => round($total / $quantity, 2),
                'quantity' => $quantity,
                'line_total' => $total,
                'commission_rate' => 0, // the old shop took no commission
                'commission_amount' => 0,
                'artist_earning' => $total,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
            DB::table('artworks')->where('id', $artwork->id)->increment('sold_count', $quantity);
        }
    }

    private function uniqueSlug(string $table, string $text): string
    {
        $base = Str::slug($text) ?: Str::lower(Str::random(6));
        $slug = $base;
        for ($i = 2; DB::table($table)->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
};
