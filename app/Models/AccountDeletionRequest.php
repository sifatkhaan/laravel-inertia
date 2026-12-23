<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone asking for their account to be deleted, as the privacy policy promises. */
class AccountDeletionRequest extends Model
{
    public const OPEN = 'open';

    public const WITHDRAWN = 'withdrawn';

    public const ERASED = 'erased';

    protected $fillable = ['user_id'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
