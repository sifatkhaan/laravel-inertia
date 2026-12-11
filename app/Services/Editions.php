<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\OrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Prints of an artwork (step 5.5). An open edition has a stock the artist sets; a limited edition has a fixed
 * number of copies, each sold with its own number ("3 / 20") that is never given to two live orders.
 */
class Editions
{
    public const MAX_PRINTS = 5;

    public const MIN_PRICE = 100;

    public const MAX_PRICE = 1000000;

    public const MAX_EDITION = 500;

    public const MAX_STOCK = 1000;

    public static function canHavePrints(Artwork $artwork): bool
    {
        return !$artwork->isObject() && !$artwork->isReserved();
    }

    /**
     * Adds a print, or changes one. Once a limited edition has sold a copy its size is fixed, so the numbers
     * already given stay true.
     *
     * @param  array{label: string, price: int, edition_size?: ?int, stock?: ?int, is_active?: bool}  $data
     */
    public function save(Artwork $artwork, array $data, ?ArtworkVariant $variant = null): ArtworkVariant
    {
        if (!self::canHavePrints($artwork)) {
            throw ValidationException::withMessages(['print' => __('Prints can be added to paintings, drawings and photos only.')]);
        }

        return DB::transaction(function () use ($artwork, $data, $variant) {
            Artwork::whereKey($artwork->id)->lockForUpdate()->first();
            if (!$variant && $artwork->variants()->where('type', 'print')->count() >= self::MAX_PRINTS) {
                throw ValidationException::withMessages(['print' => __('An artwork can have up to :count prints.', ['count' => self::MAX_PRINTS])]);
            }
            $variant = $variant ? ArtworkVariant::whereKey($variant->id)->lockForUpdate()->firstOrFail() : new ArtworkVariant(['artwork_id' => $artwork->id, 'type' => 'print']);
            $size = $data['edition_size'] ?? null;
            $sold = (int) $variant->editions_sold;

            if ($variant->exists && (int) $variant->edition_size !== (int) $size && ($sold > 0 || $this->ever($variant))) {
                throw ValidationException::withMessages(['edition_size' => __('Copies of this print have been sold, so its edition can\'t change.')]);
            }
            $variant->fill([
                'label' => $data['label'],
                'price' => $data['price'],
                'compare_at_price' => null,
                'edition_size' => $size,
                'stock' => $size ? max(0, $size - $sold) : (int) ($data['stock'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
            $variant->save();

            return $variant;
        });
    }

    /** True once any order has used this print, cancelled or not. */
    private function ever(ArtworkVariant $variant): bool
    {
        return OrderItem::where('artwork_variant_id', $variant->id)->exists();
    }

    /**
     * The lowest copy number not held by a live order. Call it inside the checkout transaction, with the
     * variant row locked.
     */
    public static function nextNumber(ArtworkVariant $variant): int
    {
        $taken = OrderItem::where('artwork_variant_id', $variant->id)->whereNotNull('edition_number')
            ->whereHas('shipment', fn ($q) => $q->whereNotIn('status', [ShipmentStatus::Cancelled->value, ShipmentStatus::Returned->value, ShipmentStatus::Refunded->value]))
            ->pluck('edition_number')->map(fn ($n) => (int) $n)->flip();
        for ($n = 1; $n <= (int) $variant->edition_size; $n++) {
            if (!$taken->has($n)) {
                return $n;
            }
        }
        throw ValidationException::withMessages(['cart' => __('All copies of this print have been sold.')]);
    }

    /** "A3 print · 3 / 20" for orders and certificates. */
    public static function describe(?ArtworkVariant $variant, ?int $number): ?string
    {
        if (!$variant || $variant->type !== 'print') {
            return null;
        }

        return $variant->edition_size && $number
            ? __(':label · copy :number of :size', ['label' => $variant->label, 'number' => $number, 'size' => $variant->edition_size])
            : $variant->label;
    }

    /** What a buyer sees for each way to buy the piece. */
    public static function choices(Artwork $artwork): array
    {
        return $artwork->variants()->where('is_active', true)->orderByRaw("type = 'original' desc")->orderBy('price')->get()
            ->map(fn (ArtworkVariant $v) => [
                'id' => $v->id,
                'type' => $v->type,
                'label' => $v->type === 'original' ? __('Original') : $v->label,
                'price' => (float) $v->price,
                'compare_at_price' => $v->compare_at_price > $v->price ? (float) $v->compare_at_price : null,
                'stock' => (int) $v->stock,
                'edition_size' => $v->edition_size ? (int) $v->edition_size : null,
            ])->values()->all();
    }
}
