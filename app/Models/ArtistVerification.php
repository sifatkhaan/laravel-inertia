<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArtistVerification extends Model
{
    protected $guarded = ['id', 'status', 'verified_by', 'verified_at'];

    protected $hidden = ['nid_number'];

    protected function casts(): array
    {
        return ['nid_number' => 'encrypted', 'verified_at' => 'datetime'];
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class, 'artist_profile_id');
    }
}
