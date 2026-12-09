<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One customer and one artist talking on the platform (step 3.9). */
class Conversation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'customer_read_at' => 'datetime', 'artist_read_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class, 'artist_profile_id');
    }

    public function artwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** Conversations this user is in, as the customer or as the artist. */
    public function scopeFor(Builder $query, User $user): Builder
    {
        $artistId = $user->artistProfile?->id;

        return $query->where(fn ($q) => $q->where('user_id', $user->id)
            ->when($artistId, fn ($q) => $q->orWhere('artist_profile_id', $artistId)));
    }

    public function isArtist(User $user): bool
    {
        return (int) $this->artist?->user_id === (int) $user->id;
    }

    public function isCustomer(User $user): bool
    {
        return (int) $this->user_id === (int) $user->id;
    }

    public function unreadFor(User $user): bool
    {
        $read = $this->isCustomer($user) ? $this->customer_read_at : $this->artist_read_at;

        return $this->last_message_at && (!$read || $read->lt($this->last_message_at));
    }
}
