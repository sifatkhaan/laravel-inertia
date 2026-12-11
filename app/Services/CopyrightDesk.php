<?php

namespace App\Services;

use App\Enums\ArtistStatus;
use App\Enums\ArtworkStatus;
use App\Enums\Permission;
use App\Models\Artwork;
use App\Models\CopyrightReport;
use App\Models\User;
use App\Notifications\CopyrightUpdate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Copyright reports (step 5.2). Anyone can report an artwork; only the team reads reports, and the artist is
 * never told who reported. Nothing is emailed when a report arrives except to the team, so the form can't be
 * used to send mail to strangers. The team looks into it and either upholds it (the artwork leaves the shop
 * for good, and the artist may be suspended) or dismisses it. Nobody handles a report about their own work.
 */
class CopyrightDesk
{
    /** One person can't flood the team: open reports per email address. */
    public const OPEN_PER_EMAIL = 5;

    public function report(Artwork $artwork, ?User $user, string $name, string $email, string $claim, ?string $evidenceUrl): CopyrightReport
    {
        $email = mb_strtolower(trim($email));
        if ($user && $artwork->artist?->user_id === $user->id) {
            throw ValidationException::withMessages(['claim' => __('You can’t report your own artwork.')]);
        }

        $report = DB::transaction(function () use ($artwork, $user, $name, $email, $claim, $evidenceUrl) {
            $artwork = Artwork::whereKey($artwork->id)->lockForUpdate()->firstOrFail();
            $open = CopyrightReport::where('reporter_email', $email)->whereIn('status', [CopyrightReport::OPEN, CopyrightReport::INVESTIGATING]);
            if ((clone $open)->where('artwork_id', $artwork->id)->exists()) {
                throw ValidationException::withMessages(['claim' => __('You already reported this artwork. Our team is looking into it.')]);
            }
            if ($open->count() >= self::OPEN_PER_EMAIL) {
                throw ValidationException::withMessages(['claim' => __('Please wait until we finish your earlier reports.')]);
            }

            return CopyrightReport::create([
                'artwork_id' => $artwork->id,
                'reporter_user_id' => $user?->id,
                'reporter_name' => strip_tags(trim($name)),
                'reporter_email' => $email,
                'claim' => strip_tags(trim($claim)),
                'evidence_url' => $evidenceUrl ?: null,
            ]);
        });

        $staff = User::permission(Permission::HandleCopyrightReports->value)->where('status', 'active')
            ->when($user, fn ($q) => $q->whereKeyNot($user->id))->get();
        Notification::send($staff, new CopyrightUpdate(CopyrightUpdate::NEW, $report));

        return $report;
    }

    public function investigate(CopyrightReport $report, User $admin): void
    {
        $this->handle($report, $admin, [CopyrightReport::OPEN], fn (CopyrightReport $r) => $r->forceFill([
            'status' => CopyrightReport::INVESTIGATING, 'handled_by' => $admin->id, 'handled_at' => now(),
        ])->save());
    }

    /**
     * The report is right: the artwork leaves the shop and can't come back (rejected, so the artist can't put
     * it on sale again). Suspending the artist also needs the right to manage artists.
     */
    public function uphold(CopyrightReport $report, User $admin, string $note, bool $suspend): void
    {
        if ($suspend && !$admin->can(Permission::ManageArtists->value)) {
            throw ValidationException::withMessages(['report' => __('Only someone who manages artists can suspend one.')]);
        }
        $report = $this->handle($report, $admin, [CopyrightReport::OPEN, CopyrightReport::INVESTIGATING], function (CopyrightReport $r) use ($admin, $note, $suspend) {
            $artwork = Artwork::withTrashed()->whereKey($r->artwork_id)->lockForUpdate()->firstOrFail();
            if ($artwork->status !== ArtworkStatus::Rejected) {
                $artwork->forceFill([
                    'status' => ArtworkStatus::Rejected,
                    'rejection_reason' => __('Removed after a copyright report: :note', ['note' => $note]),
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                ])->save();
            }
            activity('copyright')->performedOn($artwork)->causedBy($admin)
                ->withProperties(['report' => $r->id, 'suspend' => $suspend])->log('artwork taken down');
            $r->forceFill([
                'status' => CopyrightReport::UPHELD,
                'action' => $suspend ? CopyrightReport::ACTION_SUSPENDED : CopyrightReport::ACTION_TAKEN_DOWN,
                'resolution_note' => $note,
                'resolved_by' => $admin->id,
                'resolved_at' => now(),
                'handled_by' => $r->handled_by ?? $admin->id,
                'handled_at' => $r->handled_at ?? now(),
            ])->save();
        });

        $artist = $report->artwork?->artist;
        if ($suspend && $artist && $artist->status === ArtistStatus::Approved) {
            app(ArtistReview::class)->suspend($artist, $admin, __('Copyright: :note', ['note' => $note]));
        }
        if ($artist?->user) {
            $artist->user->notify(new CopyrightUpdate(CopyrightUpdate::TAKEN_DOWN, $report));
        }
        $this->tellReporter($report, CopyrightUpdate::UPHELD);
    }

    public function dismiss(CopyrightReport $report, User $admin, string $note): void
    {
        $report = $this->handle($report, $admin, [CopyrightReport::OPEN, CopyrightReport::INVESTIGATING], fn (CopyrightReport $r) => $r->forceFill([
            'status' => CopyrightReport::DISMISSED,
            'action' => CopyrightReport::ACTION_NONE,
            'resolution_note' => $note,
            'resolved_by' => $admin->id,
            'resolved_at' => now(),
            'handled_by' => $r->handled_by ?? $admin->id,
            'handled_at' => $r->handled_at ?? now(),
        ])->save());
        $this->tellReporter($report, CopyrightUpdate::DISMISSED);
    }

    /** Runs a change with the report locked, only from the given statuses, and never on one's own artwork. */
    private function handle(CopyrightReport $report, User $admin, array $from, callable $change): CopyrightReport
    {
        return DB::transaction(function () use ($report, $admin, $from, $change) {
            $locked = CopyrightReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            if (!in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['report' => __('This report has already moved on. Reload the page.')]);
            }
            if ($locked->artwork?->artist?->user_id === $admin->id || $locked->reporter_user_id === $admin->id) {
                throw ValidationException::withMessages(['report' => __('Someone else on the team has to handle this one.')]);
            }
            $change($locked);

            return $locked->fresh();
        });
    }

    /** The reporter hears the outcome (they gave this address for it). */
    private function tellReporter(CopyrightReport $report, string $event): void
    {
        $to = $report->reporter ?? Notification::route('mail', $report->reporter_email);
        $to->notify(new CopyrightUpdate($event, $report));
    }
}
