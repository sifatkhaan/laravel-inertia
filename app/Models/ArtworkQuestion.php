<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A question about an artwork (step 5.1). Waits for the artist ("pending"); shown on the artwork page once
 * answered ("published"); "hidden" by the artist (not relevant) or the team.
 */
class ArtworkQuestion extends Model
{
    use RecordsActivity;

    public const PENDING = 'pending';

    public const PUBLISHED = 'published';

    public const HIDDEN = 'hidden';

    protected $guarded = ['id', 'status', 'answer', 'answered_at', 'answered_by', 'hidden_reason', 'hidden_by'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }

    protected function activityAttributes(): array
    {
        return ['status', 'answered_at', 'answered_by', 'hidden_reason', 'hidden_by'];
    }

    public function artwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
