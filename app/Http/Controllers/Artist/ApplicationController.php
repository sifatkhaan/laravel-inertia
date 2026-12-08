<?php

namespace App\Http\Controllers\Artist;

use App\Enums\ArtistStatus;
use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\Setting;
use App\Services\ArtistAgreement;
use App\Support\Bangladesh;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Becoming an artist (step 1.1): profile → work samples → agreement → sent for review.
 * Payout details, NID and the registration fee are added as steps in 1.2–1.4.
 */
class ApplicationController extends Controller
{
    public const STEPS = ['profile', 'samples', 'agreement'];

    public const SOCIAL_NETWORKS = ['facebook', 'instagram', 'youtube', 'behance'];

    /** Public page that explains selling here. */
    public function join(Request $request)
    {
        return inertia('Artist/Join', [
            'commission' => (float) Setting::get('commission.minimum_rate', 15),
            'fee' => (float) Setting::get('registration.fee', 1000),
            'application' => $this->profileOf($request)?->status?->value,
        ]);
    }

    /** Goes to the first step that still needs doing. */
    public function resume(Request $request)
    {
        $profile = $this->profileOf($request);

        return redirect()->route('artist.apply.' . match (true) {
            !$profile || !$profile->hasCompletedProfile() => 'profile',
            !$profile->isEditable() => 'status',
            !$profile->hasCompletedSamples() => 'samples',
            default => 'agreement',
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
        $profile = $this->editableProfile($request, 'profile');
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

        return redirect()->route('artist.apply.agreement');
    }

    public function agreement(Request $request, ArtistAgreement $agreement)
    {
        $profile = $this->editableProfile($request, 'samples');
        if (!$profile instanceof ArtistProfile) {
            return $profile;
        }

        return inertia('Artist/Apply/Agreement', $this->shared($profile) + [
            'agreement' => ['title' => $agreement->title(), 'html' => $agreement->html()],
        ]);
    }

    public function submit(Request $request, ArtistAgreement $agreement)
    {
        $user = $request->user();
        $profile = $this->profileOf($request);
        abort_unless($profile?->isEditable(), 403);
        if (!$profile->hasCompletedProfile() || !$profile->hasCompletedSamples()) {
            return redirect()->route('artist.apply.resume');
        }

        $validated = $request->validate([
            'accepted' => ['accepted'],
            'signed_name' => ['required', 'string', 'min:3', 'max:100'],
        ], [
            'accepted.accepted' => __('Please tick the box to accept the agreement.'),
        ]);

        DB::transaction(function () use ($agreement, $user, $profile, $validated, $request) {
            $agreement->accept($user, $profile, trim($validated['signed_name']), $request);
            $profile->forceFill([
                'status' => ArtistStatus::PendingReview,
                'submitted_at' => now(),
                'rejection_reason' => null,
            ])->save();
        });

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

    /** The artist's profile if the given earlier step is done; otherwise a redirect. */
    private function editableProfile(Request $request, string $previous): ArtistProfile|\Illuminate\Http\RedirectResponse
    {
        $profile = $this->profileOf($request);
        if ($profile && !$profile->isEditable()) {
            return redirect()->route('artist.apply.status');
        }
        if (!$profile?->hasCompletedProfile()) {
            return redirect()->route('artist.apply.profile');
        }
        if ($previous === 'samples' && !$profile->hasCompletedSamples()) {
            return redirect()->route('artist.apply.samples');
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
                'submitted_at' => $profile->submitted_at?->toIso8601String(),
                'photo' => $media('photo', 'square')[0] ?? null,
                'cover' => $media('cover', 'wide')[0] ?? null,
                'portfolio' => $media('portfolio', 'thumb'),
            ] : null,
        ];
    }
}
