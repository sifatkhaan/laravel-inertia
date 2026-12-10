<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's price offer on an artwork (step 3.9). The artist accepts it, declines it, or answers once with a
 * final price (`counter_amount`) that the customer accepts or declines. An accepted offer is bought at its
 * agreed price before `expires_at`. Only the customer, the artist and the system see offers.
 */
class Offer extends Model
{
    use RecordsActivity;

    public const PENDING = 'pending';

    /** The artist answered with a final price; waiting for the customer. */
    public const COUNTERED = 'countered';

    /** The customer turned down the artist's final price. */
    public const COUNTER_DECLINED = 'counter_declined';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    public const EXPIRED = 'expired';

    public const USED = 'used';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['list_price' => 'decimal:2', 'amount' => 'decimal:2', 'counter_amount' => 'decimal:2', 'expires_at' => 'datetime',
            'responded_at' => 'datetime', 'countered_at' => 'datetime'];
    }

    protected function activityAttributes(): array
    {
        return ['status', 'amount', 'counter_amount', 'expires_at', 'order_id'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ArtworkVariant::class, 'artwork_variant_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class, 'artist_profile_id');
    }

    /** The status as it stands now: a pending or accepted offer past its time has expired. */
    public function currentStatus(): string
    {
        return in_array($this->status, self::OPEN, true) && $this->expires_at->isPast() ? self::EXPIRED : $this->status;
    }

    /** Still waiting for someone, or accepted and not bought yet. */
    public const OPEN = [self::PENDING, self::COUNTERED, self::ACCEPTED];

    /** The price this piece is sold at: the artist's final price if the customer took it, else the customer's offer. */
    public function agreedPrice(): float
    {
        return (float) ($this->counter_amount ?? $this->amount);
    }

    /** Can be bought at the offered price by this user right now. */
    public function usableBy(?User $user): bool
    {
        return $user && (int) $this->user_id === (int) $user->id && $this->currentStatus() === self::ACCEPTED;
    }
}
