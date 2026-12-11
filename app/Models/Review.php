<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * A buyer's review of an artwork they received (step 5.1). Shown only once the team approves it. Photos sit on
 * the private disk, saved again without metadata, and are served only for an approved review (or to its
 * author and the team).
 */
class Review extends Model implements HasMedia
{
    use InteractsWithMedia;
    use RecordsActivity;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const HIDDEN = 'hidden';

    protected $guarded = ['id', 'status', 'artist_reply', 'replied_at', 'hidden_reason', 'moderated_by', 'moderated_at'];

    protected function casts(): array
    {
        return ['replied_at' => 'datetime', 'moderated_at' => 'datetime', 'rating' => 'integer'];
    }

    protected function activityAttributes(): array
    {
        return ['status', 'rating', 'hidden_reason', 'moderated_by', 'replied_at'];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')->useDisk('originals')->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function artwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function isVerifiedPurchase(): bool
    {
        return $this->order_item_id !== null;
    }

    /** Addresses of the photos, through the controller that checks who may see them. */
    public function photoUrls(): array
    {
        return $this->getMedia('photos')->map(fn ($m) => route('reviews.photo', [$this->id, $m->id], false))->values()->all();
    }
}
