<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer asking an artist to make a piece for them (step 5.5).
 * requested → quoted → (advance to pay) → making → ready (the finished piece is on sale to them only); or
 * declined, cancelled, or the quote or the time to pay the advance ran out.
 */
class CommissionRequest extends Model
{
    public const REQUESTED = 'requested';

    public const QUOTED = 'quoted';

    /** Accepted; the advance is not paid (or not checked) yet, so the artist does not start. */
    public const DEPOSIT = 'deposit';

    public const MAKING = 'making';

    public const READY = 'ready';

    public const DECLINED = 'declined';

    public const CANCELLED = 'cancelled';

    public const EXPIRED = 'expired';

    /** Still going: counts toward the limits. */
    public const OPEN = [self::REQUESTED, self::QUOTED, self::DEPOSIT, self::MAKING, self::READY];

    /** What became of a paid advance. */
    public const DEPOSIT_APPLIED = 'applied';

    public const DEPOSIT_REFUND_DUE = 'refund_due';

    public const DEPOSIT_REFUNDED = 'refunded';

    public const DEPOSIT_KEPT = 'kept';

    protected $guarded = ['id', 'status', 'quote_price', 'quote_days', 'quote_expires_at', 'artwork_id', 'responded_at', 'accepted_at', 'ready_at', 'closed_at',
        'deposit_amount', 'deposit_due_by', 'deposit_paid_at', 'deposit_outcome', 'deposit_refund_reference', 'deposit_settled_at'];

    protected function casts(): array
    {
        return [
            'wanted_by' => 'date',
            'quote_price' => 'decimal:2',
            'quote_expires_at' => 'datetime',
            'responded_at' => 'datetime',
            'accepted_at' => 'datetime',
            'ready_at' => 'datetime',
            'closed_at' => 'datetime',
            'deposit_amount' => 'decimal:2',
            'deposit_due_by' => 'datetime',
            'deposit_paid_at' => 'datetime',
            'deposit_settled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class, 'artist_profile_id');
    }

    public function artwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class);
    }

    /** The advance, as a payment row: sent by the customer, then checked by the team. */
    public function payments(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    /** The advance payment still waiting for the team's check, if any. */
    public function depositWaiting(): ?Payment
    {
        return $this->payments()->where('status', \App\Enums\PaymentStatus::Initiated->value)->latest('id')->first();
    }

    /**
     * A quote past its date counts as run out, even before anything marks it; so does an advance not sent in
     * time (one sent and waiting for the team's check does not run out).
     */
    public function currentStatus(): string
    {
        if ($this->status === self::QUOTED && $this->quote_expires_at?->isPast()) {
            return self::EXPIRED;
        }
        if ($this->status === self::DEPOSIT && $this->deposit_due_by?->isPast() && !$this->depositWaiting()) {
            return self::EXPIRED;
        }

        return $this->status;
    }

    /** Bought: an order holds the finished piece. */
    public function ordered(): bool
    {
        return $this->artwork_id && OrderItem::whereHas('variant', fn ($q) => $q->where('artwork_id', $this->artwork_id))
            ->whereHas('shipment', fn ($q) => $q->where('status', '!=', \App\Enums\ShipmentStatus::Cancelled->value))->exists();
    }
}
