<?php

namespace App\Models;

use App\Enums\OrderPaymentStatus;
use App\Enums\ReturnStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Certificate of Authenticity for an original artwork that reached its buyer (step 5.2). The code is random
 * and long, so certificates can't be guessed; anyone with it can check it on the site, which shows the artwork
 * but never the owner. It stops being valid if the artwork is given back or the money refunded.
 */
class Certificate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime'];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /** Still true: not returned, not refunded. */
    public function isValid(): bool
    {
        $item = $this->orderItem;
        if (!$item || $item->order?->payment_status === OrderPaymentStatus::Refunded) {
            return false;
        }

        return !$item->returns()->whereIn('status', [ReturnStatus::Approved->value, ReturnStatus::Received->value, ReturnStatus::Refunded->value])->exists();
    }

    public function verifyUrl(): string
    {
        return route('certificates.show', $this->code);
    }
}
