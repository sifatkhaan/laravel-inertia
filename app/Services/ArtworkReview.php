<?php

namespace App\Services;

use App\Enums\ArtworkStatus;
use App\Models\Artwork;
use App\Models\User;
use App\Notifications\ArtworkReviewed;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The team's decision on an artwork sent for review (step 2.5): approve, ask for changes, or reject.
 * Each runs with the artwork row locked and only from "waiting for review", so two reviewers can't decide at
 * once and an old page can't undo a newer decision. Nobody may review their own artwork. The artist is
 * emailed after the decision is saved.
 */
class ArtworkReview
{
    public const APPROVED = 'approved';
    public const CHANGES = 'changes_requested';
    public const REJECTED = 'rejected';

    public function approve(Artwork $artwork, User $reviewer, ?string $note = null): Artwork
    {
        return $this->decide($artwork, $reviewer, self::APPROVED, $note, function (Artwork $locked) {
            // The shop must never show an artwork without a ready picture or a price.
            $photosReady = $locked->getMedia('images')->isNotEmpty() && $locked->getMedia('images')
                ->every(fn (Media $media) => collect(Artwork::IMAGE_SIZES)->keys()->every(fn ($size) => $media->hasGeneratedConversion($size)));
            if (!$photosReady) {
                throw ValidationException::withMessages(['decision' => __('The photos are not ready yet. Try again in a minute.')]);
            }
            if (!$locked->variants()->where('type', 'original')->where('price', '>', 0)->exists()) {
                throw ValidationException::withMessages(['decision' => __('This artwork has no price.')]);
            }

            return [
                'status' => ArtworkStatus::Approved,
                'rejection_reason' => null,
                // First approval puts it on sale from now; a later re-approval keeps its original date.
                'published_at' => $locked->published_at ?? now(),
            ];
        });
    }

    public function requestChanges(Artwork $artwork, User $reviewer, string $reason): Artwork
    {
        return $this->decide($artwork, $reviewer, self::CHANGES, $reason,
            fn () => ['status' => ArtworkStatus::ChangesRequested, 'rejection_reason' => $reason]);
    }

    public function reject(Artwork $artwork, User $reviewer, string $reason): Artwork
    {
        return $this->decide($artwork, $reviewer, self::REJECTED, $reason,
            fn () => ['status' => ArtworkStatus::Rejected, 'rejection_reason' => $reason]);
    }

    public static function isOwnArtwork(Artwork $artwork, User $user): bool
    {
        return $artwork->artist?->user_id === $user->id;
    }

    private function decide(Artwork $artwork, User $reviewer, string $event, ?string $message, callable $changes): Artwork
    {
        $fresh = DB::transaction(function () use ($artwork, $reviewer, $changes, $event, $message) {
            $locked = Artwork::whereKey($artwork->id)->lockForUpdate()->firstOrFail();
            if (self::isOwnArtwork($locked, $reviewer)) {
                throw ValidationException::withMessages(['decision' => __('You cannot review your own artwork. Another team member must do it.')]);
            }
            if ($locked->status !== ArtworkStatus::PendingReview) {
                throw ValidationException::withMessages(['decision' => __('This artwork has changed since the page was opened. Please reload it.')]);
            }

            $locked->forceFill($changes($locked) + ['reviewed_by' => $reviewer->id, 'reviewed_at' => now()])->save();
            activity('review')->performedOn($locked)->causedBy($reviewer)
                ->withProperties(['decision' => $event, 'message' => $message])->log("artwork {$event}");

            return $locked;
        });

        $fresh->artist?->user?->notify(new ArtworkReviewed($fresh, $event, $message));
        if ($event === self::APPROVED) {
            // A custom piece goes to its customer only (step 5.5); other new work to followers, once (step 5.3).
            $fresh->isReserved() ? CommissionDesk::approved($fresh) : Followers::announce($fresh);
        }

        return $fresh;
    }
}
