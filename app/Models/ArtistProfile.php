<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use App\Enums\ArtistStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ArtistProfile extends Model
{
    use HasFactory, RecordsActivity;

    /** Fields whose changes are written to the activity log. */
    protected function activityAttributes(): array
    {
        return ['display_name', 'status', 'commission_rate', 'is_featured'];
    }

    protected $guarded = ['id', 'status', 'reviewed_by', 'reviewed_at', 'commission_rate', 'is_featured',
        'rating_avg', 'rating_count', 'followers_count'];

    protected function casts(): array
    {
        return [
            'status' => ArtistStatus::class,
            'social_links' => 'array',
            'commission_rate' => 'decimal:2',
            'rating_avg' => 'decimal:2',
            'is_featured' => 'boolean',
            'reviewed_at' => 'datetime',
            'agreement_accepted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(ArtistVerification::class);
    }

    public function payoutMethods(): HasMany
    {
        return $this->hasMany(PayoutMethod::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(ArtistRegistration::class);
    }

    public function artworks(): HasMany
    {
        return $this->hasMany(Artwork::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(ArtistTransaction::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'artist_follows')->withTimestamps();
    }

    public function isApproved(): bool
    {
        return $this->status === ArtistStatus::Approved;
    }

    /** The agreed rate, or the default; never below the platform minimum. */
    public function effectiveCommissionRate(): float
    {
        $minimum = (float) Setting::get('commission.minimum_rate', 15);
        $rate = $this->commission_rate ?? Setting::get('commission.default_rate', $minimum);

        return max((float) $rate, $minimum);
    }

    /** Everything in the ledger, including money still in escrow. */
    public function balance(): float
    {
        return (float) $this->transactions()->sum('amount');
    }

    /** Money that can be withdrawn now (escrow has ended). */
    public function availableBalance(): float
    {
        return (float) $this->transactions()
            ->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now()))
            ->sum('amount');
    }
}
