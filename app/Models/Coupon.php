<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    use RecordsActivity;

    public const SCOPE_REGISTRATION = 'registration';

    public const SCOPE_ORDER = 'order';

    public const TYPE_PERCENT = 'percent';

    public const TYPE_FIXED = 'fixed';

    public const TYPE_FREE = 'free';

    public const TYPES = [self::TYPE_PERCENT, self::TYPE_FIXED, self::TYPE_FREE];

    // used_count only changes when a coupon is counted (RegistrationFee::lock).
    protected $guarded = ['id', 'used_count'];

    protected function activityAttributes(): array
    {
        return ['code', 'scope', 'type', 'value', 'max_discount', 'min_amount', 'usage_limit', 'per_user_limit', 'user_id', 'starts_at', 'ends_at', 'is_active'];
    }

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'min_amount' => 'decimal:2',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
            'per_user_limit' => 'integer',
            'user_id' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(fn (Coupon $coupon) => $coupon->code = strtoupper(trim((string) $coupon->code)));
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /** Only this person may use it (null = anyone). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
