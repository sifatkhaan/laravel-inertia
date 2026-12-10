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
        $artist = $made['users']['artist'];
        $this->assertSame(6, Artwork::where('artist_profile_id', $artist->id)->count());
        $this->assertEquals(4250, app(Ledger::class)->summary($artist)['available']); // the older sale is free to withdraw
        $this->assertSame(1, Order::where('user_id', $made['users']['customer']->id)->count());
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
            $this->assertSame(3, User::where('email', 'like', '%@' . DemoData::DOMAIN)->count()); // nothing removed
        }
    }
}
