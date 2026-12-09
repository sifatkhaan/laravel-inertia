<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ArtworkStatus;
use App\Http\Controllers\Controller;
use App\Models\Artwork;
use App\Services\ArtworkImages;
use App\Services\ArtworkModels;
use App\Services\ArtworkReview;
use App\Services\ArtworkVideos;
use App\Services\Commission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The artwork review queue (step 2.5). Reviewers see every photo, video, 3D model and 360° view side by side
 * with the details, and a warning when a photo looks like another artwork's (checked again when the page opens,
 * so uploads that came later are caught too). Decisions go through App\Services\ArtworkReview.
 */
class ArtworkReviewController extends Controller
{
    private const TABS = [
        'pending' => [ArtworkStatus::PendingReview],
        'changes' => [ArtworkStatus::ChangesRequested],
        'rejected' => [ArtworkStatus::Rejected],
        'approved' => [ArtworkStatus::Approved],
    ];

    public function index(Request $request)
    {
        $tab = array_key_exists($request->input('tab'), self::TABS) ? $request->input('tab') : 'pending';
        $search = trim((string) $request->input('q'));

        $artworks = Artwork::query()
            ->with(['artist:id,display_name,user_id', 'mainVariant', 'media'])
            ->whereIn('status', self::TABS[$tab])
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $q->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('title_bn', 'like', $like)
                    ->orWhereHas('artist', fn ($a) => $a->where('display_name', 'like', $like)));
            })
            // Waiting longest first, so nobody is forgotten; decided ones newest first.
            ->when($tab === 'pending', fn ($q) => $q->orderBy('submitted_at')->orderBy('id'), fn ($q) => $q->latest('reviewed_at')->latest('id'))
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Artwork $artwork) => [
                'id' => $artwork->id,
                'title' => $artwork->translated('title'),
                'artist' => $artwork->artist?->display_name,
                'own' => ArtworkReview::isOwnArtwork($artwork, $request->user()),
                'kind' => $artwork->kind,
                'image' => $artwork->imageUrl('thumb'),
                'price' => $artwork->mainVariant?->price !== null ? (float) $artwork->mainVariant->price : null,
                'submitted_at' => $artwork->submitted_at?->toIso8601String(),
                'reviewed_at' => $artwork->reviewed_at?->toIso8601String(),
                'counts' => [
                    'photos' => $artwork->media->where('collection_name', 'images')->count(),
                    'videos' => $artwork->media->where('collection_name', 'video')->count(),
                    'model' => $artwork->media->where('collection_name', 'model_3d')->isNotEmpty(),
                    'spin' => $artwork->media->where('collection_name', 'spin_360')->count(),
                ],
                // Saved at upload time; the review page checks again against everything uploaded since.
                'copy_warning' => $artwork->media->where('collection_name', 'images')
                    ->contains(fn (Media $m) => !empty($m->getCustomProperty('similar'))),
            ]);

        $counts = collect(self::TABS)->map(fn ($statuses) => Artwork::whereIn('status', $statuses)->count());

        return inertia('Admin/Reviews/Index', [
            'artworks' => $artworks,
            'filters' => ['tab' => $tab, 'q' => $search],
            'counts' => $counts,
        ]);
    }

    public function show(Request $request, Artwork $artwork, Commission $commission, ArtworkImages $images)
    {
        $artwork->load(['artist.user:id,name,email', 'category.parent', 'materials', 'tags', 'mainVariant', 'media', 'reviewer:id,name']);
        $artist = $artwork->artist;
        $price = $artwork->mainVariant?->price;

        return inertia('Admin/Reviews/Show', [
            'artwork' => [
                'id' => $artwork->id,
                'status' => $artwork->status->value,
                'title_bn' => $artwork->title_bn,
                'title_en' => $artwork->title_bn && $artwork->title === $artwork->title_bn ? null : $artwork->title,
                'description_bn' => $artwork->description_bn,
                'description_en' => $artwork->description,
                'story' => $artwork->story,
                'category' => $artwork->category ? trim(($artwork->category->parent ? $artwork->category->parent->translated('name') . ' › ' : '') . $artwork->category->translated('name')) : null,
                'kind' => $artwork->kind,
                'surface' => $artwork->surface,
                'materials' => $artwork->materials->map->translated('name')->values(),
                'styles' => $artwork->tags->where('type', 'style')->map->translated('name')->values(),
                'subjects' => $artwork->tags->where('type', 'subject')->map->translated('name')->values(),
                'size' => ['width' => $artwork->width, 'height' => $artwork->height, 'depth' => $artwork->depth, 'unit' => $artwork->unit],
                'weight_kg' => $artwork->weight_kg,
                'year_created' => $artwork->year_created,
                'is_framed' => $artwork->is_framed,
                'is_fragile' => $artwork->is_fragile,
                'ready_to_ship_days' => $artwork->ready_to_ship_days,
                'price' => $price !== null ? (float) $price : null,
                'compare_at_price' => $artwork->mainVariant?->compare_at_price !== null ? (float) $artwork->mainVariant->compare_at_price : null,
                'earning' => $price !== null && $artist ? $commission->forSale($artist, $price) : null,
                'color' => $artwork->dominant_color,
                'color_family' => $artwork->color_family,
                'submitted_at' => $artwork->submitted_at?->toIso8601String(),
                'reviewed_at' => $artwork->reviewed_at?->toIso8601String(),
                'reviewer' => $artwork->reviewer?->name,
                'reason' => $artwork->rejection_reason,
                'public_url' => $artwork->status === ArtworkStatus::Approved ? route('items.show', $artwork->id, false) : null,
                'own' => ArtworkReview::isOwnArtwork($artwork, $request->user()),
                'photos' => $artwork->getMedia('images')->values()->map(fn (Media $media) => [
                    'id' => $media->id,
                    'large' => $media->hasGeneratedConversion('large') ? $media->getUrl('large') : null,
                    'thumb' => $media->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : null,
                ]),
                'videos' => $artwork->getMedia('video')->values()->map(fn (Media $media) => [
                    'id' => $media->id,
                    'kind' => ArtworkVideos::kind($media),
                    'status' => ArtworkVideos::status($media),
                ] + (ArtworkVideos::urls($media) ?? [])),
                'model_url' => ArtworkModels::url($artwork->getFirstMedia('model_3d')),
                'spin' => $artwork->spinFrames(),
                'spin_count' => $artwork->getMedia('spin_360')->count(),
            ],
            'artist' => $artist ? [
                'id' => $artist->id,
                'name' => $artist->display_name,
                'status' => $artist->status->value,
                'photo' => $artist->photoUrl(),
                'approved_artworks' => Artwork::where('artist_profile_id', $artist->id)->where('status', ArtworkStatus::Approved)->count(),
                'rejected_artworks' => Artwork::where('artist_profile_id', $artist->id)->where('status', ArtworkStatus::Rejected)->count(),
            ] : null,
            'copies' => $this->copies($artwork, $images),
            'history' => Activity::query()->where('subject_type', $artwork->getMorphClass())->where('subject_id', $artwork->id)
                ->where(fn ($q) => $q->where('log_name', 'review')->orWhere(fn ($q) => $q->where('description', 'updated')->whereNotNull('properties->attributes->status')))
                ->with('causer:id,name')->latest('id')->limit(30)->get()
                ->map(fn (Activity $a) => [
                    'at' => $a->created_at?->toIso8601String(),
                    'by' => $a->causer?->name,
                    'status' => $a->properties['attributes']['status'] ?? null,
                    'decision' => $a->properties['decision'] ?? null,
                    'message' => $a->properties['message'] ?? null,
                ]),
        ]);
    }

    public function approve(Request $request, Artwork $artwork, ArtworkReview $review)
    {
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $review->approve($artwork, $request->user(), filled($validated['note'] ?? null) ? trim($validated['note']) : null);

        return $this->next($artwork, __('Approved. ":title" is now in the shop and the artist was emailed.', ['title' => $artwork->translated('title')]));
    }

    public function requestChanges(Request $request, Artwork $artwork, ArtworkReview $review)
    {
        $review->requestChanges($artwork, $request->user(), $this->reason($request));

        return $this->next($artwork, __('Sent back to the artist with your notes. We emailed them.'));
    }

    public function reject(Request $request, Artwork $artwork, ArtworkReview $review)
    {
        $review->reject($artwork, $request->user(), $this->reason($request));

        return $this->next($artwork, __('Rejected. We emailed the artist the reason.'));
    }

    // ---------------------------------------------------------------------------------------------

    private function reason(Request $request): string
    {
        return trim($request->validate(['reason' => ['required', 'string', 'min:10', 'max:2000']])['reason']);
    }

    /** After a decision, straight on to the next artwork waiting (the oldest), or back to the list. */
    private function next(Artwork $done, string $message)
    {
        $next = Artwork::where('status', ArtworkStatus::PendingReview)->whereKeyNot($done->id)
            ->whereDoesntHave('artist', fn ($q) => $q->where('user_id', request()->user()->id))
            ->orderBy('submitted_at')->orderBy('id')->value('id');

        return ($next ? redirect()->route('admin.reviews.show', $next) : redirect()->route('admin.reviews.index'))
            ->with('success', $message);
    }

    /**
     * Other artworks whose photos look like this one's, worked out now from every fingerprint on file.
     *
     * @return list<array{artwork_id: int, title: ?string, artist: ?string, same_artist: bool, status: ?string, thumb: ?string, distance: int, photo: int, url: ?string}>
     */
    private function copies(Artwork $artwork, ArtworkImages $images): array
    {
        $fingerprints = DB::table('image_fingerprints')->where('artwork_id', $artwork->id)->pluck('hash', 'media_id');
        $order = $artwork->getMedia('images')->pluck('id')->flip();
        $best = [];
        foreach ($fingerprints as $mediaId => $hash) {
            foreach ($images->similar($hash, exceptArtworkId: $artwork->id) as $match) {
                $id = $match['artwork_id'];
                if (!isset($best[$id]) || $match['distance'] < $best[$id]['distance']) {
                    $best[$id] = $match + ['photo' => ($order[$mediaId] ?? 0) + 1];
                }
            }
        }
        if (!$best) {
            return [];
        }

        $others = Artwork::withTrashed()->with(['artist:id,display_name', 'media'])->whereKey(array_keys($best))->get()->keyBy('id');

        return collect($best)->sortBy('distance')->map(function (array $match) use ($others, $artwork) {
            $other = $others[$match['artwork_id']] ?? null;

            return [
                'artwork_id' => $match['artwork_id'],
                'title' => $other?->translated('title'),
                'artist' => $other?->artist?->display_name,
                'same_artist' => $match['artist_profile_id'] === $artwork->artist_profile_id,
                'status' => $other?->status?->value,
                'thumb' => $other?->imageUrl('thumb'),
                'distance' => $match['distance'],
                'photo' => $match['photo'],
                'url' => $other ? route('admin.reviews.show', $other->id, false) : null,
            ];
        })->values()->all();
    }
}
