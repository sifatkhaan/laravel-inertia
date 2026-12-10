<?php

namespace App\Models;

use App\Enums\PayoutStatus;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A withdrawal an artist asked for (step 4.2). Every status change is in the activity log. */
class Payout extends Model
{
    use RecordsActivity;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => PayoutStatus::class, 'amount' => 'decimal:2', 'processed_at' => 'datetime'];
    }

    protected function activityAttributes(): array
    {
        return ['amount', 'status', 'external_reference', 'processed_by', 'note'];
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class, 'artist_profile_id');
    }

    public function method(): BelongsTo
    {
        return $this->belongsTo(PayoutMethod::class, 'payout_method_id');
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status->value, PayoutStatus::open(), true);
    }
}
