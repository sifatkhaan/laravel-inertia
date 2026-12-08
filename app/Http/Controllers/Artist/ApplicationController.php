<?php

namespace App\Http\Controllers\Artist;

use App\Enums\ArtistStatus;
use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\ArtistVerification;
use App\Models\PayoutMethod;
use App\Models\Setting;
use App\Notifications\PayoutDetailsChanged;
use App\Services\ArtistAgreement;
use App\Services\IdentityDocuments;
use App\Services\RegistrationFee;
use App\Support\Bangladesh;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Becoming an artist: profile (1.1) → work samples (1.1) → payout details (1.2) → NID (1.3)
 * → registration fee and coupon (1.4) → agreement (1.1) → sent for review.
 */
class ApplicationController extends Controller
{
    public const STEPS = ['profile', 'samples', 'payout', 'identity', 'fee', 'agreement'];

    public const SOCIAL_NETWORKS = ['facebook', 'instagram', 'youtube', 'behance'];

    /** Public page that explains selling here. */
    public function join(Request $request, RegistrationFee $fees)
    {
        return inertia('Artist/Join', [
            'commission' => (float) Setting::get('commission.minimum_rate', 15),
            'tiers' => \App\Services\Commission::tiers(),
            'maxPerItem' => \App\Services\Commission::maxPerItem(),
            'fee' => (float) $fees->amount(),
            'application' => $this->profileOf($request)?->status?->value,
        ]);
    }

    /** Goes to the first step that still needs doing. */
    public function resume(Request $request)
    {
        $profile = $this->profileOf($request);
        if ($profile?->isApproved()) {
            return redirect()->route('artist.dashboard');
        }

        return redirect()->route('artist.apply.' . match (true) {
            !$profile || !$profile->hasCompletedProfile() => 'profile',
            !$profile->isEditable() => 'status',
            default => $profile->firstIncompleteStep() ?? 'agreement',
        });
    }

    public function profile(Request $request)
    {
        $profile = $this->profileOf($request);
        if ($profile && !$profile->isEditable()) {
            return redirect()->route('artist.apply.status');
        }

        return inertia('Artist/Apply/Profile', $this->shared($profile) + [
            'divisions' => Bangladesh::options(),
            'networks' => self::SOCIAL_NETWORKS,
        ]);
    }

    public function saveProfile(Request $request)
    {
        $user = $request->user();
        $profile = $this->profileOf($request);
        abort_if($profile && !$profile->isEditable(), 403);

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'min:2', 'max:60'],
            'bio' => ['required', 'string', 'min:50', 'max:1500'],
            'story' => ['nullable', 'string', 'max:5000'],
            'division' => ['required', Rule::in(Bangladesh::divisions())],
            'district' => ['required', Rule::in(Bangladesh::districtsOf($request->input('division')))],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'social_links' => ['nullable', 'array:' . implode(',', self::SOCIAL_NETWORKS)],
            'social_links.*' => ['nullable', 'url:http,https', 'max:255'],
        ], [
            'bio.min' => __('Write at least :min characters about yourself and your work.'),
        ]);
        $validated['social_links'] = array_filter($validated['social_links'] ?? []) ?: null;

        if ($profile) {
            $profile->update($validated + ['slug' => ArtistProfile::uniqueSlug($validated['display_name'], $profile->id)]);
        } else {
            $user->artistProfile()->create($validated + ['slug' => ArtistProfile::uniqueSlug($validated['display_name'])]);
        }

        return redirect()->route('artist.apply.samples');
    }

    public function samples(Request $request)
    {
        $profile = $this->editableProfile($request, 'samples');
        if (!$profile instanceof ArtistProfile) {
            return $profile;
        }

        return inertia('Artist/Apply/Samples', $this->shared($profile) + [
            'limits' => ['min' => ArtistProfile::PORTFOLIO_MIN, 'max' => ArtistProfile::PORTFOLIO_MAX, 'mb' => 10],
        ]);
    }

    /** One file at a time, so phone photos never hit the upload size limit together. */
    public function upload(Request $request)
    {
        $profile = $this->profileOf($request);
        abort_unless($profile?->isEditable(), 403);

        $request->validate([
            'collection' => ['required', Rule::in(['photo', 'cover', 'portfolio'])],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=400,min_height=400'],
        ], [
            'file.dimensions' => __('The picture is too small. Use one at least 400 pixels wide and high.'),
        ]);

        if ($request->input('collection') === 'portfolio' && $profile->getMedia('portfolio')->count() >= ArtistProfile::PORTFOLIO_MAX) {
            return back()->withErrors(['file' => __('You can add up to :max work samples.', ['max' => ArtistProfile::PORTFOLIO_MAX])]);
        }

        $profile->addMediaFromRequest('file')->toMediaCollection($request->input('collection'));

        return back();
    }

    public function removeUpload(Request $request, Media $media)
    {
        $profile = $this->profileOf($request);
        abort_unless($profile?->isEditable() && $media->model_type === $profile->getMorphClass() && $media->model_id === $profile->id, 404);

        $media->delete();

        return back();
    }

    public function saveSamples(Request $request)
    {
        $profile = $this->profileOf($request);
        abort_unless($profile?->isEditable(), 403);

        $errors = [];
        if ($profile->getMedia('photo')->isEmpty()) {
            $errors['photo'] = __('Add a photo of yourself.');
        }
        if ($profile->getMedia('portfolio')->count() < ArtistProfile::PORTFOLIO_MIN) {
            $errors['portfolio'] = __('Add at least :min work samples.', ['min' => ArtistProfile::PORTFOLIO_MIN]);
        }
        if ($errors) {
            return back()->withErrors($errors);
        }

        return redirect()->route('artist.apply.payout');
    }

    public function payout(Request $request)
    {
        $profile = $this->editableProfile($request, 'payout');
        if (!$profile instanceof ArtistProfile) {
            return $profile;
        }

        return inertia('Artist/Apply/Payout', $this->shared($profile) + ['types' => PayoutMethod::TYPES]);
    }

    /**
     * One payout account for now (more, and changes after approval, come with the dashboard).
     * The number is never sent back to the browser; leave it empty to keep the saved one.
     */
    public function savePayout(Request $request)
    {
        $profile = $this->profileOf($request);
        abort_unless($profile?->isEditable() && $profile->hasCompletedProfile(), 403);
        $current = $profile->payoutMethods()->where('is_default', true)->first();

        $type = $request->input('type');
        $isWallet = in_array($type, PayoutMethod::WALLETS, true);
        if ($isWallet) {
            $request->merge(['account_number' => Phone::normalize($request->input('account_number')) ?? $request->input('account_number')]);
        } else {
            $request->merge(['account_number' => preg_replace('/[\s-]/', '', (string) $request->input('account_number')) ?: null]);
        }
        $keepNumber = $current && $current->type === $type && blank($request->input('account_number'));

        $validated = $request->validate([
            'type' => ['required', Rule::in(PayoutMethod::TYPES)],
            'account_name' => ['required', 'string', 'min:3', 'max:100'],
            'account_number' => [
                Rule::requiredIf(!$keepNumber), 'nullable', 'string',
                $isWallet ? 'regex:' . Phone::PATTERN : 'regex:/^\d{8,20}$/',
            ],
            'bank_name' => ['exclude_unless:type,bank', 'required', 'string', 'max:100'],
            'branch_name' => ['exclude_unless:type,bank', 'required', 'string', 'max:100'],
            'routing_number' => ['exclude_unless:type,bank', 'required', 'digits:9'],
        ], [
            'account_number.regex' => $isWallet
                ? __('Enter the 11-digit mobile number of the account, like 01712345678.')
                : __('Enter the account number in digits only (8 to 20 digits).'),
            'routing_number.digits' => __('The routing number has 9 digits. Your bank or cheque book shows it.'),
        ]);
        if ($keepNumber) {
            unset($validated['account_number']);
        }
        if ($isWallet) {
            $validated += ['bank_name' => null, 'branch_name' => null, 'routing_number' => null];
        }

        $method = DB::transaction(function () use ($profile, $current, $validated) {
            $method = $current ?? $profile->payoutMethods()->make(['is_default' => true]);
            $method->fill($validated + ['is_default' => true])->save();

            return $method;
        });

        if ($method->wasRecentlyCreated || $method->wasChanged(['type', 'account_last4', 'account_fingerprint', 'account_name'])) {
            $request->user()->notify(PayoutDetailsChanged::for($method, $request->ip()));
        }

        return redirect()->route('artist.apply.identity');
    }

    public function identity(Request $request)
    {
        $profile = $this->editableProfile($request, 'identity');
        if (!$profile instanceof ArtistProfile) {
            return $profile;
        }

        return inertia('Artist/Apply/Identity', $this->shared($profile));
    }

    /**
     * NID number, name and date of birth, and photos of both sides of the card.
     * Saved values are never sent back: leave a field empty to keep what is saved.
     */
    public function saveIdentity(Request $request, IdentityDocuments $documents)
    {
        $profile = $this->profileOf($request);
        abort_unless($profile?->isEditable() && $profile->hasCompletedProfile(), 403);
        $current = $profile->verification()->first();

        $request->merge(['nid_number' => preg_replace('/[\s-]/', '', (string) $request->input('nid_number')) ?: null]);
        $image = ['file', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=500,min_height=300'];

        $validated = $request->validate([
            'nid_number' => [Rule::requiredIf(!$current?->nid_number), 'nullable', 'regex:/^(\d{10}|\d{13}|\d{17})$/'],
            'name_on_nid' => ['required', 'string', 'min:3', 'max:100'],
            'date_of_birth' => [Rule::requiredIf(!$current?->date_of_birth), 'nullable', 'date_format:Y-m-d', 'after:1900-01-01',
                'before_or_equal:' . now()->subYears(18)->toDateString()],
            'front' => [Rule::requiredIf(!$current?->document('front')), 'nullable', ...$image],
            'back' => [Rule::requiredIf(!$current?->document('back')), 'nullable', ...$image],
        ], [
            'nid_number.regex' => __('An NID number has 10, 13 or 17 digits.'),
            'date_of_birth.before_or_equal' => __('You must be at least 18 years old to sell on Borno Bilash.'),
            'front.dimensions' => __('The photo is too small to read. Take it closer, in good light.'),
            'back.dimensions' => __('The photo is too small to read. Take it closer, in good light.'),
        ]);

        $verification = $current ?? $profile->verification()->make();
        $files = $verification->documents ?? [];
        $replaced = [];
        foreach (ArtistVerification::SIDES as $side) {
            if ($request->hasFile($side)) {
                $replaced[] = $files[$side]['path'] ?? null;
                $files[$side] = $documents->store($request->file($side), $profile->id);
            }
        }

        $verification->fill(array_filter([
            'nid_number' => $validated['nid_number'] ?? null,
            'name_on_nid' => trim($validated['name_on_nid']),
            'date_of_birth' => $validated['date_of_birth'] ?? null,
        ], fn ($value) => $value !== null));
        $verification->forceFill(['documents' => $files])->save();

        // Old photos are removed only after the new ones are safely saved.
        array_map(fn ($path) => $documents->delete($path), $replaced);

        return redirect()->route('artist.apply.fee');
    }

    /** The artist's own NID photo, decrypted on the fly; never cached and never a public file. */
    public function identityDocument(Request $request, string $side, IdentityDocuments $documents)
    {
        abort_unless(in_array($side, ArtistVerification::SIDES, true), 404);
        $document = $this->profileOf($request)?->verification()->first()?->document($side);
        abort_unless($document, 404);

        return response($documents->read($document['path']), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="nid-' . $side . '.jpg"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function fee(Request $request, RegistrationFee $fees)
    {
        $profile = $this->editableProfile($request, 'fee');
        if (!$profile instanceof ArtistProfile) {
            return $profile;
        }

        return inertia('Artist/Apply/Fee', $this->shared($profile) + [
            'fee' => (float) $fees->amount(),
        ]);
    }

    /** Checks a coupon code and, when it is good, prices the fee with it. Counted only when the application is sent. */
    public function applyCoupon(Request $request, RegistrationFee $fees)
    {
        $profile = $this->profileOf($request);
        abort_unless($profile?->isEditable() && $profile->hasCompletedProfile(), 403);
        abort_if($profile->registration()->first()?->isLocked(), 409);

        $request->merge(['coupon' => RegistrationFee::normalizeCode($request->input('coupon'))]);
        $request->validate(['coupon' => ['required', 'string', 'regex:/^[A-Z0-9-]{3,40}$/']], [
            'coupon.regex' => __('This coupon code is not valid.'),
        ]);

        $coupon = $fees->couponFor($request->input('coupon'), $request->user(), $fees->amount(), $profile->registration()->first());
        $fees->prepare($profile, $coupon);

        return back()->with('success', __('Coupon applied.'));
    }

    public function removeCoupon(Request $request, RegistrationFee $fees)
    {
        $profile = $this->profileOf($request);
        abort_unless($profile?->isEditable(), 403);
        abort_if($profile->registration()->first()?->isLocked(), 409);

        $fees->removeCoupon($profile);

        return back();
    }

    /** No payment now: the fee is written down as due (or waived by a coupon) and the artist moves on. */
    public function saveFee(Request $request, RegistrationFee $fees)
    {
        $profile = $this->profileOf($request);
        abort_unless($profile?->isEditable() && $profile->hasCompletedProfile(), 403);

        $registration = $profile->registration()->first();
        if (!$registration) {
            $fees->prepare($profile, null);
        }

        return redirect()->route('artist.apply.agreement');
    }
    public function agreement(Request $request, ArtistAgreement $agreement)
    {
        $profile = $this->editableProfile($request, 'agreement');
        if (!$profile instanceof ArtistProfile) {
            return $profile;
        }

        return inertia('Artist/Apply/Agreement', $this->shared($profile) + [
            'agreement' => ['title' => $agreement->title(), 'html' => $agreement->html()],
        ]);
    }

    public function submit(Request $request, ArtistAgreement $agreement, RegistrationFee $fees)
    {
        $user = $request->user();
        $profile = $this->profileOf($request);
        abort_unless($profile?->isEditable(), 403);
        if ($profile->firstIncompleteStep() !== null) {
            return redirect()->route('artist.apply.resume');
        }

        $validated = $request->validate([
            'accepted' => ['accepted'],
            'signed_name' => ['required', 'string', 'min:3', 'max:100'],
        ], [
            'accepted.accepted' => __('Please tick the box to accept the agreement.'),
        ]);

        try {
            DB::transaction(function () use ($agreement, $fees, $user, $profile, $validated, $request) {
                // The coupon is counted here, under a lock, so its limits hold.
                $fees->lock($profile, $user);
                $agreement->accept($user, $profile, trim($validated['signed_name']), $request);
                $profile->forceFill([
                    'status' => ArtistStatus::PendingReview,
                    'submitted_at' => now(),
                    'rejection_reason' => null,
                ])->save();
            });
        } catch (ValidationException $e) {
            // The coupon stopped being valid (expired, used up): back to the full fee, and tell the artist.
            $fees->removeCoupon($profile);

            return redirect()->route('artist.apply.fee')->withErrors([
                'coupon' => $e->getMessage() . ' ' . __('The full fee applies now. You can try another code.'),
            ]);
        }

        return redirect()->route('artist.apply.status')
            ->with('success', __('Your application has been sent. We will let you know after reviewing it.'));
    }

    public function status(Request $request)
    {
        $profile = $this->profileOf($request);
        if (!$profile) {
            return redirect()->route('artist.apply.profile');
        }

        return inertia('Artist/Apply/Status', $this->shared($profile));
    }

    /** Read fresh each time (the user's cached relation can be out of date after a save). */
    private function profileOf(Request $request): ?ArtistProfile
    {
        return $request->user() ? ArtistProfile::where('user_id', $request->user()->id)->first() : null;
    }

    /** The artist's profile if every step before $step is done; otherwise a redirect to the missing one. */
    private function editableProfile(Request $request, string $step): ArtistProfile|\Illuminate\Http\RedirectResponse
    {
        $profile = $this->profileOf($request);
        if ($profile && !$profile->isEditable()) {
            return redirect()->route('artist.apply.status');
        }
        if (!$profile?->hasCompletedProfile()) {
            return redirect()->route('artist.apply.profile');
        }
        $missing = $profile->firstIncompleteStep();
        if ($missing && array_search($missing, self::STEPS, true) < array_search($step, self::STEPS, true)) {
            return redirect()->route('artist.apply.' . $missing);
        }

        return $profile;
    }

    private function shared(?ArtistProfile $profile): array
    {
        $media = fn (string $collection, string $conversion) => $profile?->getMedia($collection)
            ->map(fn (Media $item) => [
                'id' => $item->id,
                'name' => $item->file_name,
                // Photo and cover originals are public, so they show at once; samples wait for their copy.
                'url' => ArtistProfile::convertedUrl($item, $conversion)
                    ?? ($item->disk === 'public' ? $item->getUrl() : null),
            ])->values()->all() ?? [];

        return [
            'steps' => collect(self::STEPS)->map(fn ($key) => [
                'key' => $key,
                'done' => match ($key) {
                    'profile' => (bool) $profile?->hasCompletedProfile(),
                    'samples' => (bool) $profile?->hasCompletedSamples(),
                    'payout' => (bool) $profile?->hasCompletedPayout(),
                    'identity' => (bool) $profile?->hasCompletedIdentity(),
                    'fee' => (bool) $profile?->hasCompletedFee(),
                    'agreement' => $profile?->submitted_at !== null && $profile?->agreement_accepted_at !== null,
                },
            ])->all(),
            'profile' => $profile ? [
                'display_name' => $profile->display_name,
                'bio' => $profile->bio,
                'story' => $profile->story,
                'division' => $profile->division,
                'district' => $profile->district,
                'place' => collect([Bangladesh::districtName($profile->district), Bangladesh::divisionName($profile->division)])->filter()->join(', '),
                'website' => $profile->website,
                'social_links' => (object) ($profile->social_links ?? []),
                'status' => $profile->status->value,
                'rejection_reason' => $profile->rejection_reason,
                'suspension_reason' => $profile->suspension_reason,
                'submitted_at' => $profile->submitted_at?->toIso8601String(),
                'photo' => $media('photo', 'square')[0] ?? null,
                'cover' => $media('cover', 'wide')[0] ?? null,
                'portfolio' => $media('portfolio', 'thumb'),
                'identity' => ($check = $profile->verification()->first()) ? [
                    'name_on_nid' => $check->name_on_nid,
                    'masked_number' => $check->nid_last4 ? $check->maskedNumber() : null, // never the number
                    'has_birth_date' => filled($check->date_of_birth),       // never the date itself
                    'front' => $check->document('front') !== null,
                    'back' => $check->document('back') !== null,
                    'status' => $check->status,
                ] : null,
                'registration' => ($registration = $profile->registration()->with('coupon:id,code')->first()) ? [
                    'fee' => (float) $registration->fee,
                    'discount' => (float) $registration->discount,
                    'amount_due' => (float) $registration->amount_due,
                    'status' => $registration->status->value,
                    'coupon' => $registration->coupon?->code,
                    'locked' => $registration->isLocked(),
                ] : null,
                'payout' => ($method = $profile->payoutMethods()->where('is_default', true)->first()) ? [
                    'type' => $method->type,
                    'account_name' => $method->account_name,
                    'masked_number' => $method->maskedNumber(), // never the full number
                    'bank_name' => $method->bank_name,
                    'branch_name' => $method->branch_name,
                    'routing_number' => $method->routing_number,
                ] : null,
            ] : null,
        ];
    }
}
