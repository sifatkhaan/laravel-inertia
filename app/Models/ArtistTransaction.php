<?php

namespace App\Models;

use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Artist money ledger. Rows are only added, never changed or deleted;
 * fix a mistake with an "adjustment" row.
 */
class ArtistTransaction extends Model
{
    protected $guarded = ['id', 'balance_after'];

    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'available_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Ledger rows cannot be changed; add an adjustment.'));
        static::deleting(fn () => throw new LogicException('Ledger rows cannot be deleted; add an adjustment.'));
    }

    /** Add a row and compute its running balance, locking the artist's rows. */
    public static function record(ArtistProfile $artist, TransactionType $type, float $amount, array $attributes = []): self
    {
        return DB::transaction(function () use ($artist, $type, $amount, $attributes) {
            $last = static::where('artist_profile_id', $artist->id)->lockForUpdate()->latest('id')->value('balance_after');

            $row = new static(['artist_profile_id' => $artist->id, 'type' => $type, 'amount' => $amount] + $attributes);
            $row->balance_after = round((float) $last + $amount, 2);
            $row->save();

            return $row;
        });
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class, 'artist_profile_id');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
