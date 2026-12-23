<?php

namespace App\Models;

use App\Enums\ReturnStatus;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A customer's return of an order line (step 4.3; "return" is a reserved word in PHP). The refund number is
 * encrypted and never logged; the photos sit on the private disk and are served only to the team.
 */
class ReturnRequest extends Model implements HasMedia
{
    use InteractsWithMedia, RecordsActivity;

    public const REASONS = ['damaged', 'not_as_described', 'wrong_item', 'other'];

    protected $table = 'returns';

    protected $guarded = ['id'];

    protected $hidden = ['refund_to_number'];

    protected function casts(): array
    {
        return [
            'status' => ReturnStatus::class,
            'refund_amount' => 'decimal:2',
            'return_courier_cost' => 'decimal:2',
            'refund_to_number' => 'encrypted',
            'needs_return' => 'boolean',
            'resolved_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    protected function activityAttributes(): array
    {
        return ['status', 'reason', 'refund_amount', 'return_courier_cost', 'needs_return', 'decision_note', 'received_at', 'resolved_by'];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')->useDisk('originals')->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'return_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status->value, ReturnStatus::open(), true);
    }

    /** "bKash •••• 5678": all anyone sees unless the number is asked for on purpose. */
    public function maskedRefundTo(): ?string
    {
        return self::mask($this->refund_to_type, $this->refund_to_number);
    }

    public static function mask(?string $type, ?string $number): ?string
    {
        if (!$number) {
            return null;
        }

        return trim(($type === 'nagad' ? 'Nagad' : 'bKash') . ' •••• ' . substr($number, -4));
    }
}
