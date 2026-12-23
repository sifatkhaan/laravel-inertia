<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\HasBanglaFields;
use App\Enums\ArtworkStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Services\ArtworkModels;
use App\Services\ArtworkVideos;
use App\Services\Watermark;
use Spatie\Image\Enums\AlignPosition;
use Spatie\Image\Enums\Fit;
use Spatie\Image\Enums\Unit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Artwork extends Model implements HasMedia
{
    use HasBanglaFields, HasFactory, InteractsWithMedia, RecordsActivity, SoftDeletes;

    /** Fields whose changes are written to the activity log. */
    protected function activityAttributes(): array
    {
        return ['title', 'title_bn', 'status', 'category_id', 'artist_profile_id', 'published_at', 'sold_elsewhere_at', 'deleted_at'];
    }

    /**
     * Image sizes made from each upload (longest side in pixels, WebP). Biggest first.
     * Nothing bigger than 1600px is ever public, and the large one carries the watermark (plan section 7).
     */
    public const IMAGE_SIZES = ['large' => 1600, 'medium' => 800, 'thumb' => 400];

    /** Sizes with the see-through site and artist name. */
    public const WATERMARKED = ['large'];

    /** Artist upload rules (plan section 8). */
    public const MAX_IMAGES = 10;
    /** Artworks that are objects, which can have a 3D model and a 360° view (step 2.4). */
    public const OBJECT_KINDS = ['sculpture', 'craft'];
    public const SPIN_MIN = 12;
    public const SPIN_MAX = 36;
    public const SPIN_SIZE = 1000;
    public const SPIN_MIN_SIDE = 1000;
    public const MAX_IMAGE_KB = 20480;
    public const MIN_SHORT_SIDE = 1500;
    public const KINDS = ['painting', 'sketch', 'sculpture', 'photography', 'digital', 'craft'];
    public const SURFACES = ['paper', 'canvas', 'board', 'wood', 'metal', 'other'];

    // Status, review and counters only ever change through server code, never from a form.
    protected $guarded = ['id', 'status', 'reviewed_by', 'reviewed_at', 'published_at', 'sold_elsewhere_at', 'rating_avg',
        'rating_count', 'views_count', 'sold_count', 'rejection_reason', 'submitted_at', 'perceptual_hash'];

    protected function casts(): array
    {
        return [
            'status' => ArtworkStatus::class,
            'width' => 'decimal:2',
            'height' => 'decimal:2',
            'depth' => 'decimal:2',
            'weight_kg' => 'decimal:2',
            'rating_avg' => 'decimal:2',
            'is_framed' => 'boolean',
            'is_fragile' => 'boolean',
            'has_video' => 'boolean',
            'has_3d' => 'boolean',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
            'sold_elsewhere_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    /** The artist may change the details and photos only before review, or when the team asked for changes. */
    public function isEditableByArtist(): bool
    {
        return in_array($this->status, [ArtworkStatus::Draft, ArtworkStatus::ChangesRequested], true);
    }

    /** Price can also change while the artwork is on sale (every change is logged). */
    public function priceEditableByArtist(): bool
    {
        return $this->isEditableByArtist() || $this->status === ArtworkStatus::Approved;
    }

    /** small / medium / large from the longest side, in cm. */
    public static function sizeClass(float $width, float $height, ?float $depth, string $unit): string
    {
        $longest = max($width, $height, (float) $depth) * ($unit === 'inch' ? 2.54 : 1);

        return $longest < 45 ? 'small' : ($longest < 90 ? 'medium' : 'large');
    }

    public static function orientationOf(float $width, float $height): string
    {
        if ($width <= 0 || $height <= 0 || abs($width - $height) / max($width, $height) <= 0.05) {
            return 'square';
        }

        return $width > $height ? 'landscape' : 'portrait';
    }

    public function registerMediaCollections(): void
    {
        // Originals stay private; only the resized copies are public.
        $this->addMediaCollection('images')
            ->useDisk('originals')
            ->storeConversionsOnDisk('public')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);

        // The artist's video file stays private too; the shop gets a 720p marked copy (App\Services\ArtworkVideos).
        $this->addMediaCollection('video')
            ->useDisk('originals')
            ->storeConversionsOnDisk('public')
            ->acceptsMimeTypes(['video/mp4', 'video/quicktime']);

        // Sculptures and crafts (step 2.4): a GLB model (the shop gets a cleaned copy, App\Services\ArtworkModels)
        // and/or 12-36 photos taken all around it for the 360° view.
        $this->addMediaCollection('model_3d')
            ->useDisk('originals')
            ->storeConversionsOnDisk('public')
            ->singleFile();
        $this->addMediaCollection('spin_360')
            ->useDisk('originals')
            ->storeConversionsOnDisk('public')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        foreach (self::IMAGE_SIZES as $name => $size) {
            $conversion = $this->addMediaConversion($name)
                ->performOnCollections('images')
                ->fit(Fit::Max, $size, $size);

            if (in_array($name, self::WATERMARKED, true) && self::bigEnoughForMark($media)) {
                $conversion->watermark(app(Watermark::class)->pathFor($this->artist), AlignPosition::Center,
                    width: 70, widthUnit: Unit::Percent, alpha: 40);
            }

            $conversion->format('webp')->quality(82)->queued();
        }

        // Link previews (Facebook, WhatsApp): JPEG, because not every app shows WebP. Marked like the large size (step 2.8).
        $this->addMediaConversion('share')->performOnCollections('images')->fit(Fit::Max, 1200, 1200)
            ->when(self::bigEnoughForMark($media), fn ($conversion) => $conversion->watermark(app(Watermark::class)->pathFor($this->artist),
                AlignPosition::Center, width: 70, widthUnit: Unit::Percent, alpha: 40))
            ->format('jpg')->quality(80)->queued();

        // 360° frames: one marked size for the viewer, one small for the artist's list.
        $this->addMediaConversion('spin')->performOnCollections('spin_360')->fit(Fit::Max, self::SPIN_SIZE, self::SPIN_SIZE)
            ->when(self::bigEnoughForMark($media), fn ($conversion) => $conversion->watermark(app(Watermark::class)->pathFor($this->artist),
                AlignPosition::Center, width: 70, widthUnit: Unit::Percent, alpha: 40))
            ->format('webp')->quality(80)->queued();
        $this->addMediaConversion('spin_thumb')->performOnCollections('spin_360')->fit(Fit::Max, 240, 240)
            ->format('webp')->quality(75)->queued();
    }

    /** A mark on a tiny picture would be unreadable (and can't be scaled); artist photos are 1500px+ anyway. */
    private static function bigEnoughForMark(?Media $media): bool
    {
        $size = $media ? @getimagesize($media->getPath()) : false;

        return !$size || min($size[0], $size[1]) >= 300;
    }
    /**
     * URL of the main image at the given size, or of the nearest size already made.
     * Null while a new upload is still being processed.
     */
    /** The JPEG picture for link previews, or null until it is made. */
    public function shareImageUrl(): ?string
    {
        $media = $this->getFirstMedia('images');

        return $media?->hasGeneratedConversion('share') ? $media->getUrl('share') : null;
    }

    public function imageUrl(string $size = 'medium'): ?string
    {
        $media = $this->getFirstMedia('images');

        return $media ? self::nearestSizeUrl($media, $size) : null;
    }

    /** @return list<array{thumb: ?string, medium: ?string, large: ?string}> every gallery image */
    public function imageGallery(): array
    {
        return $this->getMedia('images')
            ->map(fn (Media $media) => collect(self::IMAGE_SIZES)
                ->map(fn ($px, $name) => $media->hasGeneratedConversion($name) ? $media->getUrl($name) : null)
                ->all())
            ->values()
            ->all();
    }

    /** Ready videos (artwork, making, packaging); the ones still being prepared are left out. */
    public function videos(): array
    {
        return ArtworkVideos::readyList($this->getMedia('video'));
    }

    public function isObject(): bool
    {
        return in_array($this->kind, self::OBJECT_KINDS, true);
    }

    /** The cleaned public copy of the 3D model, or null. */
    public function modelUrl(): ?string
    {
        return ArtworkModels::url($this->getFirstMedia('model_3d'));
    }

    /** The 360° frames in order, once there are enough and all are ready; otherwise empty. */
    public function spinFrames(): array
    {
        $frames = $this->getMedia('spin_360');
        if ($frames->count() < self::SPIN_MIN || $frames->contains(fn (Media $frame) => !$frame->hasGeneratedConversion('spin'))) {
            return [];
        }

        return $frames->map(fn (Media $frame) => $frame->getUrl('spin'))->values()->all();
    }

    /** The first ready video (shop copy, poster, preview), or null. */
    public function video(): ?array
    {
        return $this->videos()[0] ?? null;
    }

    public function videoUrl(): ?string
    {
        return $this->video()['url'] ?? null;
    }

    private static function nearestSizeUrl(Media $media, string $size): ?string
    {
        $sizes = array_keys(self::IMAGE_SIZES);
        $start = (int) array_search($size, $sizes, true);
        // The wanted size, then smaller ones, then bigger ones.
        $order = array_merge(array_slice($sizes, $start), array_reverse(array_slice($sizes, 0, $start)));

        foreach ($order as $candidate) {
            if ($media->hasGeneratedConversion($candidate)) {
                return $media->getUrl($candidate);
            }
        }

        return null;
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class, 'artist_profile_id');
    }

    /** The shop address of this artwork (relative, so it works on any host). */
    public function publicUrl(bool $absolute = true): string
    {
        return route('artworks.show', $this->slug, $absolute);
    }

    /** The team member who made the last review decision. */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ArtworkVariant::class);
    }

    /** The original (or else the first active) variant: the one sold by default. */
    public function mainVariant(): HasOne
    {
        return $this->hasOne(ArtworkVariant::class)->ofMany(
            ['id' => 'min'],
            fn ($q) => $q->where('is_active', true)->where('type', 'original'),
        );
    }

    public function materials(): BelongsToMany
    {
        return $this->belongsToMany(Material::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ArtworkQuestion::class);
    }

    public function copyrightReports(): HasMany
    {
        return $this->hasMany(CopyrightReport::class);
    }

    /** Only artworks customers may see. */
    public function scopePublished(Builder $query): void
    {
        // A custom piece made for one customer (step 5.5) is never listed in the shop.
        $query->onSale()->whereNull('artworks.reserved_for_user_id');
    }

    /** On sale and open to this visitor: everything listed, plus a custom piece made for them. */
    public function scopePublishedFor(Builder $query, ?int $userId): void
    {
        $query->onSale()->where(fn (Builder $q) => $q->whereNull('artworks.reserved_for_user_id')
            ->when($userId, fn ($q) => $q->orWhere('artworks.reserved_for_user_id', $userId)));
    }

    public function scopeOnSale(Builder $query): void
    {
        // A suspended artist's work leaves the shop with them (step 1.6).
        $query->where('artworks.status', ArtworkStatus::Approved)->whereNotNull('artworks.published_at')
            ->whereHas('artist', fn (Builder $artist) => $artist->where('status', \App\Enums\ArtistStatus::Approved));
    }

    public function isReserved(): bool
    {
        return $this->reserved_for_user_id !== null;
    }
}
