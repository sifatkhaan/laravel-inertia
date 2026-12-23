<?php

namespace App\Http\Controllers\Artist;

use App\Enums\ArtworkStatus;
use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\Artwork;
use App\Models\ArtworkVariant;
use App\Models\Category;
use App\Models\Material;
use App\Models\Tag;
use App\Services\ArtistAgreement;
use App\Services\ArtworkImages;
use App\Services\ArtworkModels;
use App\Services\ArtworkVideos;
use App\Services\Commission;
use App\Services\OfferDesk;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The artist's own artworks (step 2.1): add, edit, photos, send for review.
 *
 * Draft → pending review → (approved | changes requested | rejected). Details and photos can change only in draft
 * or when the team asked for changes, so nobody can swap the pictures after approval. Price can also change
 * while on sale. Every status change runs under a row lock and re-checks the status, and every query is scoped
 * to the signed-in artist: another artist's artwork is a plain 404.
 */
class ArtworkController extends Controller
{
    private const PER_PAGE = 12;

    private const MAX_STYLES = 2;

    private const MAX_SUBJECTS = 3;

    /** List tabs: key => statuses. */
    private const TABS = [
        'all' => null,
        'draft' => [ArtworkStatus::Draft, ArtworkStatus::ChangesRequested],
        'review' => [ArtworkStatus::PendingReview, ArtworkStatus::Processing],
        'live' => [ArtworkStatus::Approved],
        'other' => [ArtworkStatus::Rejected, ArtworkStatus::Archived],
    ];

    public function index(Request $request, Commission $commission)
    {
        $artist = $this->artist($request);
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'all';

        $artworks = $this->owned($artist)
            ->when(self::TABS[$tab], fn (Builder $q, array $statuses) => $q->whereIn('status', $statuses))
            ->with(['mainVariant', 'media'])
            ->latest('updated_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Artwork $artwork) => $this->listItem($artwork, $artist, $commission));

        $counts = $this->owned($artist)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return inertia('ArtistPanel/Artworks/Index', [
            'artworks' => $artworks,
            'tab' => $tab,
            'counts' => collect(self::TABS)->map(fn ($statuses) => $statuses === null
                ? (int) $counts->sum()
                : (int) collect($statuses)->sum(fn (ArtworkStatus $s) => $counts[$s->value] ?? 0)),
        ]);
    }

    public function create(Request $request)
    {
        $this->artist($request);

        return inertia('ArtistPanel/Artworks/Form', $this->formOptions() + ['artwork' => null]);
    }

    public function store(Request $request)
    {
        $artist = $this->artist($request);
        $validated = $this->validateDetails($request);

        $artwork = DB::transaction(function () use ($artist, $validated) {
            $artwork = new Artwork($this->detailAttributes($validated));
            $artwork->artist_profile_id = $artist->id;
            $artwork->slug = $this->uniqueSlug($validated['title_en'] ?? '');
            $artwork->forceFill(['status' => ArtworkStatus::Draft])->save();

            $artwork->variants()->create([
                'type' => 'original', 'label' => 'Original', 'stock' => 1, 'is_active' => true,
                'price' => $validated['price'], 'compare_at_price' => $validated['compare_at_price'] ?? null,
            ]);
            $artwork->materials()->sync($validated['material_ids'] ?? []);
            $this->syncTags($artwork, $validated);

            return $artwork;
        });

        return redirect()->route('artist.artworks.edit', $artwork)
            ->with('success', __('Saved as a draft. Now add photos of the artwork.'));
    }

    public function edit(Request $request, int $artwork, Commission $commission, ArtistAgreement $agreement)
    {
        $artist = $this->artist($request);
        $artwork = $this->find($artist, $artwork);
        $artwork->load(['mainVariant', 'materials:id', 'tags:id,type', 'media']);
        $price = $artwork->mainVariant?->price;

        return inertia('ArtistPanel/Artworks/Form', $this->formOptions() + [
            'artwork' => [
                'id' => $artwork->id,
                'status' => $artwork->status->value,
                'editable' => $artwork->isEditableByArtist(),
                'price_editable' => $artwork->priceEditableByArtist(),
                'can_delete' => $this->deletable($artwork),
                'sold_elsewhere' => $artwork->sold_elsewhere_at !== null,
                'can_mark_sold' => self::canMarkSold($artwork, $artwork->mainVariant),
                'reason' => in_array($artwork->status, [ArtworkStatus::ChangesRequested, ArtworkStatus::Rejected], true)
                    ? $artwork->rejection_reason : null,
                'submitted_at' => $artwork->submitted_at?->toIso8601String(),
                'public_url' => $artwork->status === ArtworkStatus::Approved ? $artwork->publicUrl(false) : null,
                // Only a Bangla title given: the English box stays empty (the column needs a value).
                'title_en' => filled($artwork->title_bn) && $artwork->title === $artwork->title_bn ? '' : $artwork->title,
                'title_bn' => $artwork->title_bn ?? '',
                'description_en' => $artwork->description ?? '',
                'description_bn' => $artwork->description_bn ?? '',
                'story' => $artwork->story ?? '',
                'category_id' => $artwork->category_id,
                'kind' => $artwork->kind,
                'surface' => $artwork->surface ?? '',
                'material_ids' => $artwork->materials->pluck('id'),
                'style_ids' => $artwork->tags->where('type', 'style')->pluck('id')->values(),
                'subject_ids' => $artwork->tags->where('type', 'subject')->pluck('id')->values(),
                'year_created' => $artwork->year_created,
                'width' => $artwork->width !== null ? (float) $artwork->width : null,
                'height' => $artwork->height !== null ? (float) $artwork->height : null,
                'depth' => $artwork->depth !== null ? (float) $artwork->depth : null,
                'unit' => $artwork->unit,
                'weight_kg' => $artwork->weight_kg !== null ? (float) $artwork->weight_kg : null,
                'is_framed' => $artwork->is_framed,
                'is_fragile' => $artwork->is_fragile,
                'ready_to_ship_days' => $artwork->ready_to_ship_days,
                'price' => $price !== null ? (int) $price : null,
                'compare_at_price' => $artwork->mainVariant?->compare_at_price !== null ? (int) $artwork->mainVariant->compare_at_price : null,
                'earning' => $price !== null ? $commission->forSale($artist, $price) : null,
                'images' => $this->images($artwork),
                'videos' => $this->videos($artwork),
                'kind' => $artwork->kind,
                'is_object' => $artwork->isObject(),
                // Prints of this artwork (step 5.5).
                'made_for_customer' => $artwork->isReserved(),
                'can_have_prints' => \App\Services\Editions::canHavePrints($artwork),
                'max_prints' => \App\Services\Editions::MAX_PRINTS,
                'prints' => $artwork->variants()->where('type', 'print')->oldest('id')->get()->map(fn (\App\Models\ArtworkVariant $v) => [
                    'id' => $v->id, 'label' => $v->label, 'price' => (int) $v->price, 'stock' => (int) $v->stock,
                    'edition_size' => $v->edition_size ? (int) $v->edition_size : null, 'sold' => (int) $v->editions_sold, 'is_active' => $v->is_active,
                ])->all(),
                'model' => ($url = ArtworkModels::url($artwork->getFirstMedia('model_3d'))) ? ['url' => $url] : null,
                'spin' => $artwork->getMedia('spin_360')->values()->map(fn (Media $frame) => [
                    'id' => $frame->id,
                    'url' => $frame->hasGeneratedConversion('spin_thumb') ? $frame->getUrl('spin_thumb') : null,
                ])->all(),
            ],
            'agreementCurrent' => $agreement->isAcceptedBy($artist),
        ]);
    }

    public function update(Request $request, int $artwork)
    {
        $artist = $this->artist($request);
        $current = $this->find($artist, $artwork);
        $id = $current->id;

        // Full details before review; only the price once it is on sale.
        $detailsMode = $current->isEditableByArtist();
        abort_unless($detailsMode || $current->priceEditableByArtist(), 403, __('This artwork can no longer be changed.'));
        $validated = $detailsMode ? $this->validateDetails($request) : $request->validate($this->priceRules());

        DB::transaction(function () use ($artist, $id, $validated, $detailsMode) {
            $artwork = $this->lock($artist, $id);
            // The status may have changed while the form was open (for example the team approved it).
            $allowed = $detailsMode ? $artwork->isEditableByArtist() : $artwork->priceEditableByArtist() && !$artwork->isEditableByArtist();
            abort_unless($allowed, 409, __('This artwork changed while you were editing. Please reload the page.'));

            if ($detailsMode) {
                $artwork->fill($this->detailAttributes($validated))->save();
                $artwork->materials()->sync($validated['material_ids'] ?? []);
                $this->syncTags($artwork, $validated);
            }

            $variant = $artwork->variants()->where('type', 'original')->lockForUpdate()->first()
                ?? $artwork->variants()->make(['type' => 'original', 'label' => 'Original', 'stock' => 1]);
            // A custom piece keeps the price agreed with its customer (step 5.5).
            if (!$artwork->isReserved()) {
                $variant->fill(['price' => $validated['price'], 'compare_at_price' => $validated['compare_at_price'] ?? null])->save();
            }
        });

        return back()->with('success', __('Changes saved.'));
    }

    /** Photos go up one per request, so big phone photos never hit the size limit together. */
    public function uploadImage(Request $request, int $artwork, ArtworkImages $images)
    {
        $artist = $this->artist($request);
        $id = $this->find($artist, $artwork)->id;

        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:' . Artwork::MAX_IMAGE_KB, $this->imageSizeRule()],
        ], [
            'file.max' => __('The photo is too big. Use one smaller than :mb MB.', ['mb' => Artwork::MAX_IMAGE_KB / 1024]),
        ]);

        // Turned upright and saved again without GPS or other metadata, before anything is stored (step 2.2).
        try {
            $photo = $images->prepare($request->file('file'));
        } catch (\RuntimeException) {
            return back()->withErrors(['file' => __('This file is not a photo we can read. Use a JPG, PNG or WebP picture.')]);
        }

        try {
            $error = DB::transaction(function () use ($artist, $id, $photo, $images) {
                // Locked, so two uploads at once can't pass the photo limit together.
                $artwork = $this->lock($artist, $id);
                if (!$artwork->isEditableByArtist()) {
                    return __('Photos can be changed only before review, or when our team asks for changes.');
                }
                if ($artwork->getMedia('images')->count() >= Artwork::MAX_IMAGES) {
                    return __('You can add up to :max photos.', ['max' => Artwork::MAX_IMAGES]);
                }
                if ($images->alreadyOnArtwork($artwork, $photo['hash'])) {
                    return __('This photo is already added.');
                }

                // A random name: the artist's own file name (often their name or phone model) never shows in a URL.
                $media = $artwork->addMedia($photo['path'])
                    ->usingFileName(ArtworkImages::randomName($photo['extension']))
                    ->usingName('photo')
                    ->toMediaCollection('images');
                $images->remember($media, $artwork, $photo['hash'], $photo['color'], $photo['family']);
                $images->refreshArtwork($artwork);

                return null;
            });
        } finally {
            if (is_file($photo['path'])) {
                @unlink($photo['path']);
            }
        }

        return $error ? back()->withErrors(['file' => $error]) : back();
    }

    public function removeImage(Request $request, int $artwork, int $media)
    {
        $artist = $this->artist($request);
        $id = $this->find($artist, $artwork)->id;

        DB::transaction(function () use ($artist, $id, $media) {
            $artwork = $this->lock($artist, $id);
            abort_unless($artwork->isEditableByArtist(), 403, __('Photos can be changed only before review, or when our team asks for changes.'));
            $this->ownMedia($artwork, $media)->delete();
            app(ArtworkImages::class)->refreshArtwork($artwork);
        });

        return back();
    }

    /** The first photo is the one shown on cards and in search. */
    public function mainImage(Request $request, int $artwork, int $media)
    {
        $artist = $this->artist($request);
        $id = $this->find($artist, $artwork)->id;

        DB::transaction(function () use ($artist, $id, $media) {
            $artwork = $this->lock($artist, $id);
            abort_unless($artwork->isEditableByArtist(), 403, __('Photos can be changed only before review, or when our team asks for changes.'));
            $chosen = $this->ownMedia($artwork, $media);
            $order = $artwork->getMedia('images')->pluck('id')->reject(fn ($mediaId) => $mediaId === $chosen->id)->prepend($chosen->id);
            Media::setNewOrder($order->values()->all());
            app(ArtworkImages::class)->refreshArtwork($artwork);
        });

        return back();
    }

    public function submit(Request $request, int $artwork, ArtistAgreement $agreement)
    {
        $artist = $this->artist($request);
        $id = $this->find($artist, $artwork)->id;

        if (!$agreement->isAcceptedBy($artist)) {
            return back()->withErrors(['submit' => __('Please accept the new Artist Agreement before sending work for review.')]);
        }

        $error = DB::transaction(function () use ($artist, $id) {
            $artwork = $this->lock($artist, $id);
            if (!$artwork->isEditableByArtist()) {
                return __('This artwork has already been sent.');
            }
            if ($artwork->getMedia('images')->isEmpty()) {
                return __('Add at least one photo of the artwork.');
            }
            // The review team must see the finished pictures (plan section 8).
            $unfinished = $artwork->getMedia('images')->contains(fn (Media $media) => collect(Artwork::IMAGE_SIZES)->keys()
                ->contains(fn (string $size) => !$media->hasGeneratedConversion($size)));
            if ($unfinished) {
                return __('Your photos are still being prepared. Please try again in a minute.');
            }
            $states = $artwork->getMedia('video')->map(fn (Media $media) => ArtworkVideos::status($media));
            if ($states->contains(ArtworkVideos::PROCESSING)) {
                return __('Your video is still being prepared. Please try again in a few minutes.');
            }
            if ($states->contains(ArtworkVideos::FAILED)) {
                return __('Your video could not be prepared. Remove it and upload it again, or send the artwork without it.');
            }
            $frames = $artwork->getMedia('spin_360');
            if ($frames->isNotEmpty() && $frames->count() < Artwork::SPIN_MIN) {
                return __('The 360° view needs at least :min photos. Add more, or remove them all.', ['min' => Artwork::SPIN_MIN]);
            }
            if ($frames->contains(fn (Media $frame) => !$frame->hasGeneratedConversion('spin'))) {
                return __('Your photos are still being prepared. Please try again in a minute.');
            }
            if (!$artwork->variants()->where('type', 'original')->where('price', '>', 0)->exists()) {
                return __('Set a price first.');
            }

            $artwork->copyright_notice = '© ' . $artist->display_name . ', ' . ($artwork->year_created ?? now()->year);
            $artwork->forceFill(['status' => ArtworkStatus::PendingReview, 'submitted_at' => now()])->save();

            return null;
        });

        return $error
            ? back()->withErrors(['submit' => $error])
            : redirect()->route('artist.artworks.index', ['tab' => 'review'])
                ->with('success', __('Sent for review. We usually reply within two working days.'));
    }

    /** Take it back from the queue to change something (only before the team decides). */
    public function withdraw(Request $request, int $artwork)
    {
        $this->transition($request, $artwork, [ArtworkStatus::PendingReview], ArtworkStatus::Draft, ['submitted_at' => null]);

        return back()->with('success', __('Taken back from review. You can change it and send it again.'));
    }

    /** Off the shop for now (sold elsewhere, away, not for sale). */
    public function archive(Request $request, int $artwork)
    {
        $this->transition($request, $artwork, [ArtworkStatus::Approved], ArtworkStatus::Archived);

        return back()->with('success', __('Hidden from the shop.'));
    }

    /** Back on sale: only work that was approved before can come back, unchanged. */
    public function restore(Request $request, int $artwork)
    {
        $artist = $this->artist($request);
        $id = $this->find($artist, $artwork)->id;

        DB::transaction(function () use ($artist, $id) {
            $artwork = $this->lock($artist, $id);
            abort_unless($artwork->status === ArtworkStatus::Archived && $artwork->reviewed_at !== null, 409,
                __('This artwork changed while you were editing. Please reload the page.'));
            $artwork->forceFill(['status' => ArtworkStatus::Approved, 'published_at' => $artwork->published_at ?? now()])->save();
        });

        return back()->with('success', __('Back on sale.'));
    }

    /**
     * The original was sold outside the site: it shows as sold, so nobody orders a piece that is gone.
     * Prints of it stay on sale. A piece in an order here, or made for one customer, can't be marked.
     */
    public function soldElsewhere(Request $request, int $artwork)
    {
        $artist = $this->artist($request);
        $id = $this->find($artist, $artwork)->id;

        DB::transaction(function () use ($artist, $id) {
            $artwork = $this->lock($artist, $id);
            $original = $artwork->variants()->where('type', 'original')->lockForUpdate()->first();
            abort_unless(self::canMarkSold($artwork, $original), 409, __('This artwork changed while you were editing. Please reload the page.'));
            $original->update(['stock' => 0]);
            $artwork->forceFill(['sold_elsewhere_at' => now()])->save();
            OfferDesk::closeFor($original);
        });

        return back()->with('success', __('Marked as sold elsewhere. Buyers now see it as sold.'));
    }

    /** Marked by mistake, or the outside sale fell through. */
    public function notSoldElsewhere(Request $request, int $artwork)
    {
        $artist = $this->artist($request);
        $id = $this->find($artist, $artwork)->id;

        DB::transaction(function () use ($artist, $id) {
            $artwork = $this->lock($artist, $id);
            abort_unless($artwork->sold_elsewhere_at !== null, 409, __('This artwork changed while you were editing. Please reload the page.'));
            $artwork->variants()->where('type', 'original')->lockForUpdate()->firstOrFail()->update(['stock' => 1]);
            $artwork->forceFill(['sold_elsewhere_at' => null])->save();
        });

        return back()->with('success', __('The original can be bought again.'));
    }

    private static function canMarkSold(Artwork $artwork, ?ArtworkVariant $original): bool
    {
        return in_array($artwork->status, [ArtworkStatus::Approved, ArtworkStatus::Archived], true) && $artwork->reviewed_at !== null
            && $artwork->sold_elsewhere_at === null && !$artwork->isReserved() && $original !== null && $original->stock > 0;
    }

    /** Drafts never sent, and rejected work, can be removed. Their photos are deleted with them. */
    public function destroy(Request $request, int $artwork)
    {
        $artist = $this->artist($request);
        $id = $this->find($artist, $artwork)->id;

        DB::transaction(function () use ($artist, $id) {
            $artwork = $this->lock($artist, $id);
            abort_unless($this->deletable($artwork), 403,
                __('Only drafts and rejected work can be deleted. Hide it from the shop instead.'));
            $artwork->clearMediaCollection('images');
            foreach (['video', 'model_3d', 'spin_360'] as $collection) {
                $artwork->clearMediaCollection($collection);
            }
            $artwork->delete();
        });

        return redirect()->route('artist.artworks.index')->with('success', __('Artwork deleted.'));
    }

    /** What the artist would get at a price, from the server's own sums (the form shows it while typing). */
    public function earning(Request $request, Commission $commission)
    {
        $artist = $this->artist($request);
        $validated = $request->validate(['price' => ['required', 'integer', 'min:1', 'max:' . self::MAX_PRICE]]);
        $result = $commission->forSale($artist, $validated['price']);

        return response()->json(['commission' => $result['commission'], 'earning' => $result['earning'], 'rate' => $result['rate']]);
    }

    // ---------------------------------------------------------------------------------------------

    private const MIN_PRICE = 100;
    private const MAX_PRICE = 10000000;

    private function artist(Request $request): ArtistProfile
    {
        return $request->attributes->get('artistProfile');
    }

    private function owned(ArtistProfile $artist): Builder
    {
        return Artwork::query()->where('artist_profile_id', $artist->id);
    }

    private function find(ArtistProfile $artist, int $id): Artwork
    {
        return $this->owned($artist)->findOrFail($id);
    }

    private function lock(ArtistProfile $artist, int $id): Artwork
    {
        return $this->owned($artist)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    private function ownMedia(Artwork $artwork, int $media): Media
    {
        return Media::whereKey($media)->where('model_type', $artwork->getMorphClass())->where('model_id', $artwork->id)
            ->where('collection_name', 'images')->firstOrFail();
    }

    /** @param list<ArtworkStatus> $from */
    private function transition(Request $request, int $artwork, array $from, ArtworkStatus $to, array $extra = []): void
    {
        $artist = $this->artist($request);
        $id = $this->find($artist, $artwork)->id;

        DB::transaction(function () use ($artist, $id, $from, $to, $extra) {
            $locked = $this->lock($artist, $id);
            abort_unless(in_array($locked->status, $from, true), 409, __('This artwork changed while you were editing. Please reload the page.'));
            $locked->forceFill(['status' => $to] + $extra)->save();
        });
    }

    private function validateDetails(Request $request): array
    {
        $year = (int) now()->year;

        $validated = $request->validate([
            'title_en' => ['nullable', 'required_without:title_bn', 'string', 'max:120'],
            'title_bn' => ['nullable', 'required_without:title_en', 'string', 'max:120'],
            'description_en' => ['nullable', 'required_without:description_bn', 'string', 'min:30', 'max:5000'],
            'description_bn' => ['nullable', 'required_without:description_en', 'string', 'min:30', 'max:5000'],
            'story' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'kind' => ['required', Rule::in(Artwork::KINDS)],
            'surface' => ['nullable', Rule::in(Artwork::SURFACES)],
            'material_ids' => ['nullable', 'array', 'max:10'],
            'material_ids.*' => ['integer', 'distinct', 'exists:materials,id'],
            'style_ids' => ['nullable', 'array', 'max:' . self::MAX_STYLES],
            'style_ids.*' => ['integer', 'distinct', Rule::exists('tags', 'id')->where('type', 'style')],
            'subject_ids' => ['nullable', 'array', 'max:' . self::MAX_SUBJECTS],
            'subject_ids.*' => ['integer', 'distinct', Rule::exists('tags', 'id')->where('type', 'subject')],
            'year_created' => ['nullable', 'integer', 'min:1900', 'max:' . $year],
            'width' => ['required', 'numeric', 'min:1', 'max:10000'],
            'height' => ['required', 'numeric', 'min:1', 'max:10000'],
            'depth' => [Rule::requiredIf(in_array($request->input('kind'), ['sculpture', 'craft'], true)), 'nullable', 'numeric', 'min:0.1', 'max:10000'],
            'unit' => ['required', Rule::in(['cm', 'inch'])],
            'weight_kg' => ['nullable', 'numeric', 'min:0.01', 'max:2000'],
            'is_framed' => ['boolean'],
            'is_fragile' => ['boolean'],
            'ready_to_ship_days' => ['required', 'integer', 'min:1', 'max:5'],
            ...$this->priceRules(),
        ], [
            'title_en.required_without' => __('Give the artwork a title, in English or Bangla.'),
            'title_bn.required_without' => __('Give the artwork a title, in English or Bangla.'),
            'description_en.required_without' => __('Describe the artwork, in English or Bangla.'),
            'description_bn.required_without' => __('Describe the artwork, in English or Bangla.'),
        ]);

        // Plain text only: trimmed, and empty strings stored as nothing.
        foreach (['title_en', 'title_bn', 'description_en', 'description_bn', 'story'] as $key) {
            $validated[$key] = filled($validated[$key] ?? null) ? trim($validated[$key]) : null;
        }

        return $validated;
    }

    private function priceRules(): array
    {
        return [
            'price' => ['required', 'integer', 'min:' . self::MIN_PRICE, 'max:' . self::MAX_PRICE],
            // A "was" price must be higher than today's; anything else would mislead buyers.
            'compare_at_price' => ['nullable', 'integer', 'gt:price', 'max:' . self::MAX_PRICE],
        ];
    }

    /** Model columns from the validated form. Orientation and size class are worked out, not typed. */
    private function detailAttributes(array $v): array
    {
        $width = (float) $v['width'];
        $height = (float) $v['height'];
        $depth = isset($v['depth']) ? (float) $v['depth'] : null;

        return [
            // `title` can't be empty: a Bangla-only title fills both.
            'title' => $v['title_en'] ?? $v['title_bn'],
            'title_bn' => $v['title_bn'],
            'description' => $v['description_en'],
            'description_bn' => $v['description_bn'],
            'story' => $v['story'],
            'category_id' => $v['category_id'],
            'kind' => $v['kind'],
            'surface' => $v['surface'] ?? null,
            'year_created' => $v['year_created'] ?? null,
            'width' => $width,
            'height' => $height,
            'depth' => $depth,
            'unit' => $v['unit'],
            'weight_kg' => $v['weight_kg'] ?? null,
            'orientation' => Artwork::orientationOf($width, $height),
            'size_class' => Artwork::sizeClass($width, $height, $depth, $v['unit']),
            'is_framed' => (bool) ($v['is_framed'] ?? false),
            'is_fragile' => (bool) ($v['is_fragile'] ?? false),
            'ready_to_ship_days' => $v['ready_to_ship_days'],
        ];
    }

    /** Short side at least 1500 px (plan section 8), and not so huge that resizing it would exhaust memory. */
    private function imageSizeRule(): Closure
    {
        return function (string $attribute, mixed $file, Closure $fail) {
            $size = $file instanceof \Illuminate\Http\UploadedFile ? @getimagesize($file->getRealPath()) : false;
            if (!$size) {
                $fail(__('This file is not a photo we can read. Use a JPG, PNG or WebP picture.'));

                return;
            }
            [$width, $height] = $size;
            if (min($width, $height) < Artwork::MIN_SHORT_SIDE) {
                $fail(__('The photo is too small: its shorter side must be at least :px pixels. Take it with your phone camera, not a screenshot.', ['px' => Artwork::MIN_SHORT_SIDE]));
            } elseif ($width > 12000 || $height > 12000 || $width * $height > 60_000_000) {
                $fail(__('The photo is too large in pixels. Use one under :mp megapixels.', ['mp' => 60]));
            }
        };
    }

    /** Drafts the team never looked at, and rejected work. Anything reviewed or sold stays on record. */
    private function deletable(Artwork $artwork): bool
    {
        return ($artwork->status === ArtworkStatus::Draft && $artwork->reviewed_at === null) || $artwork->status === ArtworkStatus::Rejected;
    }

    private function images(Artwork $artwork): array
    {
        return $artwork->getMedia('images')->values()->map(fn (Media $media, int $i) => [
            'id' => $media->id,
            'url' => $media->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : null,
            'main' => $i === 0,
        ])->all();
    }

    /** @return array<string, array> one entry per kind the artist has added */
    private function videos(Artwork $artwork): array
    {
        return $artwork->getMedia('video')->mapWithKeys(fn (Media $media) => [
            ArtworkVideos::kind($media) => ['id' => $media->id, 'status' => ArtworkVideos::status($media)] + (ArtworkVideos::urls($media) ?? []),
        ])->all();
    }

    private function listItem(Artwork $artwork, ArtistProfile $artist, Commission $commission): array
    {
        $price = $artwork->mainVariant?->price;

        return [
            'id' => $artwork->id,
            'title' => $artwork->translated('title'),
            'status' => $artwork->status->value,
            'image' => $artwork->imageUrl('thumb'),
            'images' => $artwork->getMedia('images')->count(),
            'price' => $price !== null ? (float) $price : null,
            'earning' => $price !== null ? (float) $commission->forSale($artist, $price)['earning'] : null,
            'reason' => in_array($artwork->status, [ArtworkStatus::ChangesRequested, ArtworkStatus::Rejected], true) ? $artwork->rejection_reason : null,
            'updated_at' => $artwork->updated_at?->toIso8601String(),
            'can_delete' => $this->deletable($artwork),
            'sold_elsewhere' => $artwork->sold_elsewhere_at !== null,
        ];
    }

    private function formOptions(): array
    {
        $name = fn ($model) => $model->translated('name');

        return [
            'categories' => Category::topLevel()->where('is_active', true)
                ->with(['children' => fn ($q) => $q->where('is_active', true)])->get()
                ->map(fn (Category $c) => [
                    'label' => $name($c),
                    'options' => collect([['value' => $c->id, 'label' => $name($c)]])
                        ->concat($c->children->map(fn (Category $child) => ['value' => $child->id, 'label' => $name($c) . ' › ' . $name($child)]))
                        ->all(),
                ])->all(),
            'materials' => Material::orderBy('name')->get()->map(fn (Material $m) => ['value' => $m->id, 'label' => $name($m)])->all(),
            'styles' => Tag::where('type', 'style')->orderBy('name')->get()->map(fn (Tag $tag) => ['value' => $tag->id, 'label' => $name($tag)])->all(),
            'subjects' => Tag::where('type', 'subject')->orderBy('name')->get()->map(fn (Tag $tag) => ['value' => $tag->id, 'label' => $name($tag)])->all(),
            'kinds' => Artwork::KINDS,
            'surfaces' => Artwork::SURFACES,
            'limits' => [
                'styles' => self::MAX_STYLES,
                'subjects' => self::MAX_SUBJECTS,
                'video_mb' => ArtworkVideos::MAX_MB,
                'video_kinds' => ArtworkVideos::KINDS,
                'model_mb' => ArtworkModels::MAX_MB,
                'spin_min' => Artwork::SPIN_MIN,
                'spin_max' => Artwork::SPIN_MAX,
                'spin_min_side' => Artwork::SPIN_MIN_SIDE,
                'object_kinds' => Artwork::OBJECT_KINDS,
                'video_minutes' => ArtworkVideos::MAX_SECONDS / 60,
                'video_seconds' => ArtworkVideos::MAX_SECONDS,
                'images' => Artwork::MAX_IMAGES,
                'mb' => Artwork::MAX_IMAGE_KB / 1024,
                'min_side' => Artwork::MIN_SHORT_SIDE,
                'min_price' => self::MIN_PRICE,
                'max_price' => self::MAX_PRICE,
            ],
        ];
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 80, '') ?: 'art-' . Str::lower(Str::random(6));
        $slug = $base;
        for ($i = 2; Artwork::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** Style and subject tags help buyers find the work in the shop filters (step 2.6). */
    private function syncTags(Artwork $artwork, array $validated): void
    {
        $artwork->tags()->sync([...($validated['style_ids'] ?? []), ...($validated['subject_ids'] ?? [])]);
    }
}
