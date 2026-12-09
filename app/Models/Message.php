<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message. `masked_body` is what the other side sees; `body` (what was typed) is only shown to the team,
 * and only for flagged messages.
 */
class Message extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['was_flagged' => 'boolean', 'reviewed_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
