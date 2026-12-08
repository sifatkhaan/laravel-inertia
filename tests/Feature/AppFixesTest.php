<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\category;
use App\Models\Item;
use App\Models\ItemStock;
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
        return User::factory()->create(['role' => 'admin']);
    }

    private function makeItem(array $attrs = [], ?int $stock = 5): Item
    {
        $category = category::create(['name' => 'Water Color']);
        $item = Item::create(array_merge([
            'name' => 'Painting',
            'price' => 1000,
            'description' => 'desc',
            'category_id' => $category->id,
            'is_portrait' => false,
        ], $attrs));
        if ($stock !== null) {
            ItemStock::create(['item_id' => $item->id, 'quantity' => $stock]);
        }
        return $item;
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
        $user = User::factory()->create(['role' => 'user']);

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
        $this->makeItem();

        $this->actingAs($this->admin())
            ->get('/admin/items?sortBy=bogus&sortOrder=foo')
            ->assertOk();

        $this->actingAs($this->admin())
            ->get('/admin/items?sortBy=price&sortOrder=asc')
            ->assertOk();
    }

    public function test_login_regenerates_session_and_redirects_admin()
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => bcrypt('secret123')]);

        $this->post('/login', ['email' => $admin->email, 'password' => 'secret123'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);

        $this->post('/logout')->assertRedirect(route('index'));
        $this->assertGuest();
    }

    public function test_sale_records_total_for_all_units_and_updates_stock()
    {
        Mail::fake();
        $author = Author::create(['name' => 'A', 'phone' => '1', 'email' => 'a@example.test']);
        $item = $this->makeItem(['author_id' => $author->id]);

        $this->postJson('/sell-item', ['item_id' => $item->id, 'quantity' => 2])
            ->assertOk();

        $this->assertDatabaseHas('sales', ['item_id' => $item->id, 'quantity' => 2, 'total_price' => 2000]);
        $this->assertDatabaseHas('item_stocks', ['item_id' => $item->id, 'quantity' => 3]);
        $this->assertDatabaseHas('author_ratings', ['author_id' => $author->id, 'rating' => 1]);
    }

    public function test_sale_fails_when_stock_is_insufficient()
    {
        $item = $this->makeItem([], 1);

        $this->postJson('/sell-item', ['item_id' => $item->id, 'quantity' => 2])
            ->assertStatus(400);

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseHas('item_stocks', ['item_id' => $item->id, 'quantity' => 1]);
    }

    public function test_sale_survives_mail_failure()
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));
        $author = Author::create(['name' => 'A', 'phone' => '1', 'email' => 'a@example.test']);
        $item = $this->makeItem(['author_id' => $author->id]);

        $this->postJson('/sell-item', ['item_id' => $item->id, 'quantity' => 1])->assertOk();
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_item_image_urls_point_to_the_right_place()
    {
        $this->assertSame('/storage/images/random/a.jpg', (new Item(['image' => 'images/random/a.jpg']))->image_url);
        $this->assertSame('/images/art/b.png', (new Item(['image' => '/images/art/b.png']))->image_url);
        $this->assertSame('http://x.test/v.mp4', (new Item(['video' => 'http://x.test/v.mp4']))->video_url);
        $this->assertNull((new Item())->image_url);
    }

    public function test_item_page_works_without_author_media_or_stock()
    {
        $item = $this->makeItem([], null);

        $this->get("/items/{$item->id}")->assertOk();
    }

    public function test_category_filters_by_subcategory()
    {
        $item = $this->makeItem();
        $sub = \App\Models\SubCategory::create(['name' => 'Nature', 'category_id' => $item->category_id]);
        $match = Item::create([
            'name' => 'In sub', 'price' => 500, 'description' => 'd',
            'category_id' => $item->category_id, 'subcategory_id' => $sub->id, 'is_portrait' => true,
        ]);

        $this->get("/category/{$item->category_id}?subcategory_id={$sub->id}")
            ->assertOk()
            ->assertSee('In sub')
            ->assertDontSee('&quot;name&quot;:&quot;Painting&quot;', false);
    }

    public function test_admin_can_upload_video_then_store_item_with_it()
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $admin = $this->admin();
        $category = category::create(['name' => 'Pen Sketch']);

        $path = $this->actingAs($admin)
            ->post('/admin/item/upload-video', [
                'video' => \Illuminate\Http\UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4'),
            ])
            ->assertOk()
            ->json('path');
        $this->assertStringStartsWith('videos/', $path);

        $this->actingAs($admin)->post('/admin/item/store', [
            'name' => 'New art',
            'price' => 1500,
            'image' => $this->png('art.jpg'),
            'description' => 'desc',
            'category_id' => $category->id,
            'is_portrait' => 1,
            'video' => $path,
        ])->assertRedirect(route('admin.item.index'))->assertSessionHasNoErrors();

        $item = Item::firstWhere('name', 'New art');
        $this->assertSame($path, $item->video);
        $this->assertStringStartsWith('images/art/sketch/', $item->image);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($item->image);
    }

    public function test_item_store_rejects_arbitrary_video_paths()
    {
        $category = category::create(['name' => 'Other']);

        $this->actingAs($this->admin())->post('/admin/item/store', [
            'name' => 'x', 'price' => 1, 'description' => 'd', 'category_id' => $category->id,
            'is_portrait' => 0, 'video' => '../../.env',
            'image' => $this->png('a.png'),
        ])->assertSessionHasErrors('video');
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
}
