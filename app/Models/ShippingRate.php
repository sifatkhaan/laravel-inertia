<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;

class ShippingRate extends Model
{
    use RecordsActivity;

    /** Delivery charges are money: every change is in the activity log. */
    protected function activityAttributes(): array
    {
        return ['zone', 'min_weight', 'max_weight', 'fee', 'fragile_surcharge'];
    }

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'min_weight' => 'decimal:2',
            'max_weight' => 'decimal:2',
            'fee' => 'decimal:2',
            'fragile_surcharge' => 'decimal:2',
        ];
    }
}
