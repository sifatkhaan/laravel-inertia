<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayoutMethod extends Model
{
    protected $guarded = ['id', 'verified_at'];

    protected $hidden = ['account_number'];

    protected function casts(): array
    {
        return ['account_number' => 'encrypted', 'is_default' => 'boolean', 'verified_at' => 'datetime'];
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class, 'artist_profile_id');
    }

    /** Last 4 digits only, for showing on screen. */
    public function maskedNumber(): string
    {
        return '****' . substr((string) $this->account_number, -4);
    }
}
