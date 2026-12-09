<?php

namespace App\Services;

use App\Models\Artwork;
use App\Models\User;
use App\Models\ViewingAppointment;
use App\Notifications\DealUpdate;
use App\Support\ContactMask;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Seeing an artwork in person (step 3.9, plan 14.1 "দেখে কেনা"): the customer asks for a time; the artist
 * confirms a time and a place (their studio or a gallery), or declines. The place is only shown to that
 * customer once confirmed. Buying still happens on the platform.
 */
class Viewings
{
    /** Open requests one customer may have at once, across all artworks. */
    public const OPEN_LIMIT = 3;

    public function request(User $customer, Artwork $artwork, CarbonInterface $when, ?string $note): ViewingAppointment
    {
        $artwork->loadMissing('artist');
        if (!Artwork::published()->whereKey($artwork->id)->exists() || !$artwork->artist?->isApproved()) {
            throw ValidationException::withMessages(['preferred_at' => __('This artwork is not available any more.')]);
        }
        if ((int) $artwork->artist->user_id === (int) $customer->id) {
            throw ValidationException::withMessages(['preferred_at' => __('This is your own artwork.')]);
        }
        if ($when->lt(now()->addHours(12)) || $when->gt(now()->addDays(60))) {
            throw ValidationException::withMessages(['preferred_at' => __('Choose a time from tomorrow up to two months ahead.')]);
        }

        $viewing = DB::transaction(function () use ($customer, $artwork, $when, $note) {
            User::whereKey($customer->id)->lockForUpdate()->first();
            $open = ViewingAppointment::where('user_id', $customer->id)->where(fn ($q) => $q->where('status', ViewingAppointment::REQUESTED)
                ->orWhere(fn ($q) => $q->where('status', ViewingAppointment::CONFIRMED)->where('scheduled_at', '>', now())));
            if ((clone $open)->where('artwork_id', $artwork->id)->exists()) {
                throw ValidationException::withMessages(['preferred_at' => __('You already asked to see this artwork.')]);
            }
            if ($open->count() >= self::OPEN_LIMIT) {
                throw ValidationException::withMessages(['preferred_at' => __('You have :count open viewing requests. Wait for an answer first.', ['count' => self::OPEN_LIMIT])]);
            }

            return ViewingAppointment::create([
                'artwork_id' => $artwork->id,
                'artist_profile_id' => $artwork->artist_profile_id,
                'user_id' => $customer->id,
                'preferred_at' => $when,
                'note' => $this->clean($note, $customer),
                'status' => ViewingAppointment::REQUESTED,
            ]);
        });
        $artwork->artist->user?->notify(new DealUpdate(DealUpdate::VIEWING_NEW, $viewing));

        return $viewing;
    }

    public function confirm(ViewingAppointment $viewing, User $artistUser, CarbonInterface $when, string $place): void
    {
        if ($when->lt(now()->addHours(2)) || $when->gt(now()->addDays(60))) {
            throw ValidationException::withMessages(['scheduled_at' => __('Choose a time from today up to two months ahead.')]);
        }
        $this->answer($viewing, $artistUser, fn (ViewingAppointment $v) => $v->update([
            'status' => ViewingAppointment::CONFIRMED, 'scheduled_at' => $when, 'place' => $this->clean($place, $artistUser),
        ]));
        $viewing->user->notify(new DealUpdate(DealUpdate::VIEWING_CONFIRMED, $viewing));
    }

    public function decline(ViewingAppointment $viewing, User $artistUser, ?string $reply): void
    {
        $this->answer($viewing, $artistUser, fn (ViewingAppointment $v) => $v->update([
            'status' => ViewingAppointment::DECLINED, 'reply' => $this->clean($reply, $artistUser),
        ]));
        $viewing->user->notify(new DealUpdate(DealUpdate::VIEWING_DECLINED, $viewing));
    }

    public function cancel(ViewingAppointment $viewing, User $customer): void
    {
        abort_unless((int) $viewing->user_id === (int) $customer->id, 404);
        $wasConfirmed = $viewing->status === ViewingAppointment::CONFIRMED;
        $updated = ViewingAppointment::whereKey($viewing->id)
            ->whereIn('status', [ViewingAppointment::REQUESTED, ViewingAppointment::CONFIRMED])
            ->update(['status' => ViewingAppointment::CANCELLED]);
        if ($updated !== 1) {
            throw ValidationException::withMessages(['viewing' => __('This has already moved on. Reload the page.')]);
        }
        if ($wasConfirmed) {
            $viewing->artist->user?->notify(new DealUpdate(DealUpdate::VIEWING_CANCELLED, $viewing));
        }
        $viewing->refresh();
    }

    private function answer(ViewingAppointment $viewing, User $artistUser, callable $change): void
    {
        DB::transaction(function () use ($viewing, $artistUser, $change) {
            $v = ViewingAppointment::with('artist')->whereKey($viewing->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $v->artist?->user_id === (int) $artistUser->id, 404);
            if ($v->status !== ViewingAppointment::REQUESTED) {
                throw ValidationException::withMessages(['viewing' => __('This has already moved on. Reload the page.')]);
            }
            $change($v);
        });
        $viewing->refresh();
    }

    /** Free text is masked like messages: no phone numbers, emails or links. */
    private function clean(?string $text, User $by): ?string
    {
        if (blank($text)) {
            return null;
        }
        $masked = ContactMask::apply(trim($text));
        if ($masked['flagged']) {
            User::whereKey($by->id)->increment('contact_flags');
        }

        return $masked['text'];
    }
}
