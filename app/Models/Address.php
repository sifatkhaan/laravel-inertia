<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Address extends Model
{
    protected $guarded = ['id', 'user_id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Frozen copy stored on an order, so later edits don't change old orders. */
    public function toSnapshot(): array
    {
        return $this->only(['recipient_name', 'phone', 'division', 'district', 'upazila', 'area', 'address_line', 'postcode']);
    }
}
