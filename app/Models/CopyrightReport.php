<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone says an artwork copies their work (step 5.2). Only the team reads it; the reporter's details are
 * never shown to the artist. Open → investigating → upheld (artwork taken down, maybe the artist suspended)
 * or dismissed.
 */
class CopyrightReport extends Model
{
    use RecordsActivity;

    public const OPEN = 'open';

    public const INVESTIGATING = 'investigating';

    public const UPHELD = 'upheld';

    public const DISMISSED = 'dismissed';

    public const ACTION_NONE = 'none';

    public const ACTION_TAKEN_DOWN = 'taken_down';

    public const ACTION_SUSPENDED = 'suspended';

    protected $guarded = ['id', 'status', 'action', 'resolution_note', 'resolved_by', 'resolved_at', 'handled_by', 'handled_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime', 'handled_at' => 'datetime'];
    }

    protected function activityAttributes(): array
    {
        return ['status', 'action', 'resolution_note', 'resolved_by', 'handled_by'];
    }

    public function isClosed(): bool
    {
        return in_array($this->status, [self::UPHELD, self::DISMISSED], true);
    }

    public function artwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class)->withTrashed();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
