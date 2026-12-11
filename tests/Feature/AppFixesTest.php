<?php

namespace Tests\Feature;

use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AppFixesTest extends TestCase
{
    use RefreshDatabase;

    private function png(string $name): UploadedFile
    {
        // 1x1 PNG (GD is not available for UploadedFile::fake()->image()).
        return UploadedFile::fake()->createWithContent($name, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='
        ));
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function makeArtwork(array $attrs = [], ?int $stock = 5, float $price = 1000): Artwork
    {
        $artwork = Artwork::factory()->published()->create(array_merge([
            'category_id' => Category::create(['name' => 'Water Color', 'slug' => 'water-color-' . uniqid()])->id,
        ], $attrs));
        if ($stock !== null) {
            ArtworkVariant::factory()->create(['artwork_id' => $artwork->id, 'price' => $price, 'stock' => $stock]);
        }

        return $artwork;
    }

    public function test_auth_user_is_shared_with_inertia_pages()
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('&quot;auth&quot;:{&quot;user&quot;:{&quot;id&quot;:' . $admin->id, false);
    }

    public function test_non_admin_is_redirected_from_admin_pages()
    {
        $user = User::factory()->customer()->create();

        $this->actingAs($user)->get('/admin/dashboard')
            ->assertRedirect(route('index'))
            ->assertSessionHasErrors('access');
    }

    public function test_guests_cannot_reach_admin_or_create_routes()
    {
        $this->get('/admin/items')->assertRedirect('/login');
        $this->get('/blogs/create')->assertRedirect('/login');
        $this->post('/blogs', ['title' => 'x'])->assertRedirect('/login');
        $this->get('/items/create')->assertNotFound();
        $this->post('/items', [])->assertNotFound();
    }

    public function test_invalid_sort_values_do_not_crash_admin_item_list()
    {
        $this->makeArtwork();

        $this->actingAs($this->admin())
            ->get('/admin/items?sortBy=bogus&sortOrder=foo')
            ->assertOk();

        $this->actingAs($this->admin())
            ->get('/admin/items?sortBy=price&sortOrder=asc')
            ->assertOk();
    }

    public function test_login_regenerates_session_and_redirects_admin()
    {
        $admin = User::factory()->admin()->create(['password' => 'secret123']);

        $this->post('/login', ['login' => $admin->email, 'password' => 'secret123'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);

        $this->post('/logout')->assertRedirect(route('index'));
        $this->assertGuest();
    }

    public function test_quick_sale_updates_stock_and_sold_count()
    {
        Mail::fake();
        $artwork = $this->makeArtwork();

        $this->actingAs($this->buyer())->postJson('/sell-item', ['artwork_id' => $artwork->id, 'quantity' => 2])
            ->assertOk();

        $this->assertSame(3, $artwork->mainVariant()->first()->stock);
        $this->assertSame(2, $artwork->fresh()->sold_count);
        Mail::assertSent(\App\Mail\SaleNotification::class);
    }

    public function test_sale_fails_when_stock_is_insufficient()
    {
        $artwork = $this->makeArtwork([], 1);

        $this->actingAs($this->buyer())->postJson('/sell-item', ['artwork_id' => $artwork->id, 'quantity' => 2])
            ->assertStatus(400);

        $this->assertSame(1, $artwork->mainVariant()->first()->stock);
        $this->assertSame(0, $artwork->fresh()->sold_count);
    }

    public function test_sale_survives_mail_failure()
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));
        $artwork = $this->makeArtwork();

        $this->actingAs($this->buyer())->postJson('/sell-item', ['artwork_id' => $artwork->id, 'quantity' => 1])->assertOk();
        $this->assertSame(4, $artwork->mainVariant()->first()->stock);
    }

    private function buyer(): User
    {
        return User::factory()->customer()->create();
    }

    public function test_quick_sale_needs_a_signed_in_buyer()
    {
        $artwork = $this->makeArtwork();

        $this->get("/sell-item/{$artwork->id}")->assertRedirect('/login');
        $this->postJson('/sell-item', ['artwork_id' => $artwork->id, 'quantity' => 1])->assertUnauthorized();
        $this->assertSame(5, $artwork->mainVariant()->first()->stock);
    }

    public function test_draft_artworks_cannot_be_seen_or_bought()
    {
        $artwork = Artwork::factory()->create();
        ArtworkVariant::factory()->create(['artwork_id' => $artwork->id]);

        $this->get("/art/{$artwork->slug}")->assertNotFound();
        $this->actingAs($this->buyer())->get("/sell-item/{$artwork->id}")->assertNotFound();
        $this->actingAs($this->buyer())->postJson('/sell-item', ['artwork_id' => $artwork->id, 'quantity' => 1])->assertNotFound();
    }

    public function test_item_page_works_without_media_or_stock_and_hides_artist_contacts()
    {
        $artwork = $this->makeArtwork([], null);
        $email = $artwork->artist->user->email;

        $this->get("/art/{$artwork->slug}")
            ->assertOk()
            ->assertSee(e($artwork->title), false)
            ->assertDontSee($email);
    }

    public function test_category_shows_children_and_filters_by_subcategory()
    {
        $parent = Category::create(['name' => 'Painting', 'slug' => 'painting']);
        $sub = Category::create(['name' => 'Nature', 'slug' => 'nature', 'parent_id' => $parent->id]);
        $this->makeArtwork(['title' => 'In parent', 'category_id' => $parent->id]);
        $this->makeArtwork(['title' => 'In sub', 'category_id' => $sub->id]);

        $this->get('/shop?category=painting')->assertOk()->assertSee('In parent')->assertSee('In sub');

        $this->get('/shop?category=painting&sub=nature')
            ->assertOk()
            ->assertSee('In sub')
            ->assertDontSee('In parent');
    }

    public function test_category_filters_by_orientation_and_price()
    {
        $category = Category::create(['name' => 'Sketch', 'slug' => 'sketch']);
        $this->makeArtwork(['title' => 'Tall cheap', 'category_id' => $category->id, 'orientation' => 'portrait'], 1, 500);
        $this->makeArtwork(['title' => 'Wide pricey', 'category_id' => $category->id, 'orientation' => 'landscape'], 1, 250000);

        $this->get('/shop?category=sketch&orientation=portrait')->assertSee('Tall cheap')->assertDontSee('Wide pricey');
        $this->get('/shop?category=sketch&price_min=100000&price_max=300000')->assertSee('Wide pricey')->assertDontSee('Tall cheap');
    }

    public function test_admin_can_upload_video_then_store_artwork_with_it()
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::fake('originals');
        $admin = $this->admin();
        $category = Category::create(['name' => 'Pen Sketch', 'slug' => 'pen-sketch']);
        $artist = \App\Models\ArtistProfile::factory()->approved()->create();
        $material = \App\Models\Material::create(['name' => 'Ink', 'slug' => 'ink']);

        \Illuminate\Support\Facades\Queue::fake([\App\Jobs\ProcessArtworkVideo::class]);
        if (!is_file((string) config('media-library.ffmpeg_path'))) {
            $this->markTestSkipped('FFmpeg is not installed.');
        }

        // Not a real video: refused.
        $this->actingAs($admin)->post('/admin/item/upload-video', [
            'video' => UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $clip = sys_get_temp_dir() . '/admin-clip-' . uniqid() . '.mp4';
        \Illuminate\Support\Facades\Process::run([config('media-library.ffmpeg_path'), '-v', 'error', '-y', '-f', 'lavfi', '-i', 'testsrc2=s=1280x720:d=1',
            '-c:v', 'libx264', '-preset', 'ultrafast', '-pix_fmt', 'yuv420p', $clip])->throw();
        $path = $this->actingAs($admin)
            ->post('/admin/item/upload-video', [
                'video' => new UploadedFile($clip, 'clip.mp4', 'video/mp4', null, true),
            ])
            ->assertOk()
            ->json('path');
        $this->assertMatchesRegularExpression('/^incoming\/[A-Za-z0-9]{40}\.mp4$/', $path);
        \Illuminate\Support\Facades\Storage::disk('originals')->assertExists($path); // private until processed

        $this->actingAs($admin)->post('/admin/item/store', [
            'title' => 'New art',
            'artist_profile_id' => $artist->id,
            'category_id' => $category->id,
            'price' => 1500,
            'stock' => 1,
            'description' => 'desc',
            'orientation' => 'portrait',
            'unit' => 'inch',
            'width' => 12,
            'height' => 16,
            'is_fragile' => 1,
            'material_ids' => [$material->id],
            'image' => $this->png('art.jpg'),
            'video' => $path,
        ])->assertRedirect(route('admin.item.index'))->assertSessionHasNoErrors();

        $artwork = Artwork::firstWhere('title', 'New art');
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\ProcessArtworkVideo::class);
        $this->assertFalse($artwork->has_video); // not until the shop copy is ready
        $this->assertNull($artwork->videoUrl());
        \Illuminate\Support\Facades\Storage::disk('originals')->assertMissing($path); // moved into the library
        app(\App\Services\ArtworkVideos::class)->process($artwork->getFirstMedia('video'));
        $artwork = $artwork->fresh();
        $this->assertTrue($artwork->has_video);
        $this->assertStringEndsWith('.mp4', $artwork->videoUrl());
        @unlink($clip);
        $this->assertSame('new-art', $artwork->slug);
        $this->assertTrue($artwork->is_fragile);
        $this->assertNotNull($artwork->published_at);
        $this->assertSame('1500.00', $artwork->mainVariant->price);
        $this->assertSame(['ink'], $artwork->materials->pluck('slug')->all());
        $image = $artwork->getFirstMedia('images');
        \Illuminate\Support\Facades\Storage::disk('originals')->assertExists($image->getPathRelativeToRoot());
        $this->assertStringContainsString('.webp', $artwork->imageUrl('large'));
        $this->get("/art/{$artwork->slug}")->assertOk();
    }

    public function test_artwork_store_rejects_arbitrary_video_paths_and_unapproved_artists()
    {
        $category = Category::create(['name' => 'Other', 'slug' => 'other']);
        $draftArtist = \App\Models\ArtistProfile::factory()->create();

        $this->actingAs($this->admin())->post('/admin/item/store', [
            'title' => 'x', 'price' => 1, 'stock' => 1, 'description' => 'd', 'category_id' => $category->id,
            'orientation' => 'landscape', 'unit' => 'cm', 'video' => '../../.env',
            'artist_profile_id' => $draftArtist->id,
            'image' => $this->png('a.png'),
        ])->assertSessionHasErrors(['video', 'artist_profile_id']);
    }

    public function test_admin_can_create_blog_and_gets_redirect()
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $this->actingAs($this->admin())->post('/blogs', [
            'title' => 'Hello',
            'body' => 'World',
            'image' => $this->png('b.png'),
        ])->assertRedirect(route('blogs.create'))->assertSessionHas('message');

        $this->assertDatabaseHas('blogs', ['title' => 'Hello']);
    }

    /** Deleting an order takes its payments and history with it, so a reused id never inherits them. */
    public function test_deleting_an_order_removes_its_payments_and_history()
    {
        $user = User::factory()->create();
        $order = \App\Models\Order::create([
            'number' => 'ART-TEST-1', 'user_id' => $user->id, 'email' => $user->email, 'phone' => '01712345678',
            'status' => \App\Enums\OrderStatus::Pending, 'payment_status' => \App\Enums\OrderPaymentStatus::Unpaid, 'payment_method' => 'manual_bkash',
            'subtotal' => 100, 'shipping_total' => 0, 'grand_total' => 100, 'shipping_address' => ['district' => 'Dhaka'], 'placed_at' => now(),
        ]);
        $order->payments()->create(['gateway' => 'manual_bkash', 'transaction_id' => 'TRXDELETE1', 'amount' => 100, 'status' => \App\Enums\PaymentStatus::Initiated]);
        $order->statusHistory()->create(['to_status' => 'pending', 'changed_by' => $user->id]);

        $order->delete();
        $this->assertDatabaseMissing('payments', ['transaction_id' => 'TRXDELETE1']);
        $this->assertSame(0, \App\Models\OrderStatusHistory::where('statusable_type', $order->getMorphClass())->where('statusable_id', $order->id)->count());
    }
}
