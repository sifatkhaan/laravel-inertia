<?php

namespace App\Services;

use App\Enums\OrderPaymentStatus;
use App\Enums\Permission;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkQuestion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Review;
use App\Models\Shipment;
use App\Models\User;
use App\Notifications\FeedbackUpdate;
use App\Support\ContactMask;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Reviews and questions (step 5.1).
 *
 * Reviews: only the buyer of a line whose parcel arrived and was paid for can review it, once, within
 * REVIEW_DAYS of delivery, and not after a return was accepted. The team approves a review before it shows; the
 * artist can then reply. Ratings on the artwork and the artist count approved reviews only.
 *
 * Questions: anyone logged in (not the artist) can ask about a published artwork; it shows on the page once
 * the artist answers. The artist can set aside a question that isn't about the work; the team can hide any.
 *
 * Phone numbers, links and the like are hidden in everything written here, as in messages. Review photos are
 * saved again from their pixels, so no location or phone details are kept.
 */
class FeedbackDesk
{
    public const REVIEW_DAYS = 180;

    public const MAX_PHOTOS = 3;

    /** Questions one person may have waiting on one artwork. */
    public const OPEN_QUESTIONS = 2;

    public function __construct(private ArtworkImages $images) {}

    // Reviews ------------------------------------------------------------------------------------------------

    public static function canReview(OrderItem $item, Order $order, ?Shipment $shipment): bool
    {
        if (!$shipment || !in_array($shipment->status, [ShipmentStatus::Delivered, ShipmentStatus::Completed], true)) {
            return false;
        }
        if (!in_array($order->payment_status, [OrderPaymentStatus::Paid, OrderPaymentStatus::PartiallyRefunded], true)) {
            return false;
        }
        $delivered = $shipment->delivered_at ?? $shipment->updated_at;
        if ($delivered && $delivered->lt(now()->subDays(self::REVIEW_DAYS))) {
            return false;
        }
        $returns = $item->relationLoaded('returns') ? $item->returns : $item->returns()->get();
        if ($returns->contains(fn ($r) => $r->status !== ReturnStatus::Rejected)) {
            return false; // given back (or being given back): nothing left to review
        }
        $reviewed = $item->relationLoaded('review') ? $item->review !== null : $item->review()->exists();

        return !$reviewed && $item->variant?->artwork_id !== null;
    }

    /** @param  UploadedFile[]  $photos */
    public function write(OrderItem $item, User $customer, int $rating, ?string $title, ?string $body, array $photos): Review
    {
        if (count($photos) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages(['photos' => __('Add up to :max photos.', ['max' => self::MAX_PHOTOS])]);
        }
        // Photos are cleaned before anything is saved, so a bad file changes nothing.
        $clean = [];
        try {
            foreach ($photos as $photo) {
                $clean[] = $this->images->prepare($photo);
            }
        } catch (RuntimeException) {
            throw ValidationException::withMessages(['photos' => __('One of the photos could not be read. Use a JPG, PNG or WebP photo.')]);
        }

        $review = DB::transaction(function () use ($item, $customer, $rating, $title, $body, $clean) {
            $order = Order::whereKey($item->order_id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $order->user_id === (int) $customer->id, 404);
            $item = OrderItem::whereKey($item->id)->with(['shipment', 'returns', 'review', 'variant'])->firstOrFail();
            if (!self::canReview($item, $order, $item->shipment)) {
                throw ValidationException::withMessages(['review' => __('This artwork can\'t be reviewed here.')]);
            }
            $review = new Review([
                'artwork_id' => $item->variant->artwork_id,
                'user_id' => $customer->id,
                'order_item_id' => $item->id,
                'rating' => $rating,
                'title' => $this->mask($title, $customer),
                'body' => $this->mask($body, $customer),
            ]);
            $review->status = Review::PENDING;
            $review->save();
            foreach ($clean as $photo) {
                $review->addMedia($photo['path'])->usingFileName(ArtworkImages::randomName($photo['extension']))->toMediaCollection('photos');
            }

            return $review;
        });

        $staff = User::permission(Permission::ModerateReviews->value)->where('status', 'active')->whereKeyNot($customer->id)->get();
        Notification::send($staff, new FeedbackUpdate(FeedbackUpdate::REVIEW_NEW, $review));

        return $review;
    }

    public function approve(Review $review, User $by): void
    {
        $this->moderate($review, $by, [Review::PENDING, Review::HIDDEN], fn (Review $r) => $r->forceFill([
            'status' => Review::APPROVED, 'hidden_reason' => null, 'moderated_by' => $by->id, 'moderated_at' => now(),
        ])->save());
        $review->refresh();
        $review->user?->notify(new FeedbackUpdate(FeedbackUpdate::REVIEW_PUBLISHED, $review));
        $review->artwork?->artist?->user?->notify(new FeedbackUpdate(FeedbackUpdate::REVIEW_FOR_ARTIST, $review));
    }

    public function hide(Review $review, User $by, string $reason): void
    {
        $this->moderate($review, $by, [Review::PENDING, Review::APPROVED], fn (Review $r) => $r->forceFill([
            'status' => Review::HIDDEN, 'hidden_reason' => $reason, 'moderated_by' => $by->id, 'moderated_at' => now(),
        ])->save());
        $review->refresh();
        $review->user?->notify(new FeedbackUpdate(FeedbackUpdate::REVIEW_HIDDEN, $review));
    }

    /** The artist answers a review that is shown. They can change the reply later; the buyer hears the first time. */
    public function reply(Review $review, User $artistUser, string $text): void
    {
        $first = false;
        DB::transaction(function () use ($review, $artistUser, $text, &$first) {
            $r = Review::whereKey($review->id)->with('artwork.artist')->lockForUpdate()->firstOrFail();
            abort_unless((int) $r->artwork?->artist?->user_id === (int) $artistUser->id, 404);
            if ($r->status !== Review::APPROVED) {
                throw ValidationException::withMessages(['reply' => __('You can reply once the review is shown.')]);
            }
            $first = $r->replied_at === null;
            $r->forceFill(['artist_reply' => $this->mask($text, $artistUser), 'replied_at' => now()])->save();
        });
        $review->refresh();
        if ($first) {
            $review->user?->notify(new FeedbackUpdate(FeedbackUpdate::REVIEW_REPLIED, $review));
        }
    }

    /** Rating on the artwork and on the artist, from approved reviews only. */
    public static function refreshRatings(Artwork $artwork): void
    {
        $stats = Review::where('artwork_id', $artwork->id)->where('status', Review::APPROVED)
            ->selectRaw('COUNT(*) as n, AVG(rating) as avg')->first();
        $artwork->forceFill(['rating_count' => (int) $stats->n, 'rating_avg' => round((float) $stats->avg, 2)])->saveQuietly();

        $artistStats = Review::where('status', Review::APPROVED)
            ->whereIn('artwork_id', Artwork::withTrashed()->where('artist_profile_id', $artwork->artist_profile_id)->select('id'))
            ->selectRaw('COUNT(*) as n, AVG(rating) as avg')->first();
        ArtistProfile::whereKey($artwork->artist_profile_id)->update(['rating_count' => (int) $artistStats->n, 'rating_avg' => round((float) $artistStats->avg, 2)]);
    }

    // Questions ----------------------------------------------------------------------------------------------

    public function ask(Artwork $artwork, User $asker, string $text): ArtworkQuestion
    {
        $artwork->loadMissing('artist');
        if (!$artwork->artist?->isApproved()) {
            throw ValidationException::withMessages(['question' => __('This artist is not taking questions now.')]);
        }
        if ((int) $artwork->artist->user_id === (int) $asker->id) {
            throw ValidationException::withMessages(['question' => __('You can\'t ask about your own artwork.')]);
        }
        $question = DB::transaction(function () use ($artwork, $asker, $text) {
            User::whereKey($asker->id)->lockForUpdate()->first(); // two at once can't both pass the limit
            $waiting = ArtworkQuestion::where('artwork_id', $artwork->id)->where('user_id', $asker->id)->where('status', ArtworkQuestion::PENDING)->count();
            if ($waiting >= self::OPEN_QUESTIONS) {
                throw ValidationException::withMessages(['question' => __('Please wait for the artist to answer your questions first.')]);
            }
            $q = new ArtworkQuestion(['artwork_id' => $artwork->id, 'user_id' => $asker->id, 'question' => $this->mask($text, $asker)]);
            $q->status = ArtworkQuestion::PENDING;
            $q->save();

            return $q;
        });
        $artwork->artist->user?->notify(new FeedbackUpdate(FeedbackUpdate::QUESTION_NEW, $question));

        return $question;
    }

    /** The artist answers: the question and answer show on the artwork page. They can change the answer. */
    public function answer(ArtworkQuestion $question, User $artistUser, string $text): void
    {
        $first = false;
        DB::transaction(function () use ($question, $artistUser, $text, &$first) {
            $q = $this->ownQuestion($question, $artistUser);
            if ($q->status === ArtworkQuestion::HIDDEN) {
                throw ValidationException::withMessages(['answer' => __('This question is hidden.')]);
            }
            $first = $q->answered_at === null;
            $q->forceFill(['answer' => $this->mask($text, $artistUser), 'answered_at' => now(), 'answered_by' => $artistUser->id,
                'status' => ArtworkQuestion::PUBLISHED])->save();
        });
        $question->refresh();
        if ($first) {
            $question->user?->notify(new FeedbackUpdate(FeedbackUpdate::QUESTION_ANSWERED, $question));
        }
    }

    /** Set aside by the artist (not about the work) or hidden by the team. */
    public function hideQuestion(ArtworkQuestion $question, User $by, string $reason, bool $asArtist): void
    {
        DB::transaction(function () use ($question, $by, $reason, $asArtist) {
            $q = $asArtist ? $this->ownQuestion($question, $by) : ArtworkQuestion::whereKey($question->id)->lockForUpdate()->firstOrFail();
            if ($q->status === ArtworkQuestion::HIDDEN) {
                throw ValidationException::withMessages(['question' => __('This question is already hidden.')]);
            }
            $q->forceFill(['status' => ArtworkQuestion::HIDDEN, 'hidden_reason' => $reason, 'hidden_by' => $by->id])->save();
        });
        $question->refresh();
    }

    // ---------------------------------------------------------------------------------------------------------

    private function ownQuestion(ArtworkQuestion $question, User $artistUser): ArtworkQuestion
    {
        $q = ArtworkQuestion::whereKey($question->id)->with('artwork.artist')->lockForUpdate()->firstOrFail();
        abort_unless((int) $q->artwork?->artist?->user_id === (int) $artistUser->id, 404);

        return $q;
    }

    private function moderate(Review $review, User $by, array $from, callable $change): void
    {
        DB::transaction(function () use ($review, $by, $from, $change) {
            $r = Review::whereKey($review->id)->with('artwork')->lockForUpdate()->firstOrFail();
            if ((int) $r->user_id === (int) $by->id || (int) $r->artwork?->artist?->user_id === (int) $by->id) {
                throw ValidationException::withMessages(['review' => __('Someone else on the team has to check this one.')]);
            }
            if (!in_array($r->status, $from, true)) {
                throw ValidationException::withMessages(['review' => __('This review has already moved on. Reload the page.')]);
            }
            $change($r);
            if ($r->artwork) {
                self::refreshRatings($r->artwork);
            }
        });
    }

    private function mask(?string $text, User $writer): ?string
    {
        $text = trim(strip_tags((string) $text));
        if ($text === '') {
            return null;
        }
        $clean = ContactMask::apply($text);
        if ($clean['flagged']) {
            User::whereKey($writer->id)->increment('contact_flags');
        }

        return $clean['text'];
    }
}
