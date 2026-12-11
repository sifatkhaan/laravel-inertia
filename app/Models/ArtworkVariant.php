<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArtworkVariant extends Model
{
    use HasFactory, RecordsActivity;

    /** Fields whose changes are written to the activity log. */
    protected function activityAttributes(): array
    {
        return ['label', 'price', 'stock', 'edition_size', 'is_active'];
    }

    protected $guarded = ['id', 'editions_sold'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'compare_at_price' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function artwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class);
    }

    public function isInStock(int $quantity = 1): bool
    {
        return $this->is_active && $this->stock >= $quantity;
    }
}
