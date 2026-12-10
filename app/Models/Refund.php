<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money sent back to a customer (step 4.3): for a return, or for a paid parcel that was cancelled. */
class Refund extends Model
{
    use RecordsActivity;

    protected $guarded = ['id'];

    protected $hidden = ['refund_to_number'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'processed_at' => 'datetime', 'refund_to_number' => 'encrypted'];
    }

    protected function activityAttributes(): array
    {
        return ['amount', 'status', 'gateway_refund_id', 'processed_by', 'return_id', 'shipment_id'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class, 'return_id');
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
