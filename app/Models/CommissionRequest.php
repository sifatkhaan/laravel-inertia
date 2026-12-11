<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer asking an artist to make a piece for them (step 5.5).
 * requested → quoted → accepted (making) → ready (the finished piece is on sale to them only); or declined,
 * cancelled, or the quote ran out.
 */
class CommissionRequest extends Model
{
    public const REQUESTED = 'requested';

    public const QUOTED = 'quoted';

    public const MAKING = 'making';

    public const READY = 'ready';

    public const DECLINED = 'declined';

    public const CANCELLED = 'cancelled';

    public const EXPIRED = 'expired';

    /** Still going: counts toward the limits. */
    public const OPEN = [self::REQUESTED, self::QUOTED, self::MAKING, self::READY];

    protected $guarded = ['id', 'status', 'quote_price', 'quote_days', 'quote_expires_at', 'artwork_id', 'responded_at', 'accepted_at', 'ready_at', 'closed_at'];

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

    /** A quote past its date counts as run out, even before anything marks it. */
    public function currentStatus(): string
    {
        return $this->status === self::QUOTED && $this->quote_expires_at?->isPast() ? self::EXPIRED : $this->status;
    }

    /** Bought: an order holds the finished piece. */
    public function ordered(): bool
    {
        return $this->artwork_id && OrderItem::whereHas('variant', fn ($q) => $q->where('artwork_id', $this->artwork_id))
            ->whereHas('shipment', fn ($q) => $q->where('status', '!=', \App\Enums\ShipmentStatus::Cancelled->value))->exists();
    }
}
