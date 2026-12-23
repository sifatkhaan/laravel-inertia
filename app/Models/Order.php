<?php

namespace App\Models;

use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Order extends Model
{
    use RecordsActivity;

    /** Order and payment status changes are in the activity log (not the address). */
    protected function activityAttributes(): array
    {
        return ['status', 'payment_status', 'payment_method', 'grand_total'];
    }

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => OrderPaymentStatus::class,
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'shipping_total' => 'decimal:2',
            'insurance_total' => 'decimal:2',
            'gift_wrap_total' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'shipping_address' => 'array',
            'billing_address' => 'array',
            'placed_at' => 'datetime',
        ];
    }

    /** bKash/Nagad payments to compare with the statement, and online payments that need a person. */
    public function scopePaymentToCheck($query): void
    {
        $query->where(fn ($q) => $q->where(fn ($q) => $q->where('status', OrderStatus::Pending->value)->whereIn('payment_method', ['manual_bkash', 'manual_nagad']))
            ->orWhereHas('payments', fn ($p) => $p->where('status', \App\Enums\PaymentStatus::Review->value)));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    /**
     * Payments and history point at an order by type and id, with no database link. When an order is deleted
     * they go with it, so a later order that gets the same id never shows someone else's payment.
     */
    protected static function booted(): void
    {
        static::deleting(function (Order $order) {
            $shipments = $order->shipments()->pluck('id');
            $order->payments()->delete();
            $order->statusHistory()->delete();
            OrderStatusHistory::where('statusable_type', (new Shipment)->getMorphClass())->whereIn('statusable_id', $shipments)->delete();
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    public function statusHistory(): MorphMany
    {
        return $this->morphMany(OrderStatusHistory::class, 'statusable');
    }
}
