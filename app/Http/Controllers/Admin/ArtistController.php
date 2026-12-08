<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ArtistStatus;
use App\Http\Controllers\Controller;
use App\Models\AgreementAcceptance;
use App\Models\ArtistProfile;
use App\Models\ArtistVerification;
use App\Models\Setting;
use App\Services\ArtistAgreement;
use App\Services\ArtistReview;
use App\Services\IdentityDocuments;
use App\Support\Bangladesh;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Artist applications and accounts in the admin panel (step 1.5).
 * The review page shows payout and NID details, so it sits behind a fresh password check,
 * and every opening of an NID photo is written to the security log.
 */
class ArtistController extends Controller
{
    private const FILTERS = ['pending_review', 'approved', 'rejected', 'suspended', 'draft', 'all'];

    public function index(Request $request)
    {
        $status = in_array($request->input('status'), self::FILTERS, true) ? $request->input('status') : 'pending_review';
        $search = trim((string) $request->input('q'));

        $artists = ArtistProfile::query()
            ->with(['user:id,name,email', 'registration'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $q->where(fn ($q) => $q->where('display_name', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', $like)->orWhere('name', 'like', $like)));
            })
            // Oldest waiting first, so nobody is forgotten.
            ->when($status === 'pending_review', fn ($q) => $q->orderBy('submitted_at'), fn ($q) => $q->latest('id'))
            ->paginate(20)
            ->withQueryString()
            ->through(fn (ArtistProfile $profile) => [
                'id' => $profile->id,
                'name' => $profile->display_name,
                'email' => $profile->user?->email,
                'photo' => $profile->photoUrl(),
                'place' => Bangladesh::districtName($profile->district),
                'status' => $profile->status->value,
                'submitted_at' => $profile->submitted_at?->toIso8601String(),
                'commission' => $profile->effectiveCommissionRate(),
                'fee' => $profile->registration ? [
                    'status' => $profile->registration->status->value,
                    'amount_due' => (float) $profile->registration->amount_due,
                ] : null,
            ]);

        $counts = ArtistProfile::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return inertia('Admin/Artists/Index', [
            'artists' => $artists,
            'filters' => ['status' => $status, 'q' => $search],
            'counts' => $counts,
        ]);
    }

    public function show(ArtistProfile $artist, ArtistAgreement $agreement)
    {
        $artist->load(['user', 'registration.coupon', 'reviewer:id,name']);
        $payout = $artist->payoutMethods()->where('is_default', true)->first();
        $check = $artist->verification()->first();
        $accepted = AgreementAcceptance::where('artist_profile_id', $artist->id)->where('document', ArtistAgreement::DOCUMENT)->latest('id')->first();
        $registration = $artist->registration;

        $otherArtists = fn ($query) => $query->with('artist:id,display_name')->get()
            ->map(fn ($row) => ['id' => $row->artist_profile_id, 'name' => $row->artist?->display_name])->values();

        return inertia('Admin/Artists/Show', [
            'artist' => [
                'id' => $artist->id,
                'name' => $artist->display_name,
                'slug' => $artist->slug,
                'bio' => $artist->bio,
                'story' => $artist->story,
                'place' => collect([Bangladesh::districtName($artist->district), Bangladesh::divisionName($artist->division)])->filter()->join(', '),
                'website' => $artist->website,
                'social_links' => (object) ($artist->social_links ?? []),
                'status' => $artist->status->value,
                'rejection_reason' => $artist->rejection_reason,
                'suspension_reason' => $artist->suspension_reason,
                'submitted_at' => $artist->submitted_at?->toIso8601String(),
                'reviewed_at' => $artist->reviewed_at?->toIso8601String(),
                'reviewer' => $artist->reviewer?->name,
                'commission_rate' => $artist->commission_rate !== null ? (float) $artist->commission_rate : null,
                'photo' => $artist->photoUrl() ?? $artist->getFirstMedia('photo')?->getUrl(),
                'cover' => $artist->coverUrl() ?? $artist->getFirstMedia('cover')?->getUrl(),
                'portfolio' => $artist->getMedia('portfolio')->map(fn (Media $media) => [
                    'id' => $media->id,
                    'thumb' => ArtistProfile::convertedUrl($media, 'thumb'),
                    'medium' => ArtistProfile::convertedUrl($media, 'medium'),
                ])->values(),
            ],
            'user' => [
                'name' => $artist->user->name,
                'email' => $artist->user->email,
                'phone' => $artist->user->phone,
                'email_verified' => $artist->user->email_verified_at !== null,
                'joined_at' => $artist->user->created_at?->toIso8601String(),
            ],
            'payout' => $payout ? [
                'type' => $payout->type,
                'account_name' => $payout->account_name,
                'masked_number' => $payout->maskedNumber(), // the full number is never sent to a browser
                'bank_name' => $payout->bank_name,
                'branch_name' => $payout->branch_name,
                'routing_number' => $payout->routing_number,
                'verified_at' => $payout->verified_at?->toIso8601String(),
                'also_used_by' => $otherArtists($payout->duplicates()),
            ] : null,
            'identity' => $check ? [
                'name_on_nid' => $check->name_on_nid,
                'masked_number' => $check->maskedNumber(),
                'date_of_birth' => $check->date_of_birth, // needed to compare with the card
                'status' => $check->status,
                'front' => $check->document('front') !== null,
                'back' => $check->document('back') !== null,
                'also_used_by' => $otherArtists($check->duplicates()),
            ] : null,
            'agreement' => $accepted ? [
                'signed_name' => $accepted->signed_name,
                'accepted_at' => $accepted->accepted_at->toIso8601String(),
                'ip' => $accepted->ip,
                'locale' => $accepted->locale,
                'is_current' => $accepted->version === $agreement->version(),
            ] : null,
            'fee' => $registration ? [
                'fee' => (float) $registration->fee,
                'discount' => (float) $registration->discount,
                'amount_due' => (float) $registration->amount_due,
                'max_due' => (float) ArtistReview::maxDue($registration),
                'status' => $registration->status->value,
                'coupon' => $registration->coupon?->code,
                'note' => $registration->waiver_note,
                'locked' => $registration->isLocked(),
            ] : null,
            'commission' => [
                'minimum' => ArtistReview::minimumCommission(),
                'default' => (float) Setting::get('commission.default_rate', ArtistReview::minimumCommission()),
            ],
            'history' => Activity::query()
                ->where('subject_type', $artist->getMorphClass())->where('subject_id', $artist->id)
                ->with('causer:id,name')->latest('id')->limit(10)->get()
                ->map(fn (Activity $a) => [
                    'id' => $a->id,
                    'event' => $a->event,
                    'at' => $a->created_at->toIso8601String(),
                    'by' => $a->causer?->name,
                    'status' => $a->properties['attributes']['status'] ?? null,
                ]),
        ]);
    }

    public function approve(Request $request, ArtistProfile $artist, ArtistReview $review)
    {
        $max = $artist->registration?->isLocked() ? (float) ArtistReview::maxDue($artist->registration) : 0;
        $validated = $request->validate([
            'commission_rate' => ['nullable', 'numeric', 'min:' . ArtistReview::minimumCommission(), 'max:50'],
            'fee' => ['required', Rule::in(ArtistReview::FEE_DECISIONS)],
            'amount_due' => ['exclude_unless:fee,discount', 'required', 'numeric', 'min:1', 'max:' . max($max - 1, 1)],
            'fee_note' => ['nullable', 'string', 'max:500'],
        ], [
            'commission_rate.min' => __('The commission cannot be below the minimum of :min%.', ['min' => ArtistReview::minimumCommission()]),
        ]);

        $review->approve($artist, $request->user(), [
            'commission_rate' => isset($validated['commission_rate']) ? (float) $validated['commission_rate'] : null,
            'fee' => $validated['fee'],
            'amount_due' => isset($validated['amount_due']) ? (string) $validated['amount_due'] : null,
            'fee_note' => $validated['fee_note'] ?? null,
        ]);

        return back()->with('success', __(':name is now an approved artist. We emailed them.', ['name' => $artist->display_name]));
    }

    public function reject(Request $request, ArtistProfile $artist, ArtistReview $review)
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:2000']]);
        $review->reject($artist, $request->user(), trim($validated['reason']));

        return back()->with('success', __('The application was sent back with your reason. We emailed the artist.'));
    }

    public function suspend(Request $request, ArtistProfile $artist, ArtistReview $review)
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:2000']]);
        $review->suspend($artist, $request->user(), trim($validated['reason']));

        return back()->with('success', __('The artist is suspended. We emailed them.'));
    }

    public function reinstate(Request $request, ArtistProfile $artist, ArtistReview $review)
    {
        $review->reinstate($artist, $request->user());

        return back()->with('success', __('The artist is active again. We emailed them.'));
    }

    public function commission(Request $request, ArtistProfile $artist, ArtistReview $review)
    {
        $validated = $request->validate([
            'commission_rate' => ['nullable', 'numeric', 'min:' . ArtistReview::minimumCommission(), 'max:50'],
        ], [
            'commission_rate.min' => __('The commission cannot be below the minimum of :min%.', ['min' => ArtistReview::minimumCommission()]),
        ]);
        $review->setCommission($artist, isset($validated['commission_rate']) ? (float) $validated['commission_rate'] : null);

        return back()->with('success', __('Commission saved.'));
    }

    public function fee(Request $request, ArtistProfile $artist, ArtistReview $review)
    {
        $registration = $artist->registration;
        abort_unless($registration?->isLocked(), 409);
        $max = (float) ArtistReview::maxDue($registration);

        $validated = $request->validate([
            'fee' => ['required', Rule::in(ArtistReview::FEE_DECISIONS)],
            'amount_due' => ['exclude_unless:fee,discount', 'required', 'numeric', 'min:1', 'max:' . max($max - 1, 1)],
            'fee_note' => ['nullable', 'string', 'max:500'],
        ]);
        $review->setFee($artist, $request->user(), $validated['fee'],
            isset($validated['amount_due']) ? (string) $validated['amount_due'] : null, $validated['fee_note'] ?? null);

        return back()->with('success', __('Registration fee saved.'));
    }

    /** An NID photo for the reviewer, decrypted on the fly, never cached; each opening is logged. */
    public function document(Request $request, ArtistProfile $artist, string $side, IdentityDocuments $documents)
    {
        abort_unless(in_array($side, ArtistVerification::SIDES, true), 404);
        $check = $artist->verification()->first();
        $document = $check?->document($side);
        abort_unless($document, 404);

        activity('security')
            ->causedBy($request->user())
            ->performedOn($check)
            ->event('nid viewed')
            ->withProperties(['side' => $side, 'artist' => $artist->display_name, 'ip' => $request->ip()])
            ->log('nid viewed');

        return response($documents->read($document['path']), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="nid-' . $artist->id . '-' . $side . '.jpg"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
