<?php

namespace App\Services;

use App\Enums\OrderPaymentStatus;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Models\Certificate;
use App\Models\OrderItem;
use App\Models\Shipment;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Certificates of Authenticity (step 5.2): one per original artwork that reached its buyer and was paid for.
 * Open-edition prints have none; numbered prints do. Issued when the parcel is delivered (and, for older orders, the first time the buyer
 * opens the order).
 */
class Certificates
{
    /** No 0/O or 1/I, so a code read off paper is typed right. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function eligible(OrderItem $item): bool
    {
        $item->loadMissing('order', 'shipment', 'variant');
        // Originals, and numbered prints (step 5.5); open-edition prints have none.
        $numbered = $item->variant?->type === 'print' && $item->variant->edition_size && $item->edition_number;
        if (($item->variant?->type !== 'original' && !$numbered) || !$item->variant->artwork_id) {
            return false;
        }
        if (!in_array($item->shipment?->status, [ShipmentStatus::Delivered, ShipmentStatus::Completed], true)) {
            return false;
        }
        if (!in_array($item->order?->payment_status, [OrderPaymentStatus::Paid, OrderPaymentStatus::PartiallyRefunded], true)) {
            return false;
        }

        return !$item->returns()->whereIn('status', [ReturnStatus::Approved->value, ReturnStatus::Received->value, ReturnStatus::Refunded->value])->exists();
    }

    /** The item's certificate, issued now if it has none and may have one. */
    public static function for(OrderItem $item): ?Certificate
    {
        $existing = $item->certificate()->first();
        if ($existing || !self::eligible($item)) {
            return $existing;
        }
        try {
            return $item->certificate()->create(['code' => self::newCode(), 'issued_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return $item->certificate()->first(); // issued at the same moment elsewhere
        }
    }

    public static function forShipment(Shipment $shipment): void
    {
        foreach ($shipment->items()->get() as $item) {
            self::for($item);
        }
    }

    /** BB-XXXX-XXXX-XXXX: 60 random bits, so codes can't be guessed. */
    public static function newCode(): string
    {
        do {
            $chars = '';
            for ($i = 0; $i < 12; $i++) {
                $chars .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $code = 'BB-' . implode('-', str_split($chars, 4));
        } while (Certificate::where('code', $code)->exists());

        return $code;
    }

    /** What a typed code looks like once cleaned (spaces, lower case, missing dashes). */
    public static function normalise(string $code): string
    {
        $raw = preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
        if (str_starts_with($raw, 'BB')) {
            $raw = substr($raw, 2);
        }

        return strlen($raw) === 12 ? 'BB-' . implode('-', str_split($raw, 4)) : '';
    }
}
