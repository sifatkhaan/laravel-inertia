<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A customer's return of an order item ("return" is a reserved word in PHP). */
class ReturnRequest extends Model
{
    protected $table = 'returns';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['refund_amount' => 'decimal:2', 'resolved_at' => 'datetime'];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'return_id');
    }
}
