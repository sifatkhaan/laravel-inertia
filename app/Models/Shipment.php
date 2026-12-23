<?php

namespace App\Models;

use App\Enums\ShipmentStatus;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Shipment extends Model implements HasMedia
{
    use InteractsWithMedia, RecordsActivity;

    protected $guarded = ['id'];

    /** Each step of a parcel is in the activity log. */
    protected function activityAttributes(): array
    {
        // Never the handover code.
        return ['status', 'delivery_tier', 'courier', 'tracking_number', 'declared_value', 'insurance_reference', 'cancel_reason', 'customer_confirmed_at'];
    }

    /**
     * Photos of the packed parcel: proof if it arrives broken. They can show the customer's address label,
     * so they stay on the private disk and are only shown through a checked route.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('packing')->useDisk('originals')->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
        // Valuable parcels (step 3.8): the artwork itself before packing, as a record of its condition.
        $this->addMediaCollection('condition')->useDisk('originals')->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    protected function casts(): array
    {
        return [
            'status' => ShipmentStatus::class,
            'declared_value' => 'decimal:2',
            'packaging_fee' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'is_fragile' => 'boolean',
            'confirm_by' => 'datetime',
            'reminded_at' => 'datetime',
            'insurance_fee' => 'decimal:2',
            // Kept encrypted: the customer may see it on their order page; the team only checks it.
            'handover_code' => 'encrypted',
            'handover_verified_at' => 'datetime',
            'handover_at' => 'datetime',
            'customer_confirmed_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'packed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class, 'artist_profile_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * What the courier collects for this parcel (null when it is already paid): its artworks and gift wrap less their
     * share of a coupon, its delivery, packing and insurance, less an advance already paid on a piece in it.
     */
    public function codAmount(): ?float
    {
        if ($this->order->payment_method !== 'cod') {
            return null;
        }
        $advance = (float) $this->order->deposit_total <= 0 ? 0.0 : (float) CommissionRequest::where('user_id', $this->order->user_id)
            ->where('deposit_outcome', CommissionRequest::DEPOSIT_APPLIED)
            ->whereIn('artwork_id', ArtworkVariant::whereIn('id', $this->items()->select('artwork_variant_id'))->select('artwork_id'))
            ->sum('deposit_amount');

        return max(0, round(\App\Services\ReturnDesk::parcelTotal($this) - $advance, 2));
    }

    public function statusHistory(): MorphMany
    {
        return $this->morphMany(OrderStatusHistory::class, 'statusable');
    }
}
