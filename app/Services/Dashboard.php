<?php

namespace App\Services;

use App\Enums\ArtistStatus;
use App\Enums\ArtworkStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PayoutStatus;
use App\Enums\Permission;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkQuestion;
use App\Models\CommissionRequest;
use App\Models\ContactMessage;
use App\Models\CopyrightReport;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payout;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\Shipment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The figures behind the admin and artist dashboards: a few headline numbers compared with the
 * period before, a day-by-day (or month-by-month) series for the chart, and the work waiting.
 * Everything is read-only, counted in Bangladesh time, and filtered by what the viewer may see.
 */
class Dashboard
{
    public const PERIODS = ['7d' => 7, '30d' => 30, '90d' => 90, '12m' => 365];

    public static function period(?string $key): string
    {
        return array_key_exists((string) $key, self::PERIODS) ? $key : '30d';
    }

    /**
     * The chosen period and the one just before it, as UTC bounds, plus the chart buckets.
     *
     * @return array{from: CarbonImmutable, to: CarbonImmutable, prevFrom: CarbonImmutable, prevTo: CarbonImmutable, buckets: list<array{key: string, from: CarbonImmutable}>, monthly: bool}
     */
    public static function window(string $period): array
    {
        $tz = config('app.local_timezone', 'Asia/Dhaka');
        $now = CarbonImmutable::now($tz);
        $monthly = $period === '12m';
        if ($monthly) {
            $start = $now->startOfMonth()->subMonths(11);
            $prevStart = $start->subMonths(12);
        } else {
            $days = self::PERIODS[$period];
            $start = $now->startOfDay()->subDays($days - 1);
            $prevStart = $start->subDays($days);
        }
        $buckets = [];
        for ($d = $start; $d <= $now; $d = $monthly ? $d->addMonth() : $d->addDay()) {
            $buckets[] = ['key' => $d->format($monthly ? 'Y-m' : 'Y-m-d'), 'from' => $d];
        }

        return [
            'from' => $start->utc(), 'to' => $now->endOfDay()->utc(),
            'prevFrom' => $prevStart->utc(), 'prevTo' => $start->subSecond()->utc(),
            'buckets' => $buckets, 'monthly' => $monthly,
        ];
    }

    /** Spread rows of [time, value] into the chart buckets (done here, so it works on any database). */
    private function series(array $w, iterable $rows, string $timeKey, string $valueKey): array
    {
        $tz = config('app.local_timezone', 'Asia/Dhaka');
        $fmt = $w['monthly'] ? 'Y-m' : 'Y-m-d';
        $sum = array_fill_keys(array_column($w['buckets'], 'key'), 0.0);
        $count = $sum;
        foreach ($rows as $row) {
            $key = CarbonImmutable::parse($row->{$timeKey}, 'UTC')->setTimezone($tz)->format($fmt);
            if (array_key_exists($key, $sum)) {
                $sum[$key] += (float) $row->{$valueKey};
                $count[$key]++;
            }
        }

        return array_map(fn ($b) => ['date' => $b['key'], 'value' => round($sum[$b['key']], 2), 'count' => $count[$b['key']]], $w['buckets']);
    }

    private static function stat(float $now, float $before): array
    {
        return ['value' => round($now, 2), 'previous' => round($before, 2)];
    }

    private function placed(CarbonImmutable $from, CarbonImmutable $to)
    {
        return Order::whereBetween('placed_at', [$from, $to])->where('status', '!=', OrderStatus::Cancelled->value);
    }

    public function admin(User $user, string $period): array
    {
        $w = self::window($period);
        $money = $user->can(Permission::ViewReports->value);
        $orders = $money || $user->can(Permission::ManageOrders->value);
        $reports = app(Reports::class);

        $stats = [];
        if ($orders) {
            $stats['orders'] = self::stat($this->placed($w['from'], $w['to'])->count(), $this->placed($w['prevFrom'], $w['prevTo'])->count());
        }
        if ($money) {
            $stats['sales'] = self::stat((float) $this->placed($w['from'], $w['to'])->sum('grand_total'), (float) $this->placed($w['prevFrom'], $w['prevTo'])->sum('grand_total'));
            $stats['earnings'] = self::stat($reports->platform($w['from'], $w['to'])['net'], $reports->platform($w['prevFrom'], $w['prevTo'])['net']);
        }
        $newUsers = fn ($a, $b) => User::whereBetween('created_at', [$a, $b])->count();
        $stats['customers'] = self::stat($newUsers($w['from'], $w['to']), $newUsers($w['prevFrom'], $w['prevTo']));
        $stats['artworks'] = ['value' => Artwork::published()->count(), 'previous' => null];
        $stats['artists'] = ['value' => ArtistProfile::where('status', ArtistStatus::Approved->value)->count(), 'previous' => null];

        $data = [
            'period' => $period,
            'monthly' => $w['monthly'],
            'canSeeMoney' => $money,
            'stats' => $stats,
            'attention' => $this->adminAttention($user),
        ];

        if ($orders) {
            $rows = $this->placed($w['from'], $w['to'])->get(['placed_at', 'grand_total']);
            $data['series'] = $this->series($w, $rows, 'placed_at', 'grand_total');
            $byStatus = Order::whereBetween('placed_at', [$w['from'], $w['to']])
                ->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
            $data['orderStatus'] = array_map(fn ($s) => ['status' => $s->value, 'count' => (int) ($byStatus[$s->value] ?? 0)], OrderStatus::cases());
            $methods = $this->placed($w['from'], $w['to'])->select('payment_method', DB::raw('count(*) as total'))->groupBy('payment_method')->pluck('total', 'payment_method');
            $data['paymentMethods'] = collect($methods)->map(fn ($c, $m) => ['method' => $m, 'count' => (int) $c])->sortByDesc('count')->values();
        }
        if ($money) {
            // Each top artist and category also carries the period before, so the page can colour it by how it moved.
            $sold = fn ($from, $to) => OrderItem::query()
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->whereBetween('orders.placed_at', [$from, $to])->where('orders.status', '!=', OrderStatus::Cancelled->value);
            $byArtist = fn ($from, $to) => $sold($from, $to)
                ->groupBy('order_items.artist_profile_id')
                ->select('order_items.artist_profile_id as id', DB::raw('sum(order_items.line_total) as total'));
            $byCategory = fn ($from, $to) => $sold($from, $to)
                ->join('artwork_variants', 'artwork_variants.id', '=', 'order_items.artwork_variant_id')
                ->join('artworks', 'artworks.id', '=', 'artwork_variants.artwork_id')
                ->groupBy('artworks.category_id')
                ->select('artworks.category_id as id', DB::raw('sum(order_items.line_total) as total'));
            $rank = function ($query, callable $names) use ($w) {
                $now = $query($w['from'], $w['to'])->orderByDesc('total')->limit(5)->get();
                $ids = $now->pluck('id')->filter()->all();
                $before = $query($w['prevFrom'], $w['prevTo'])->get()->pluck('total', 'id');
                $label = $names($ids);

                return $now->map(fn ($r) => [
                    'name' => $r->id ? ($label[$r->id] ?? null) : null,
                    'total' => round((float) $r->total, 2),
                    'previous' => round((float) ($before[$r->id ?? ''] ?? 0), 2),
                ])->values();
            };
            $data['topArtists'] = $rank($byArtist, fn ($ids) => DB::table('artist_profiles')->whereIn('id', $ids)->pluck('display_name', 'id'));
            $data['topCategories'] = $rank($byCategory, fn ($ids) => DB::table('categories')->whereIn('id', $ids)->pluck('name', 'id'));
        }
        if ($user->can(Permission::ManageOrders->value)) {
            $data['recentOrders'] = Order::with('user:id,name')->whereNotNull('placed_at')->latest('placed_at')->limit(6)->get()
                ->map(fn (Order $o) => [
                    'id' => $o->id,
                    'number' => $o->number,
                    'customer' => $o->user?->name ?? __('Guest'),
                    'total' => (float) $o->grand_total,
                    'status' => $o->status instanceof \BackedEnum ? $o->status->value : $o->status,
                    'placed_at' => $o->placed_at?->toIso8601String(),
                ]);
        }

        return $data;
    }

    /** What is waiting for someone, only the queues this person may open. */
    private function adminAttention(User $user): array
    {
        $can = fn (Permission $p) => $user->can($p->value);
        $items = [];
        $add = function (bool $allowed, string $key, string $label, string $href, callable $count) use (&$items) {
            if ($allowed) {
                $items[] = ['key' => $key, 'label' => $label, 'href' => $href, 'count' => (int) $count(), 'level' => self::LEVEL[$key] ?? 'soon'];
            }
        };

        $add($can(Permission::ManageOrders) || $can(Permission::VerifyPayments), 'payments', 'Payments to check', '/admin/orders?tab=to_check',
            fn () => Order::where('status', OrderStatus::Pending->value)->whereIn('payment_method', ['manual_bkash', 'manual_nagad'])->count());
        $add($can(Permission::ManageOrders), 'cod', 'New cash on delivery orders', '/admin/orders?tab=cod_new',
            fn () => Order::where('status', OrderStatus::Pending->value)->where('payment_method', 'cod')->count());
        $add($can(Permission::ReviewArtworks), 'artworks', 'Artworks waiting for review', '/admin/reviews',
            fn () => Artwork::where('status', ArtworkStatus::PendingReview->value)->count());
        $add($can(Permission::ManageArtists), 'artists', 'Artist applications', '/admin/artists?status=pending_review',
            fn () => ArtistProfile::where('status', ArtistStatus::PendingReview->value)->count());
        $add($can(Permission::ManageOrders), 'returns', 'Open returns', '/admin/returns',
            fn () => ReturnRequest::whereIn('status', ReturnStatus::open())->count());
        $add($can(Permission::ManagePayouts), 'payouts', 'Withdrawals to send', '/admin/payouts',
            fn () => Payout::whereIn('status', [PayoutStatus::Requested->value, PayoutStatus::Processing->value])->count());
        $add($can(Permission::VerifyPayments) || $can(Permission::ManagePayouts), 'advances', 'Advances to check', '/admin/advances',
            fn () => CommissionRequest::where('status', CommissionRequest::DEPOSIT)
                ->whereHas('payments', fn ($q) => $q->where('status', PaymentStatus::Initiated->value))->count());
        $add($can(Permission::ModerateReviews), 'reviews', 'Reviews waiting', '/admin/feedback',
            fn () => Review::where('status', Review::PENDING)->count());
        $add($can(Permission::HandleCopyrightReports), 'copyright', 'Copyright reports', '/admin/copyright',
            fn () => CopyrightReport::where('status', CopyrightReport::OPEN)->count());
        $add($can(Permission::ModerateMessages), 'messages', 'Flagged messages', '/admin/messages',
            fn () => Message::where('was_flagged', true)->whereNull('reviewed_at')->count());
        $add($can(Permission::ManageOrders), 'contact', 'Contact messages', '/admin/contact',
            fn () => ContactMessage::where('status', 'new')->count());

        return $items;
    }

    public function artist(ArtistProfile $artist, string $period): array
    {
        $w = self::window($period);
        $items = fn ($a, $b) => OrderItem::query()->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.artist_profile_id', $artist->id)
            ->whereBetween('orders.placed_at', [$a, $b])->where('orders.status', '!=', OrderStatus::Cancelled->value);
        $follows = fn ($a, $b) => DB::table('artist_follows')->where('artist_profile_id', $artist->id)->whereBetween('created_at', [$a, $b])->count();

        $rows = $items($w['from'], $w['to'])->get(['orders.placed_at', 'order_items.artist_earning']);

        $byStatus = Artwork::where('artist_profile_id', $artist->id)->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
        $statusCount = fn (ArtworkStatus ...$s) => (int) collect($s)->sum(fn ($x) => $byStatus[$x->value] ?? 0);

        return [
            'period' => $period,
            'monthly' => $w['monthly'],
            'stats' => [
                'sales' => self::stat((float) $items($w['from'], $w['to'])->sum('order_items.line_total'), (float) $items($w['prevFrom'], $w['prevTo'])->sum('order_items.line_total')),
                'earnings' => self::stat((float) $items($w['from'], $w['to'])->sum('order_items.artist_earning'), (float) $items($w['prevFrom'], $w['prevTo'])->sum('order_items.artist_earning')),
                'sold' => self::stat((int) $items($w['from'], $w['to'])->sum('order_items.quantity'), (int) $items($w['prevFrom'], $w['prevTo'])->sum('order_items.quantity')),
                'followers' => self::stat($follows($w['from'], $w['to']), $follows($w['prevFrom'], $w['prevTo'])),
            ],
            'series' => $this->series($w, $rows, 'placed_at', 'artist_earning'),
            'artworkStatus' => [
                ['key' => 'on_sale', 'count' => Artwork::published()->where('artist_profile_id', $artist->id)->count()],
                ['key' => 'in_review', 'count' => $statusCount(ArtworkStatus::Processing, ArtworkStatus::PendingReview)],
                ['key' => 'changes', 'count' => $statusCount(ArtworkStatus::ChangesRequested, ArtworkStatus::Rejected)],
                ['key' => 'draft', 'count' => $statusCount(ArtworkStatus::Draft)],
                ['key' => 'archived', 'count' => $statusCount(ArtworkStatus::Archived)],
            ],
            'topArtworks' => Artwork::where('artist_profile_id', $artist->id)
                ->select(['id', 'title', 'slug', 'views_count'])
                ->selectSub(DB::table('wishlists')->selectRaw('count(*)')->whereColumn('wishlists.artwork_id', 'artworks.id'), 'wishlists_count')
                ->orderByDesc('views_count')->orderByDesc('id')->limit(5)->get()
                ->map(fn (Artwork $a) => ['title' => $a->title, 'slug' => $a->slug, 'views' => (int) $a->views_count, 'saved' => (int) $a->wishlists_count]),
            'attention' => $this->artistAttention($artist),
            'recentOrders' => Shipment::with('order:id,number,placed_at')->where('artist_profile_id', $artist->id)
                ->whereHas('order', fn ($q) => $q->whereNotNull('placed_at'))->latest('id')->limit(5)->get()
                ->map(fn (Shipment $s) => [
                    'id' => $s->id,
                    'number' => $s->order?->number,
                    'status' => $s->status instanceof \BackedEnum ? $s->status->value : $s->status,
                    'earning' => round((float) $s->items()->sum('artist_earning'), 2),
                    'placed_at' => $s->order?->placed_at?->toIso8601String(),
                ]),
        ];
    }

    /**
     * How soon each kind of waiting work should be done. Urgent: a customer's money or parcel, an artist's pay,
     * a legal report, or an offer that runs out. Later: things that can wait a day or two.
     */
    private const LEVEL = [
        'payments' => 'urgent', 'cod' => 'urgent', 'returns' => 'urgent', 'payouts' => 'urgent', 'advances' => 'urgent', 'copyright' => 'urgent',
        'artworks' => 'soon', 'artists' => 'soon', 'messages' => 'soon', 'contact' => 'soon', 'reviews' => 'later',
        'orders' => 'urgent', 'offers' => 'urgent', 'viewings' => 'soon', 'questions' => 'soon', 'commissions' => 'soon', 'changes' => 'later',
    ];

    private function artistAttention(ArtistProfile $artist): array
    {
        $own = fn ($q) => $q->where('artist_profile_id', $artist->id);

        return array_map(fn ($i) => $i + ['level' => self::LEVEL[$i['key']] ?? 'soon'], [
            ['key' => 'orders', 'label' => 'New orders to confirm', 'href' => '/artist/orders',
                'count' => Shipment::where('artist_profile_id', $artist->id)->where('status', ShipmentStatus::Pending->value)
                    ->whereHas('order', fn ($q) => $q->where('status', OrderStatus::Processing->value))->count()],
            ['key' => 'messages', 'label' => 'Unread messages', 'href' => '/artist/messages', 'count' => Messenger::artistUnreadCount($artist->id)],
            ['key' => 'offers', 'label' => 'Price offers waiting', 'href' => '/artist/offers',
                'count' => \App\Models\Offer::where('artist_profile_id', $artist->id)->where('status', \App\Models\Offer::PENDING)->where('expires_at', '>', now())->count()],
            ['key' => 'commissions', 'label' => 'Custom artwork requests', 'href' => '/artist/commissions',
                'count' => CommissionRequest::where('artist_profile_id', $artist->id)->where('status', CommissionRequest::REQUESTED)->count()],
            ['key' => 'viewings', 'label' => 'Viewing requests', 'href' => '/artist/viewings',
                'count' => \App\Models\ViewingAppointment::where('artist_profile_id', $artist->id)->where('status', 'requested')->count()],
            ['key' => 'questions', 'label' => 'Questions to answer', 'href' => '/artist/feedback',
                'count' => ArtworkQuestion::where('status', ArtworkQuestion::PENDING)->whereHas('artwork', $own)->count()],
            ['key' => 'changes', 'label' => 'Artworks needing changes', 'href' => '/artist/artworks',
                'count' => Artwork::where('artist_profile_id', $artist->id)->where('status', ArtworkStatus::ChangesRequested->value)->count()],
        ]);
    }
}
