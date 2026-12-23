<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PayoutStatus;
use App\Enums\TransactionType;
use App\Models\ArtistRegistration;
use App\Models\ArtistTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Refund;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Money reports (step 5.4): sales, commission and each artist's earnings for a date range, on screen and as CSV.
 * Days are Bangladesh days. The files carry no customer names, phone numbers or addresses.
 */
class Reports
{
    public const TZ = 'Asia/Dhaka';

    public const MAX_DAYS = 366;

    /**
     * The range asked for, as UTC moments covering whole Bangladesh days. Defaults to this month so far.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string, 3: string}
     */
    public static function range(?string $from, ?string $to): array
    {
        $today = CarbonImmutable::now(self::TZ);
        try {
            $start = $from ? CarbonImmutable::createFromFormat('!Y-m-d', $from, self::TZ) : $today->startOfMonth();
            $end = $to ? CarbonImmutable::createFromFormat('!Y-m-d', $to, self::TZ) : $today->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['from' => __('Pick the dates again.')]);
        }
        if (!$start || !$end || $start->format('Y-m-d') !== ($from ?? $start->format('Y-m-d')) || $end->format('Y-m-d') !== ($to ?? $end->format('Y-m-d'))) {
            throw ValidationException::withMessages(['from' => __('Pick the dates again.')]);
        }
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['to' => __('The end date must be on or after the start date.')]);
        }
        if ($start->diffInDays($end) + 1 > self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => __('Pick at most :days days at a time.', ['days' => self::MAX_DAYS])]);
        }

        return [$start->startOfDay()->utc(), $end->endOfDay()->utc(), $start->format('Y-m-d'), $end->format('Y-m-d')];
    }

    /** The platform's side of the range: money in, money out and what we kept. */
    public function platform(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $received = fn (string $type) => round((float) Payment::where('payable_type', $type)
            ->whereIn('status', [PaymentStatus::Success->value, PaymentStatus::Refunded->value])
            ->whereBetween('paid_at', [$from, $to])->sum('amount'), 2);

        $placed = Order::whereBetween('placed_at', [$from, $to]);
        $kept = (clone $placed)->where('status', '!=', OrderStatus::Cancelled->value);

        $delivered = $this->deliveredItems($from, $to);
        $commission = round((float) (clone $delivered)->sum('order_items.commission_amount'), 2);

        $refunds = Refund::where('status', 'done')->whereBetween('processed_at', [$from, $to]);
        $commissionBack = 0.0;
        $couponBack = 0.0;
        (clone $refunds)->whereNotNull('return_id')->with(['returnRequest.orderItem.shipment:id,delivered_at', 'returnRequest.orderItem.order'])->get()
            ->each(function (Refund $r) use (&$commissionBack, &$couponBack) {
                $item = $r->returnRequest?->orderItem;
                if ($item && $item->shipment?->delivered_at) {
                    $split = ReturnDesk::split($item, (float) $r->amount);
                    $commissionBack += $split['commission'];
                    $couponBack += $split['coupon'];
                }
            });

        // Bringing returned artworks back is on us.
        $returnCourier = round((float) \App\Models\ReturnRequest::whereBetween('received_at', [$from, $to])->sum('return_courier_cost'), 2);
        $discounts = round((float) (clone $kept)->sum('discount_total'), 2);
        $fees = $received((new ArtistRegistration)->getMorphClass());
        $payouts = Payout::where('status', PayoutStatus::Paid->value)->whereBetween('processed_at', [$from, $to]);
        // Custom artwork advances still with their request (a used one moved onto its order and counts there).
        $advances = $received((new \App\Models\CommissionRequest)->getMorphClass());
        // Our commission on advances the artist kept after a late cancel.
        $advanceCommission = round(-1 * (float) ArtistTransaction::where('type', TransactionType::Commission->value)
            ->where('entry_key', 'like', 'deposit-commission:%')->whereBetween('created_at', [$from, $to])->sum('amount'), 2);

        return [
            'orders' => (clone $placed)->count(),
            'orders_cancelled' => (clone $placed)->where('status', OrderStatus::Cancelled->value)->count(),
            'orders_value' => round((float) (clone $kept)->sum('grand_total'), 2),
            'received_orders' => $received((new Order)->getMorphClass()),
            'registration_fees' => $fees,
            'received_advances' => $advances,
            'advance_commission' => $advanceCommission,
            'items_delivered' => (int) (clone $delivered)->sum('order_items.quantity'),
            'sales_delivered' => round((float) (clone $delivered)->sum('order_items.line_total'), 2),
            'commission' => $commission,
            'commission_back' => round($commissionBack, 2),
            'discounts' => $discounts,
            'refunds' => round((float) (clone $refunds)->sum('amount'), 2),
            'refunds_count' => (clone $refunds)->count(),
            'payouts' => round((float) (clone $payouts)->sum('amount'), 2),
            'payouts_count' => (clone $payouts)->count(),
            'return_courier' => $returnCourier,
            'coupon_back' => round($couponBack, 2),
            'net' => round($commission + $advanceCommission - $commissionBack + $couponBack + $fees - $discounts - $returnCourier, 2),
        ];
    }

    /**
     * Each artist's ledger in the range, from the same lines their own earnings page adds up.
     *
     * @return list<array{id: int, name: string, sales: float, commission: float, refunds: float, adjustments: float, earned: float, paid_out: float}>
     */
    public function byArtist(CarbonImmutable $from, CarbonImmutable $to, ?int $artistId = null): array
    {
        $refund = TransactionType::Refund->value;

        return ArtistTransaction::query()
            ->join('artist_profiles', 'artist_profiles.id', '=', 'artist_transactions.artist_profile_id')
            ->whereBetween('artist_transactions.created_at', [$from, $to])
            ->when($artistId, fn ($q) => $q->where('artist_transactions.artist_profile_id', $artistId))
            ->selectRaw('artist_profiles.id, artist_profiles.display_name as name,
                sum(case when type = ? then amount else 0 end) as sales,
                sum(case when type = ? then -amount else 0 end) as commission,
                sum(case when type = ? and (entry_key is null or entry_key like ?) then -amount else 0 end) as refunds,
                sum(case when type = ? then amount else 0 end) as adjustments,
                sum(case when type = ? then -amount else 0 end) as paid_out', [
                TransactionType::Sale->value, TransactionType::Commission->value, $refund, 'refund:%',
                TransactionType::Adjustment->value, TransactionType::Payout->value,
            ])
            ->groupBy('artist_profiles.id', 'artist_profiles.display_name')
            ->orderByDesc('sales')->get()
            ->map(fn ($a) => [
                'id' => (int) $a->id,
                'name' => $a->name,
                'sales' => round((float) $a->sales, 2),
                'commission' => round((float) $a->commission, 2),
                'refunds' => round((float) $a->refunds, 2),
                'adjustments' => round((float) $a->adjustments, 2),
                'earned' => round((float) $a->sales - (float) $a->commission - (float) $a->refunds + (float) $a->adjustments, 2),
                'paid_out' => round((float) $a->paid_out, 2),
            ])->all();
    }

    /** Order items whose parcel was delivered in the range. */
    public function deliveredItems(CarbonImmutable $from, CarbonImmutable $to, ?int $artistId = null): Builder
    {
        return OrderItem::query()
            ->join('shipments', 'shipments.id', '=', 'order_items.shipment_id')
            ->whereBetween('shipments.delivered_at', [$from, $to])
            ->when($artistId, fn ($q) => $q->where('order_items.artist_profile_id', $artistId));
    }

    /* ---------- CSV ---------- */

    public function salesCsv(CarbonImmutable $from, CarbonImmutable $to, ?int $artistId = null): StreamedResponse
    {
        $rows = function () use ($from, $to, $artistId) {
            $query = $this->deliveredItems($from, $to, $artistId)
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->join('artist_profiles', 'artist_profiles.id', '=', 'order_items.artist_profile_id')
                ->select('order_items.*', 'shipments.delivered_at', 'orders.number as order_number', 'orders.payment_method',
                    'artist_profiles.display_name as artist_name')
                ->selectSub(DB::table('returns')->whereColumn('returns.order_item_id', 'order_items.id')->latest('id')->limit(1)->select('status'), 'return_status')
                ->orderBy('shipments.delivered_at')->orderBy('order_items.id');

            foreach ($query->lazy(500) as $i) {
                yield [
                    self::day($i->delivered_at), $i->order_number, $i->artist_name, $i->title, (int) $i->quantity,
                    (float) $i->unit_price, (float) $i->line_total, (float) $i->gift_wrap_fee, (float) $i->commission_rate,
                    (float) $i->commission_amount, ReturnDesk::artistNet($i), $i->payment_method, $i->return_status ?? '',
                ];
            }
        };

        return self::csv('sales', $from, $to, [
            'Delivered on', 'Order', 'Artist', 'Artwork', 'Quantity', 'Unit price', 'Line total', 'Gift wrap',
            'Commission %', 'Commission', 'Artist earning', 'Payment method', 'Return',
        ], $rows);
    }

    public function artistsCsv(CarbonImmutable $from, CarbonImmutable $to): StreamedResponse
    {
        $rows = function () use ($from, $to) {
            foreach ($this->byArtist($from, $to) as $a) {
                yield [$a['name'], $a['sales'], $a['commission'], $a['refunds'], $a['adjustments'], $a['earned'], $a['paid_out']];
            }
        };

        return self::csv('artists', $from, $to, ['Artist', 'Sales', 'Commission', 'Refunds', 'Adjustments', 'Earned', 'Paid out'], $rows);
    }

    public function ledgerCsv(CarbonImmutable $from, CarbonImmutable $to, ?int $artistId = null): StreamedResponse
    {
        $rows = function () use ($from, $to, $artistId) {
            $query = ArtistTransaction::query()
                ->join('artist_profiles', 'artist_profiles.id', '=', 'artist_transactions.artist_profile_id')
                ->whereBetween('artist_transactions.created_at', [$from, $to])
                ->when($artistId, fn ($q) => $q->where('artist_transactions.artist_profile_id', $artistId))
                ->select('artist_transactions.*', 'artist_profiles.display_name as artist_name')
                ->orderBy('artist_transactions.id');

            foreach ($query->lazyById(500, 'artist_transactions.id', 'id') as $t) {
                yield array_merge(
                    [self::time($t->created_at)],
                    $artistId ? [] : [$t->artist_name],
                    [$t->type->value, (float) $t->amount, (float) $t->balance_after, $t->available_at ? self::day($t->available_at) : '', (string) $t->description],
                );
            }
        };
        $head = array_merge(['Date'], $artistId ? [] : ['Artist'], ['Type', 'Amount', 'Balance after', 'Can withdraw from', 'Details']);

        return self::csv('ledger', $from, $to, $head, $rows);
    }

    public function refundsCsv(CarbonImmutable $from, CarbonImmutable $to): StreamedResponse
    {
        $rows = function () use ($from, $to) {
            $query = Refund::where('status', 'done')->whereBetween('processed_at', [$from, $to])
                ->with(['payment.payable', 'returnRequest.orderItem:id,title'])->orderBy('id');
            foreach ($query->lazy(200) as $r) {
                $payable = $r->payment?->payable;
                yield [
                    self::time($r->processed_at), $payable instanceof Order ? $payable->number : '',
                    $r->returnRequest?->orderItem?->title ?? '', $r->return_id ? 'return' : 'cancelled',
                    (float) $r->amount, (string) $r->gateway_refund_id,
                    $r->returnRequest?->return_courier_cost !== null ? (float) $r->returnRequest->return_courier_cost : '',
                ];
            }
        };

        return self::csv('refunds', $from, $to, ['Refunded on', 'Order', 'Artwork', 'Why', 'Amount', 'Transaction ID', 'Return courier cost'], $rows);
    }

    /**
     * Streams a CSV that Excel opens with Bangla intact. Text that a spreadsheet would read as a formula is
     * written with a leading apostrophe, so a title like "=HYPERLINK(...)" stays plain text.
     *
     * @param  list<string>  $head
     */
    public static function csv(string $name, CarbonImmutable $from, CarbonImmutable $to, array $head, callable $rows): StreamedResponse
    {
        $file = sprintf('borno-bilash-%s-%s-to-%s.csv', $name, $from->setTimezone(self::TZ)->format('Y-m-d'), $to->setTimezone(self::TZ)->format('Y-m-d'));

        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($h) => __($h), $head), ',', '"', '');
            foreach ($rows() as $row) {
                fputcsv($out, array_map([self::class, 'cell'], $row), ',', '"', '');
            }
            fclose($out);
        }, $file, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function cell(mixed $value): string|int|float
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        $value = Str::of((string) $value)->replace(["\r", "\n"], ' ')->toString();

        return preg_match('/^[=+\-@\t]/', $value) ? "'" . $value : $value;
    }

    private static function day($at): string
    {
        return $at ? CarbonImmutable::parse($at)->setTimezone(self::TZ)->format('Y-m-d') : '';
    }

    private static function time($at): string
    {
        return $at ? CarbonImmutable::parse($at)->setTimezone(self::TZ)->format('Y-m-d H:i') : '';
    }
}
