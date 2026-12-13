<?php

namespace Tests\Feature;

use App\Models\ArtistProfile;
use App\Models\ArtistTransaction;
use App\Models\Artwork;
use App\Models\Order;
use App\Models\User;
use App\Services\DemoData;
use App\Services\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The demo accounts: made from nothing, and removed without touching anything real. */
class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('originals');
        Storage::fake('public');
        $this->app->useStoragePath(sys_get_temp_dir() . '/bb-demo-test-' . uniqid());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path());
        parent::tearDown();
    }

    public function test_the_demo_is_made_and_removed_without_touching_real_data(): void
    {
        // Real data, with a log entry of its own.
        $real = Artwork::factory()->published()->create();
        $realUser = User::factory()->create();
        activity()->performedOn($realUser)->log('real history');
        $before = ['users' => User::count(), 'artworks' => Artwork::count(), 'profiles' => ArtistProfile::count(), 'log' => DB::table('activity_log')->count()];

        $demo = app(DemoData::class);
        $made = $demo->setup();
        $this->assertFileExists($demo->path('accounts.txt'));
        $this->assertStringContainsString($made['password'], file_get_contents($demo->path('accounts.txt')));
        $this->assertSame(5, User::where('email', 'like', '%@' . DemoData::DOMAIN)->count());
        $artist = ArtistProfile::where('user_id', $made['users']['artist']->id)->sole();
        $artist2 = ArtistProfile::where('user_id', $made['users']['artist2']->id)->sole();
        $this->assertSame(6, Artwork::where('artist_profile_id', $artist->id)->count());
        $this->assertSame(5, Artwork::where('artist_profile_id', $artist2->id)->count());
        $this->assertEquals(4250, app(Ledger::class)->summary($artist)['available']); // the older sale is free to withdraw
        $this->assertEquals(3400, app(Ledger::class)->summary($artist2)['available']);
        $this->assertSame(1, Order::where('user_id', $made['users']['customer']->id)->count());
        $this->assertSame('Chattogram', $made['users']['customer2']->addresses()->value('division'));
        $this->actingAs($made['users']['customer'])->get('/shop?q=Demo')->assertOk();

        // A second setup is refused while the demo exists.
        $this->expectExceptionMessage('already exists');
        try {
            $demo->setup();
        } finally {
            $demo->clean();
            $this->assertSame($before, ['users' => User::count(), 'artworks' => Artwork::count(), 'profiles' => ArtistProfile::count(), 'log' => DB::table('activity_log')->count()]);
            $this->assertSame(0, ArtistTransaction::count());
            $this->assertSame(0, Order::count());
            $this->assertNotNull($real->fresh());
            $this->assertFileDoesNotExist($demo->path('accounts.txt'));
            $this->assertSame([], $demo->clean()); // nothing left to remove
        }
    }

    public function test_reset_clears_what_was_done_but_keeps_the_accounts_and_password(): void
    {
        $real = Artwork::factory()->published()->create();
        $demo = app(DemoData::class);
        $made = $demo->setup();
        $customer = $made['users']['customer'];
        $artist = ArtistProfile::where('user_id', $made['users']['artist']->id)->sole();
        $ids = User::where('email', 'like', '%@' . DemoData::DOMAIN)->orderBy('id')->pluck('id')->all();

        // Things done during a walkthrough: a sold-out artwork, a follow, a wish, a custom artwork request.
        $first = Artwork::where('artist_profile_id', $artist->id)->first();
        $first->variants()->update(['stock' => 0]);
        DB::table('artist_follows')->insert(['user_id' => $customer->id, 'artist_profile_id' => $artist->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('wishlists')->insert(['user_id' => $customer->id, 'artwork_id' => $real->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('commission_requests')->insert(['user_id' => $customer->id, 'artist_profile_id' => $artist->id, 'brief' => 'A boat', 'budget' => 5000, 'created_at' => now(), 'updated_at' => now()]);

        $demo->reset();

        $this->assertSame($ids, User::where('email', 'like', '%@' . DemoData::DOMAIN)->orderBy('id')->pluck('id')->all()); // same accounts
        $this->assertStringContainsString($made['password'], file_get_contents($demo->path('accounts.txt')));
        $this->assertNull(Artwork::withTrashed()->find($first->id)); // old artworks replaced by fresh ones
        $this->assertSame(6, Artwork::where('artist_profile_id', $artist->id)->count());
        $this->assertSame(5, Artwork::where('artist_profile_id', $artist->id)->whereHas('variants', fn ($q) => $q->where('stock', 1))->count());
        $this->assertSame(2, Order::count()); // only the two fresh older sales
        $this->assertSame(0, DB::table('artist_follows')->count());
        $this->assertSame(0, DB::table('wishlists')->count());
        $this->assertSame(0, DB::table('commission_requests')->count());
        $this->assertEquals(4250, app(Ledger::class)->summary($artist)['available']);
        $this->assertNotNull($real->fresh());
        $this->assertNotNull($customer->addresses()->first());

        $demo->clean();
    }

    public function test_an_older_three_account_demo_gets_the_two_new_accounts_with_the_same_password(): void
    {
        $demo = app(DemoData::class);
        $made = $demo->setup();
        // As if the demo had been made before the second artist and customer existed: they no longer count as demo.
        foreach (['artist2', 'customer2'] as $key) {
            User::where('email', DemoData::EMAILS[$key])->update(['email' => $key . '-old@example.com', 'phone' => null]);
        }

        $again = $demo->setup();

        $this->assertSame(['artist2', 'customer2'], $again['added']);
        $this->assertSame($made['password'], $again['password']);
        $this->assertSame(5, User::where('email', 'like', '%@' . DemoData::DOMAIN)->count());
        $this->assertSame(5, Artwork::where('artist_profile_id', ArtistProfile::where('user_id', $again['users']['artist2']->id)->value('id'))->count());
    }

    public function test_cleaning_stops_if_a_real_customer_ordered_a_demo_artwork(): void
    {
        $demo = app(DemoData::class);
        $made = $demo->setup();
        $stranger = User::factory()->create();
        Order::where('user_id', $made['users']['customer']->id)->update(['user_id' => $stranger->id]);

        $this->expectExceptionMessage('Real customers have ordered demo artworks');
        try {
            $demo->clean();
        } finally {
            $this->assertSame(5, User::where('email', 'like', '%@' . DemoData::DOMAIN)->count()); // nothing removed
        }
    }
}
