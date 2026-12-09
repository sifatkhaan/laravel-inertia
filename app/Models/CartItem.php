<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['gift_wrap' => 'boolean'];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ArtworkVariant::class, 'artwork_variant_id');
    }

    /** An accepted price offer this line is bought at (step 3.9). */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }
}
