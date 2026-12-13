<?php

namespace App\Services;

use App\Enums\ArtistStatus;
use App\Enums\ArtworkStatus;
use App\Enums\Role;
use App\Models\ArtistProfile;
use App\Models\ArtistRegistration;
use App\Models\ArtistTransaction;
use App\Models\ArtistVerification;
use App\Models\Artwork;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\PayoutMethod;
use App\Models\Refund;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Models\User;
use App\Models\ViewingAppointment;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Demo accounts for walking through the whole shop by hand: one admin, two artists and two customers. Each
 * artist has their own artworks and one finished older sale (so a withdrawal can be tried at once). Nothing
 * existing is changed. reset() clears every order, payment and message made with them but keeps the accounts;
 * clean() removes the accounts too.
 *
 * Demo emails use the reserved ".test" domain: they are never sent, but saved under storage/app/demo/emails
 * (see App\Listeners\KeepTestDomainMail).
 *
 *   php artisan demo:setup     php artisan demo:reset     php artisan demo:clean
 */
class DemoData
{
    public const DOMAIN = 'borno-demo.test';

    public const EMAILS = [
        'admin' => 'demo-admin@' . self::DOMAIN,
        'artist' => 'demo-artist@' . self::DOMAIN,
        'customer' => 'demo-customer@' . self::DOMAIN,
        'artist2' => 'demo-artist2@' . self::DOMAIN,
        'customer2' => 'demo-customer2@' . self::DOMAIN,
    ];

    /** Name, role, phone, and for customers the home address [division, district, area]. */
    private const ACCOUNTS = [
        'admin' => ['Demo Admin', Role::Admin, '01900000001'],
        'artist' => ['Demo Artist', Role::Artist, '01900000002'],
        'customer' => ['Demo Customer', Role::Customer, '01900000003', ['Dhaka', 'Dhaka', 'Dhanmondi']],
        'artist2' => ['Demo Artist Two', Role::Artist, '01900000004'],
        'customer2' => ['Demo Customer Two', Role::Customer, '01900000005', ['Chattogram', 'Chattogram', 'Agrabad']],
    ];

    /** Shop name and district of each demo artist. */
    private const ARTISTS = [
        'artist' => ['ডেমো শিল্পী (Demo Artist)', 'demo-artist', 'Dhaka', 'Dhaka'],
        'artist2' => ['ডেমো শিল্পী দুই (Demo Artist Two)', 'demo-artist-two', 'Chattogram', 'Chattogram'],
    ];

    /** Shown on every demo artwork, so they can't be mistaken for real ones. */
    private const ARTWORKS = [
        ['Demo: River at Dusk', 'ডেমো: গোধূলির নদী', 'river', 3500, 'painting', 'canvas', 40, 30, false, 'Countryside'],
        ['Demo: Flower Garden', 'ডেমো: ফুলের বাগান', 'flowers', 2500, 'painting', 'paper', 30, 40, true, 'Flowers'],
        ['Demo: Village Home', 'ডেমো: গ্রামের বাড়ি', 'village', 6000, 'painting', 'board', 45, 30, false, 'Village Life'],
        ['Demo: Play of Colours', 'ডেমো: রঙের খেলা', 'abstract', 9000, 'painting', 'canvas', 50, 50, false, 'Mixed Media'],
        // Above ৳50,000: secured delivery with a handover code (step 3.8).
        ['Demo: Grand Canvas', 'ডেমো: বড় ক্যানভাস', 'sunrise', 65000, 'painting', 'canvas', 90, 60, true, 'Nature'],
    ];

    /** The second artist's artworks. */
    private const ARTWORKS2 = [
        ['Demo: Monsoon Boats', 'ডেমো: বর্ষার নৌকা', 'river', 4200, 'painting', 'canvas', 50, 35, false, 'Countryside'],
        ['Demo: Spring Blossoms', 'ডেমো: বসন্তের ফুল', 'flowers', 3000, 'painting', 'paper', 35, 45, false, 'Flowers'],
        ['Demo: Paddy Field', 'ডেমো: ধানক্ষেত', 'village', 7500, 'painting', 'board', 60, 40, false, 'Village Life'],
        ['Demo: City Lights', 'ডেমো: শহরের আলো', 'abstract', 12000, 'painting', 'canvas', 60, 60, true, 'Mixed Media'],
    ];

    /** The finished older sale of each artist, so a withdrawal can be tried at once. */
    private const PAST_SALES = [
        'artist' => [['Demo: Old Mosque (sold)', 'ডেমো: পুরনো মসজিদ (বিক্রি হয়েছে)', 'mosque', 5000, 'sketch', 'paper', 30, 40, false, 'Pen Sketch'], 'customer'],
        'artist2' => [['Demo: Old Fort (sold)', 'ডেমো: পুরনো দুর্গ (বিক্রি হয়েছে)', 'mosque', 4000, 'sketch', 'paper', 30, 40, false, 'Pen Sketch'], 'customer2'],
    ];

    public function path(string $file = ''): string
    {
        return storage_path('app/demo' . ($file ? '/' . $file : ''));
    }

    /**
     * Makes the demo accounts that are missing. On a first run all five; when some exist already (an older
     * demo with three accounts), only the new ones, with the same password as the old ones.
     *
     * @return array{password: string, users: array<string, User>, added: list<string>}
     */
    public function setup(): array
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data is not allowed on the live site.');
        }
        $existing = User::whereIn('email', self::EMAILS)->get()->keyBy('email');
        if ($existing->count() === count(self::EMAILS)) {
            throw new RuntimeException('Demo data already exists. Use "php artisan demo:reset" to start the walkthrough again, or "php artisan demo:clean" to remove it.');
        }
        $password = $existing->isEmpty() ? Str::password(16, symbols: false) : $this->savedPassword($existing->first());
        $added = [];

        $users = DB::transaction(function () use ($password, $existing, &$added) {
            $users = [];
            foreach (self::ACCOUNTS as $key => $account) {
                [$name, $role, $phone] = $account;
                $user = $existing->get(self::EMAILS[$key]);
                if (!$user) {
                    $user = User::create(['name' => $name, 'email' => self::EMAILS[$key], 'password' => Hash::make($password), 'phone' => $phone]);
                    $user->forceFill(['email_verified_at' => now()])->save();
                    $user->assignRole($role->value);
                    if (isset($account[3])) {
                        [$division, $district, $area] = $account[3];
                        $user->addresses()->create([
                            'label' => 'Home', 'recipient_name' => $name, 'phone' => $phone, 'division' => $division,
                            'district' => $district, 'area' => $area, 'address_line' => 'House 1, Road 1 (demo address)', 'is_default' => true,
                        ]);
                    }
                    if ($role === Role::Artist) {
                        $this->makeArtist($user, $key);
                    }
                    $added[] = $key;
                }
                $users[$key] = $user;
            }

            return $users;
        });

        foreach (array_intersect(array_keys(self::ARTISTS), $added) as $key) {
            $this->stockShop($key);
        }
        $this->writeAccounts($password);

        return ['password' => $password, 'users' => $users, 'added' => $added];
    }

    /**
     * Starts the walkthrough again: every order, payment, parcel, return, withdrawal, ledger line, message,
     * offer, request, review and follow made with the demo accounts goes, and each demo artist gets their
     * starting artworks and older sale back. The five accounts, their addresses and payout details stay, and
     * so does the password. Nothing that isn't demo is touched.
     *
     * @return array<string, int>
     */
    public function reset(): array
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data is not allowed on the live site.');
        }
        if (!User::whereIn('email', self::EMAILS)->exists()) {
            throw new RuntimeException('There is no demo data yet. Run "php artisan demo:setup" first.');
        }
        $counts = $this->wipe(keepAccounts: true);
        DB::table('artist_profiles')->whereIn('user_id', User::whereIn('email', self::EMAILS)->pluck('id'))
            ->update(['rating_avg' => 0, 'rating_count' => 0, 'followers_count' => 0]);
        foreach (array_keys(self::ARTISTS) as $key) {
            if (User::where('email', self::EMAILS[$key])->exists()) {
                $this->stockShop($key);
            }
        }
        File::deleteDirectory($this->path('emails'));
        File::ensureDirectoryExists($this->path('emails'));

        return $counts;
    }

    private function makeArtist(User $user, string $key): ArtistProfile
    {
        [$display, $slug, $division, $district] = self::ARTISTS[$key];
        $artist = ArtistProfile::forceCreate([
            'user_id' => $user->id, 'slug' => $slug . '-' . Str::lower(Str::random(4)), 'display_name' => $display,
            'bio' => 'This is a demo artist for trying the shop. Not a real person.', 'division' => $division, 'district' => $district,
            'status' => ArtistStatus::Approved, 'reviewed_at' => now(), 'submitted_at' => now()->subDays(20), 'commission_rate' => 15,
        ]);
        app(ArtistAgreement::class)->accept($user, $artist, $user->name, request());
        $method = PayoutMethod::forceCreate([
            'artist_profile_id' => $artist->id, 'type' => 'bkash', 'account_name' => $user->name,
            'account_number' => $user->phone, 'is_default' => true,
        ]);
        $method->forceFill(['verified_at' => now()->subDays(14)])->save(); // past the cool-down for automatic withdrawals

        return $artist;
    }

    /** The artist's starting artworks and their older sale. */
    private function stockShop(string $key): void
    {
        $artist = ArtistProfile::where('user_id', User::where('email', self::EMAILS[$key])->value('id'))->firstOrFail();
        foreach ($key === 'artist' ? self::ARTWORKS : self::ARTWORKS2 as $i => $a) {
            $this->artwork($artist, $a, $i + ($key === 'artist' ? 0 : 10));
        }
        [$sold, $buyer] = self::PAST_SALES[$key];
        $this->pastSale($artist, User::where('email', self::EMAILS[$buyer])->firstOrFail(), User::where('email', self::EMAILS['admin'])->firstOrFail(), $sold);
    }

    private function savedPassword(User $user): string
    {
        $text = File::exists($this->path('accounts.txt')) ? File::get($this->path('accounts.txt')) : '';
        if (preg_match('/^Password[^:]*:\s*(\S+)/m', $text, $m) && Hash::check($m[1], $user->password)) {
            return $m[1];
        }
        throw new RuntimeException('The saved demo password (storage/app/demo/accounts.txt) is missing or no longer matches. Run "php artisan demo:clean" and then "php artisan demo:setup".');
    }

    private function writeAccounts(string $password): void
    {
        File::ensureDirectoryExists($this->path('emails'));
        File::put($this->path('accounts.txt'), implode(PHP_EOL, [
            'Borno Bilash demo accounts (updated ' . now()->toDateTimeString() . ').',
            'Start again: php artisan demo:reset   Remove: php artisan demo:clean',
            '',
            'Admin:       ' . self::EMAILS['admin'],
            'Artist:      ' . self::EMAILS['artist'],
            'Artist two:  ' . self::EMAILS['artist2'],
            'Customer:    ' . self::EMAILS['customer'] . '  (Dhaka)',
            'Customer two:' . ' ' . self::EMAILS['customer2'] . '  (Chattogram)',
            'Password (all five): ' . $password,
            '',
            'Emails to these accounts are not sent; they are saved in storage/app/demo/emails.',
        ]) . PHP_EOL);
    }

    private function artwork(ArtistProfile $artist, array $a, int $i, int $stock = 1): Artwork
    {
        [$title, $titleBn, $scene, $price, $kind, $surface, $w, $h, $fragile, $category] = $a;
        $artwork = Artwork::forceCreate([
            'artist_profile_id' => $artist->id,
            'category_id' => Category::where('name', $category)->value('id'),
            'title' => $title, 'title_bn' => $titleBn,
            'slug' => Str::slug($title) . '-' . Str::lower(Str::random(5)),
            'description' => "A demo artwork for trying the shop. {$title} is not a real artwork and is not for sale.",
            'description_bn' => "দোকানটা চালিয়ে দেখার জন্য একটি ডেমো শিল্পকর্ম। {$titleBn} আসল নয়, বিক্রির জন্য নয়।",
            'kind' => $kind, 'surface' => $surface, 'width' => $w, 'height' => $h, 'unit' => 'cm', 'weight_kg' => 1,
            'orientation' => Artwork::orientationOf($w, $h), 'size_class' => Artwork::sizeClass($w, $h, null, 'cm'),
            'is_fragile' => $fragile, 'is_framed' => $fragile, 'ready_to_ship_days' => 2,
            'status' => ArtworkStatus::Approved, 'submitted_at' => now()->subDays(15), 'reviewed_at' => now()->subDays(14),
            'published_at' => now()->subDays(14 - $i),
        ]);
        $artwork->variants()->create(['type' => 'original', 'label' => 'Original', 'price' => $price, 'stock' => $stock, 'is_active' => true]);

        $images = app(ArtworkImages::class);
        $file = $this->paint($scene, $w >= $h ? 1400 : 1050, $w >= $h ? (int) round(1400 * $h / $w) : 1400, $i);
        try {
            $photo = $images->prepare($file);
            $media = $artwork->addMedia($photo['path'])->usingFileName(ArtworkImages::randomName($photo['extension']))
                ->usingName('photo')->toMediaCollection('images');
            $images->remember($media, $artwork, $photo['hash'], $photo['color'], $photo['family']);
            $images->refreshArtwork($artwork);
        } finally {
            @unlink($file);
        }

        return $artwork;
    }

    /** An older order, delivered 12 days ago and past its holding time, so the artist has money to withdraw. */
    private function pastSale(ArtistProfile $artist, User $customer, User $admin, array $sold): void
    {
        $artwork = $this->artwork($artist, $sold, 6, 0);
        $price = (int) $sold[3];
        $commission = round($price * 0.15, 2);
        $variant = $artwork->variants()->first();
        $variant->forceFill(['editions_sold' => 1])->save();
        $artwork->forceFill(['sold_count' => 1])->save();
        $address = $customer->addresses()->first()->only(['recipient_name', 'phone', 'division', 'district', 'area', 'address_line']);

        DB::transaction(function () use ($artist, $customer, $admin, $artwork, $variant, $address, $price, $commission) {
            $placed = now()->subDays(16);
            $order = Order::create([
                'number' => 'TMP-' . Str::random(10), 'user_id' => $customer->id, 'email' => $customer->email,
                'status' => 'processing', 'payment_status' => 'paid', 'payment_method' => 'cod', 'phone' => $customer->phone,
                'subtotal' => $price, 'shipping_total' => 70, 'grand_total' => $price + 70, 'shipping_address' => $address, 'placed_at' => $placed,
            ]);
            $order->forceFill(['number' => sprintf('ART-%s-%05d', $placed->format('ym'), $order->id), 'created_at' => $placed])->save();
            $shipment = $order->shipments()->create([
                'artist_profile_id' => $artist->id, 'status' => 'delivered', 'shipping_fee' => 70, 'declared_value' => $price,
                'courier' => 'pathao', 'tracking_number' => 'DEMO-' . $artist->id, 'confirmed_at' => now()->subDays(15),
                'packed_at' => now()->subDays(14), 'shipped_at' => now()->subDays(14), 'delivered_at' => now()->subDays(12),
            ]);
            $order->items()->create([
                'shipment_id' => $shipment->id, 'artwork_variant_id' => $variant->id, 'artist_profile_id' => $artist->id,
                'title' => $artwork->title, 'unit_price' => $price, 'quantity' => 1, 'line_total' => $price,
                'commission_rate' => 15, 'commission_amount' => $commission, 'artist_earning' => $price - $commission,
            ]);
            $order->payments()->create(['gateway' => 'cod', 'amount' => $price + 70, 'status' => 'success', 'paid_at' => now()->subDays(12),
                'verified_by' => $admin->id, 'verified_at' => now()->subDays(12)]);
            foreach ([['pending', 'confirmed', 15], ['confirmed', 'packed', 14], ['packed', 'picked_up', 14], ['picked_up', 'delivered', 12]] as [$from, $to, $days]) {
                $shipment->statusHistory()->create(['from_status' => $from, 'to_status' => $to, 'changed_by' => $admin->id])
                    ->forceFill(['created_at' => now()->subDays($days)])->save();
            }
            (new Ledger)->delivered($shipment->fresh());
        });
    }

    /** A simple generated "painting": no real artwork's photo is copied. Returns a temporary PNG path. */
    private function paint(string $scene, int $w, int $h, int $seed): string
    {
        mt_srand(4242 + $seed);
        $im = imagecreatetruecolor($w, $h);
        $mix = fn (array $a, array $b, float $t) => imagecolorallocate($im, ...array_map(fn ($x, $y) => (int) round($x + ($y - $x) * $t), $a, $b));
        $band = function (int $y0, int $y1, array $top, array $bottom) use ($im, $w, $mix) {
            for ($y = $y0; $y < $y1; $y++) {
                imageline($im, 0, $y, $w, $y, $mix($top, $bottom, ($y - $y0) / max(1, $y1 - $y0)));
            }
        };
        $c = fn (int $r, int $g, int $b, int $a = 0) => imagecolorallocatealpha($im, $r, $g, $b, $a);
        $horizon = (int) ($h * 0.58);

        switch ($scene) {
            case 'river':
            case 'sunrise':
                $band(0, $horizon, $scene === 'river' ? [242, 140, 80] : [120, 160, 220], $scene === 'river' ? [250, 210, 140] : [250, 200, 150]);
                $band($horizon, $h, [70, 110, 150], [30, 50, 80]);
                imagefilledellipse($im, (int) ($w * 0.62), $horizon - (int) ($h * 0.08), (int) ($h * 0.18), (int) ($h * 0.18), $c(255, 230, 170));
                for ($k = 0; $k < 40; $k++) {
                    $y = $horizon + mt_rand(5, $h - $horizon - 5);
                    $x = (int) ($w * 0.62) + mt_rand(-80, 80);
                    imageline($im, $x - mt_rand(10, 60), $y, $x + mt_rand(10, 60), $y, $c(255, 220, 160, 70));
                }
                $bx = (int) ($w * 0.3);
                $by = $horizon + (int) ($h * 0.12);
                imagefilledpolygon($im, [$bx - 120, $by, $bx + 120, $by, $bx + 80, $by + 35, $bx - 80, $by + 35], $c(40, 25, 20));
                imageline($im, $bx, $by, $bx, $by - 150, $c(40, 25, 20));
                imagefilledpolygon($im, [$bx + 4, $by - 145, $bx + 90, $by - 20, $bx + 4, $by - 20], $c(230, 220, 200));
                break;
            case 'flowers':
                $band(0, $h, [60, 110, 70], [25, 60, 35]);
                for ($k = 0; $k < 70; $k++) {
                    $x = mt_rand(0, $w);
                    $y = mt_rand((int) ($h * 0.15), $h);
                    $r = mt_rand(18, 45);
                    $col = [[230, 80, 110], [250, 200, 60], [240, 240, 235], [200, 90, 200]][mt_rand(0, 3)];
                    imageline($im, $x, $y, $x + mt_rand(-20, 20), $h, $c(40, 90, 40));
                    for ($p = 0; $p < 6; $p++) {
                        $a = $p * M_PI / 3;
                        imagefilledellipse($im, (int) ($x + cos($a) * $r * 0.7), (int) ($y + sin($a) * $r * 0.7), $r, $r, $c(...$col));
                    }
                    imagefilledellipse($im, $x, $y, (int) ($r * 0.6), (int) ($r * 0.6), $c(250, 220, 90));
                }
                break;
            case 'village':
                $band(0, $horizon, [140, 190, 235], [215, 235, 245]);
                $band($horizon, $h, [110, 170, 70], [60, 120, 40]);
                $hx = (int) ($w * 0.45);
                $hy = $horizon + 40;
                imagefilledrectangle($im, $hx - 140, $hy - 110, $hx + 140, $hy + 60, $c(185, 130, 80));
                imagefilledpolygon($im, [$hx - 190, $hy - 105, $hx, $hy - 260, $hx + 190, $hy - 105], $c(160, 120, 60));
                imagefilledrectangle($im, $hx - 30, $hy - 40, $hx + 30, $hy + 60, $c(70, 45, 30));
                foreach ([0.12, 0.8, 0.9] as $px) {
                    $tx = (int) ($w * $px);
                    imagesetthickness($im, 14);
                    imageline($im, $tx, $horizon + 60, $tx + 20, $horizon - 220, $c(100, 70, 40));
                    imagesetthickness($im, 1);
                    for ($l = 0; $l < 7; $l++) {
                        $a = $l * M_PI / 7 + M_PI;
                        imagefilledellipse($im, (int) ($tx + 20 + cos($a) * 90), (int) ($horizon - 220 + sin($a) * 40 + 30), 150, 34, $c(40, 120, 50));
                    }
                }
                break;
            case 'mosque':
                $band(0, $h, [245, 240, 228], [230, 222, 205]);
                $ink = $c(50, 45, 40);
                imagesetthickness($im, 3);
                $mx = (int) ($w / 2);
                $base = (int) ($h * 0.75);
                imagerectangle($im, $mx - 260, $base - 220, $mx + 260, $base, $ink);
                imagearc($im, $mx, $base - 220, 300, 320, 180, 360, $ink);
                foreach ([-1, 1] as $s) {
                    imagerectangle($im, $mx + $s * 330 - 25, $base - 420, $mx + $s * 330 + 25, $base, $ink);
                    imagearc($im, $mx + $s * 330, $base - 420, 50, 80, 180, 360, $ink);
                }
                for ($a = -2; $a <= 2; $a++) {
                    imagearc($im, $mx + $a * 95, $base - 60, 60, 120, 180, 360, $ink);
                    imageline($im, $mx + $a * 95 - 30, $base - 60, $mx + $a * 95 - 30, $base, $ink);
                    imageline($im, $mx + $a * 95 + 30, $base - 60, $mx + $a * 95 + 30, $base, $ink);
                }
                imagesetthickness($im, 1);
                for ($k = 0; $k < 300; $k++) {
                    $x = mt_rand(0, $w);
                    $y = mt_rand($base, $h);
                    imageline($im, $x, $y, $x + mt_rand(5, 30), $y + mt_rand(-3, 3), $c(80, 75, 70, 80));
                }
                break;
            default:
                $band(0, $h, [30, 35, 60], [80, 40, 70]);
                for ($k = 0; $k < 45; $k++) {
                    $col = [[230, 90, 60], [250, 190, 70], [60, 160, 170], [240, 240, 230], [150, 60, 140]][mt_rand(0, 4)];
                    $x = mt_rand(-100, $w);
                    $y = mt_rand(-100, $h);
                    mt_rand(0, 1)
                        ? imagefilledrectangle($im, $x, $y, $x + mt_rand(60, 320), $y + mt_rand(40, 260), $c($col[0], $col[1], $col[2], mt_rand(20, 70)))
                        : imagefilledellipse($im, $x, $y, mt_rand(60, 300), mt_rand(60, 300), $c($col[0], $col[1], $col[2], mt_rand(20, 70)));
                }
        }
        // A brush-like grain over everything, so it looks painted rather than flat.
        for ($k = 0; $k < (int) ($w * $h / 900); $k++) {
            $x = mt_rand(0, $w);
            $y = mt_rand(0, $h);
            imageline($im, $x, $y, $x + mt_rand(2, 14), $y + mt_rand(-2, 2), $c(mt_rand(0, 1) ? 255 : 0, mt_rand(0, 1) ? 255 : 0, mt_rand(0, 1) ? 255 : 0, 118));
        }
        $file = tempnam(sys_get_temp_dir(), 'demo') . '.png';
        imagepng($im, $file, 6);
        imagedestroy($im);

        return $file;
    }

    /**
     * Removes the demo accounts and everything made by them or around their artworks: orders, payments,
     * returns, refunds, withdrawals, ledger lines, messages, offers, viewings, reviews, photos and log entries.
     * Stops without changing anything if a real customer has ordered a demo artwork.
     *
     * @return array<string, int>
     */
    public function clean(): array
    {
        $counts = $this->wipe(keepAccounts: false);
        if ($counts) {
            File::delete($this->path('accounts.txt'));
            File::deleteDirectory($this->path('emails'));
        }

        return $counts;
    }

    /**
     * Removes what was made with the demo accounts. With keepAccounts the accounts, artist profiles,
     * addresses, payout details and coupons stay; their artworks go (reset() makes fresh ones).
     *
     * @return array<string, int>
     */
    private function wipe(bool $keepAccounts): array
    {
        $users = User::whereIn('email', self::EMAILS)->pluck('id')->all();
        if (!$users) {
            return [];
        }
        // Row ids can be reused after older rows were deleted, so log entries, payments and notices are only
        // touched if written after the demo began: older history that happens to share an id is never removed.
        $since = User::whereIn('id', $users)->min('created_at');
        $artists = ArtistProfile::whereIn('user_id', $users)->pluck('id')->all();
        $artworks = Artwork::withTrashed()->whereIn('artist_profile_id', $artists)->pluck('id')->all();
        $orders = Order::whereIn('user_id', $users)
            ->orWhereIn('id', DB::table('order_items')->whereIn('artist_profile_id', $artists)->select('order_id'))->get();
        $foreign = $orders->filter(fn ($o) => $o->user_id && !in_array($o->user_id, $users, true));
        if ($foreign->isNotEmpty()) {
            throw new RuntimeException('Real customers have ordered demo artworks: ' . $foreign->pluck('number')->implode(', ')
                . '. Nothing was removed. Cancel or sort out those orders first.');
        }
        $orderIds = $orders->pluck('id')->all();
        $shipments = Shipment::whereIn('order_id', $orderIds)->orWhereIn('artist_profile_id', $artists)->pluck('id')->all();
        $items = DB::table('order_items')->whereIn('order_id', $orderIds)->pluck('id')->all();
        $returns = ReturnRequest::whereIn('order_item_id', $items)->orWhereIn('user_id', $users)->pluck('id')->all();
        $registrations = ArtistRegistration::whereIn('artist_profile_id', $artists)->pluck('id')->all();
        $payments = Payment::where('created_at', '>=', $since)->where(fn ($q) => $q->where(fn ($q) => $q->where('payable_type', (new Order)->getMorphClass())->whereIn('payable_id', $orderIds))
            ->orWhere(fn ($q) => $q->where('payable_type', (new ArtistRegistration)->getMorphClass())->whereIn('payable_id', $registrations))
            // Custom artwork advances still with their request.
            ->orWhere(fn ($q) => $q->where('payable_type', (new \App\Models\CommissionRequest)->getMorphClass())
                ->whereIn('payable_id', \App\Models\CommissionRequest::whereIn('user_id', $users)->orWhereIn('artist_profile_id', $artists)->pluck('id'))))->pluck('id')->all();
        $refunds = Refund::whereIn('payment_id', $payments)->orWhereIn('return_id', $returns)->pluck('id')->all();
        $payouts = Payout::whereIn('artist_profile_id', $artists)->pluck('id')->all();
        $methods = PayoutMethod::whereIn('artist_profile_id', $artists)->pluck('id')->all();
        $verifications = ArtistVerification::whereIn('artist_profile_id', $artists)->get();
        $conversations = Conversation::whereIn('user_id', $users)->orWhereIn('artist_profile_id', $artists)->orWhereIn('artwork_id', $artworks)->pluck('id')->all();
        $offers = Offer::whereIn('user_id', $users)->orWhereIn('artist_profile_id', $artists)->pluck('id')->all();
        $viewings = ViewingAppointment::whereIn('user_id', $users)->orWhereIn('artist_profile_id', $artists)->pluck('id')->all();
        $variants = DB::table('artwork_variants')->whereIn('artwork_id', $artworks)->pluck('id')->all();
        $reviews = \App\Models\Review::whereIn('user_id', $users)->orWhereIn('artwork_id', $artworks)->pluck('id')->all();
        $questions = \App\Models\ArtworkQuestion::whereIn('user_id', $users)->orWhereIn('artwork_id', $artworks)->pluck('id')->all();
        $reports = \App\Models\CopyrightReport::whereIn('reporter_user_id', $users)->orWhereIn('artwork_id', $artworks)
            ->orWhere('reporter_email', 'like', '%@' . self::DOMAIN)->pluck('id')->all();
        // Real artworks the demo customer reviewed: their ratings are worked out again afterwards.
        $rated = \App\Models\Review::whereIn('id', $reviews)->whereNotIn('artwork_id', $artworks)->pluck('artwork_id')->unique()->all();
        $counts = [];

        // Photos first, through the media library, so the files on disk go too.
        foreach (ReturnRequest::whereIn('id', $returns)->get() as $r) {
            $r->clearMediaCollection('photos');
        }
        foreach (\App\Models\Review::whereIn('id', $reviews)->get() as $r) {
            $r->clearMediaCollection('photos');
        }
        foreach (Shipment::whereIn('id', $shipments)->get() as $s) {
            $s->clearMediaCollection('packing');
            $s->clearMediaCollection('condition');
        }
        foreach (Artwork::withTrashed()->whereIn('id', $artworks)->get() as $a) {
            $a->media()->get()->each->delete();
        }
        foreach ($keepAccounts ? [] : ArtistProfile::whereIn('id', $artists)->get() as $p) {
            $p->media()->get()->each->delete();
        }
        foreach ($keepAccounts ? [] : $verifications as $v) {
            foreach (Arr::flatten((array) $v->documents) as $path) {
                if (is_string($path)) {
                    app(IdentityDocuments::class)->delete($path);
                }
            }
        }

        DB::transaction(function () use ($keepAccounts, &$counts, $since, $users, $artists, $artworks, $orderIds, $shipments, $items, $returns, $registrations,
            $payments, $refunds, $payouts, $methods, $verifications, $conversations, $offers, $viewings, $variants, $reviews, $questions, $reports) {
            $subjects = [
                User::class => $users, ArtistProfile::class => $artists, Artwork::class => $artworks, Order::class => $orderIds,
                Shipment::class => $shipments, Payment::class => $payments, Refund::class => $refunds, ReturnRequest::class => $returns,
                Payout::class => $payouts, PayoutMethod::class => $methods, ArtistVerification::class => $verifications->pluck('id')->all(),
                ArtistRegistration::class => $registrations, Offer::class => $offers, ViewingAppointment::class => $viewings,
                \App\Models\ArtworkVariant::class => $variants, \App\Models\OrderItem::class => $items,
                \App\Models\Review::class => $reviews, \App\Models\ArtworkQuestion::class => $questions,
                \App\Models\CopyrightReport::class => $reports,
            ];
            $counts['log entries'] = DB::table('activity_log')->where('created_at', '>=', $since)->where(function ($q) use ($subjects, $users) {
                $q->where(fn ($q) => $q->where('causer_type', (new User)->getMorphClass())->whereIn('causer_id', $users));
                foreach ($subjects as $class => $ids) {
                    $q->orWhere(fn ($q) => $q->where('subject_type', (new $class)->getMorphClass())->whereIn('subject_id', $ids));
                }
            })->delete();
            $counts['emails in app'] = DB::table('notifications')->where('created_at', '>=', $since)->where('notifiable_type', (new User)->getMorphClass())->whereIn('notifiable_id', $users)->delete();
            // Coupons used on demo orders count again (step 5.3); the coupons themselves stay.
            $used = DB::table('coupon_redemptions')->where('redeemable_type', (new Order)->getMorphClass())->whereIn('redeemable_id', $orderIds);
            foreach ((clone $used)->selectRaw('coupon_id, count(*) as n')->groupBy('coupon_id')->get() as $row) {
                DB::table('coupons')->where('id', $row->coupon_id)->update(['used_count' => DB::raw('GREATEST(used_count - ' . (int) $row->n . ', 0)')]);
            }
            $counts['coupon uses'] = $used->delete();
            $counts['reviews'] = DB::table('reviews')->whereIn('id', $reviews)->delete();
            $counts['questions'] = DB::table('artwork_questions')->whereIn('id', $questions)->delete();
            $counts['copyright reports'] = DB::table('copyright_reports')->whereIn('id', $reports)->delete();
            $counts['ledger lines'] = DB::table('artist_transactions')->whereIn('artist_profile_id', $artists)->delete();
            $counts['refunds'] = DB::table('refunds')->whereIn('id', $refunds)->delete();
            $counts['returns'] = DB::table('returns')->whereIn('id', $returns)->delete();
            $counts['withdrawals'] = DB::table('payouts')->whereIn('id', $payouts)->delete();
            $counts['payments'] = DB::table('payments')->whereIn('id', $payments)->delete();
            DB::table('order_status_histories')->where(fn ($q) => $q->where('statusable_type', (new Order)->getMorphClass())->whereIn('statusable_id', $orderIds))
                ->orWhere(fn ($q) => $q->where('statusable_type', (new Shipment)->getMorphClass())->whereIn('statusable_id', $shipments))->delete();
            DB::table('coupon_redemptions')->where(fn ($q) => $q->where('redeemable_type', (new Order)->getMorphClass())->whereIn('redeemable_id', $orderIds))
                ->orWhereIn('user_id', $users)->delete();
            DB::table('offers')->whereIn('id', $offers)->delete();
            $counts['orders'] = DB::table('orders')->whereIn('id', $orderIds)->delete(); // items and parcels go with them
            DB::table('shipments')->whereIn('id', $shipments)->delete();
            DB::table('viewing_appointments')->whereIn('id', $viewings)->delete();
            $counts['conversations'] = DB::table('conversations')->whereIn('id', $conversations)->delete();
            $counts['custom artwork requests'] = DB::table('commission_requests')->whereIn('user_id', $users)->orWhereIn('artist_profile_id', $artists)->delete();
            DB::table('artist_follows')->whereIn('user_id', $users)->orWhereIn('artist_profile_id', $artists)->delete();
            DB::table('wishlists')->whereIn('user_id', $users)->delete();
            DB::table('carts')->whereIn('user_id', $users)->delete(); // their items go with them
            $counts['artworks'] = DB::table('artworks')->whereIn('id', $artworks)->delete();
            if ($keepAccounts) {
                return;
            }
            // A coupon only for a demo customer would otherwise become open to everyone.
            DB::table('coupons')->whereIn('user_id', $users)->delete();
            DB::table('artist_profiles')->whereIn('id', $artists)->delete();
            DB::table('model_has_roles')->where('model_type', (new User)->getMorphClass())->whereIn('model_id', $users)->delete();
            DB::table('model_has_permissions')->where('model_type', (new User)->getMorphClass())->whereIn('model_id', $users)->delete();
            DB::table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass())->whereIn('tokenable_id', $users)->delete();
            DB::table('password_reset_tokens')->whereIn('email', self::EMAILS)->delete();
            $counts['users'] = DB::table('users')->whereIn('id', $users)->delete();
        });

        foreach (Artwork::whereIn('id', $rated)->get() as $a) {
            \App\Services\FeedbackDesk::refreshRatings($a);
        }

        return $counts;
    }
}
