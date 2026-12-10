<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Models\ArtistProfile;
use App\Models\ArtistTransaction;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The artist's money (step 4.1). Each delivered artwork adds two lines to the add-only ledger: the sale (+) and
 * the platform's commission (−), both taken from the amounts saved on the order line at checkout, so a later
 * change of rate never changes an old sale. The artist also gets any gift-wrap and fragile-packing fee, since
 * they do that work. The money is held until the return window and escrow are over; only then can it be
 * withdrawn. Mistakes are put right with an adjustment line by the team, never by changing a line.
 */
class Ledger
{
    /** An adjustment can't be bigger than this either way, so a slip of the keyboard can't add a fortune. */
    public const MAX_ADJUSTMENT = 1000000;

    /** Days after delivery before the money can be withdrawn: the longer of the escrow and return window. */
    public static function holdDays(): int
    {
        return max((int) Setting::get('order.escrow_days', 7), (int) Setting::get('order.return_window_days', 7), 0);
    }

    /**
     * Writes the lines for a parcel that has just been delivered. Call it inside the delivery's transaction.
     * Safe to call twice: every line has its own key.
     */
    public function delivered(Shipment $shipment): void
    {
        $shipment->loadMissing(['items', 'order', 'artist']);
        $artist = $shipment->artist;
        if (!$artist) {
            return;
        }
        $release = ($shipment->delivered_at ?? now())->copy()->addDays(self::holdDays());
        $number = $shipment->order->number;

        foreach ($shipment->items as $item) {
            ArtistTransaction::record($artist, TransactionType::Sale, (float) $item->line_total, [
                'entry_key' => "sale:item:{$item->id}",
                'reference_type' => $item->getMorphClass(), 'reference_id' => $item->id,
                'available_at' => $release,
                'description' => mb_substr("{$item->title} × {$item->quantity} ({$number})", 0, 255),
            ]);
            if ((float) $item->commission_amount > 0) {
                ArtistTransaction::record($artist, TransactionType::Commission, -1 * (float) $item->commission_amount, [
                    'entry_key' => "commission:item:{$item->id}",
                    'reference_type' => $item->getMorphClass(), 'reference_id' => $item->id,
                    'available_at' => $release,
                    'description' => mb_substr((float) $item->commission_rate . "% · {$item->title} ({$number})", 0, 255),
                ]);
            }
            if ((float) $item->gift_wrap_fee > 0) {
                ArtistTransaction::record($artist, TransactionType::Sale, (float) $item->gift_wrap_fee, [
                    'entry_key' => "giftwrap:item:{$item->id}",
                    'reference_type' => $item->getMorphClass(), 'reference_id' => $item->id,
                    'available_at' => $release,
                    'description' => mb_substr("{$item->title} ({$number})", 0, 255),
                ]);
            }
        }
        if ((float) $shipment->packaging_fee > 0) {
            ArtistTransaction::record($artist, TransactionType::Sale, (float) $shipment->packaging_fee, [
                'entry_key' => "packing:shipment:{$shipment->id}",
                'reference_type' => $shipment->getMorphClass(), 'reference_id' => $shipment->id,
                'available_at' => $release,
                'description' => $number,
            ]);
        }
    }

    /** A correction by the team (+ adds money, − takes it). Usable at once; the reason is kept with it. */
    public function adjust(ArtistProfile $artist, float $amount, string $reason, User $by): ArtistTransaction
    {
        $amount = round($amount, 2);
        if ($amount == 0 || abs($amount) > self::MAX_ADJUSTMENT) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount other than zero, up to :max either way.', ['max' => number_format(self::MAX_ADJUSTMENT)])]);
        }

        return DB::transaction(function () use ($artist, $amount, $reason, $by) {
            $row = ArtistTransaction::record($artist, TransactionType::Adjustment, $amount, [
                'description' => mb_substr($reason, 0, 255),
                'created_by' => $by->id,
            ]);
            activity()->performedOn($artist)->causedBy($by)->event('ledger-adjustment')
                ->withProperties(['amount' => $amount, 'reason' => $reason, 'transaction_id' => $row->id])
                ->log('Ledger adjustment');

            return $row;
        });
    }

    /**
     * Totals for one artist. "held" is money waiting for its release date; "available" can be withdrawn
     * (never shown below zero: a debt is kept against future sales).
     *
     * @return array{sales: float, commission: float, refunds: float, payouts: float, adjustments: float, balance: float, held: float, available: float}
     */
    public function summary(ArtistProfile $artist): array
    {
        $byType = ArtistTransaction::where('artist_profile_id', $artist->id)
            ->selectRaw('type, sum(amount) as total')->groupBy('type')->pluck('total', 'type');
        $balance = round((float) $byType->sum(), 2);
        $held = round((float) ArtistTransaction::where('artist_profile_id', $artist->id)->where('available_at', '>', now())->sum('amount'), 2);
        $get = fn (TransactionType $t) => round((float) ($byType[$t->value] ?? 0), 2);

        return [
            'sales' => $get(TransactionType::Sale),
            'commission' => abs($get(TransactionType::Commission)),
            // Only money actually refunded; a return hold and its end cancel out and aren't refunds.
            'refunds' => abs(round((float) ArtistTransaction::where('artist_profile_id', $artist->id)->where('type', TransactionType::Refund->value)
                ->where(fn ($q) => $q->whereNull('entry_key')->orWhere('entry_key', 'like', 'refund:%'))->sum('amount'), 2)),
            'payouts' => abs($get(TransactionType::Payout)),
            'adjustments' => $get(TransactionType::Adjustment),
            'balance' => $balance,
            'held' => $held,
            'available' => max(0, round($balance - $held, 2)),
        ];
    }

    /** One ledger line for a page: what, how much, the running balance, and when it can be withdrawn. */
    public static function row(ArtistTransaction $t, bool $forTeam = false): array
    {
        return [
            'id' => $t->id,
            'type' => $t->type->value,
            // sale, commission, giftwrap, packing (from the line's key), or the type for lines without a key.
            'kind' => $t->entry_key ? (substr_count($t->entry_key, ':') === 2 && str_starts_with($t->entry_key, 'payout:') ? 'payout_back' : explode(':', $t->entry_key)[0]) : $t->type->value,
            'amount' => (float) $t->amount,
            'balance' => (float) $t->balance_after,
            'description' => $t->description,
            'at' => $t->created_at->toIso8601String(),
            'available_at' => $t->available_at?->toIso8601String(),
            'held' => $t->available_at !== null && $t->available_at->isFuture(),
        ] + ($forTeam ? ['by' => $t->creator?->name] : []);
    }
}
