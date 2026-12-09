<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer's price offer on an artwork (step 3.9). Accepted ones are bought at `amount` before `expires_at`. */
class Offer extends Model
{
    use RecordsActivity;

    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    public const EXPIRED = 'expired';

    public const USED = 'used';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['list_price' => 'decimal:2', 'amount' => 'decimal:2', 'expires_at' => 'datetime', 'responded_at' => 'datetime'];
    }

    protected function activityAttributes(): array
    {
        return ['status', 'amount', 'expires_at', 'order_id'];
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
        return in_array($this->status, [self::PENDING, self::ACCEPTED], true) && $this->expires_at->isPast() ? self::EXPIRED : $this->status;
    }

    /** Can be bought at the offered price by this user right now. */
    public function usableBy(?User $user): bool
    {
        return $user && (int) $this->user_id === (int) $user->id && $this->currentStatus() === self::ACCEPTED;
    }
}
