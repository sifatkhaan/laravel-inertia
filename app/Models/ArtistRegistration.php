<?php

namespace App\Models;

use App\Enums\RegistrationStatus;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * An artist's registration fee: what it was, the coupon, and what is still due.
 * Every money and status field is set only by App\Services\RegistrationFee (or admin review), never from a form.
 */
class ArtistRegistration extends Model
{
    use RecordsActivity;

    protected $guarded = ['*'];

    protected function activityAttributes(): array
    {
        return ['status', 'fee', 'discount', 'amount_due', 'coupon_id', 'waived_by', 'waiver_note', 'paid_at', 'locked_at'];
    }

    protected function casts(): array
    {
        return [
            'status' => RegistrationStatus::class,
            'fee' => 'decimal:2',
            'discount' => 'decimal:2',
            'amount_due' => 'decimal:2',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    /** The coupon has been counted and the fee can no longer change by the artist. */
    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class, 'artist_profile_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(RegistrationPlan::class, 'registration_plan_id');
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }
}
