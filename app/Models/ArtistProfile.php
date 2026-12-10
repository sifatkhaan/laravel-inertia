<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use App\Enums\ArtistStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ArtistProfile extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia, RecordsActivity;

    /** Work samples sent with the application. */
    public const PORTFOLIO_MIN = 3;

    public const PORTFOLIO_MAX = 8;

    /** Not usable as an artist address: /artists/join is the join page. */
    public const RESERVED_SLUGS = ['join', 'apply', 'follow'];

    /** Fields whose changes are written to the activity log. */
    protected function activityAttributes(): array
    {
        return ['display_name', 'status', 'commission_rate', 'is_featured', 'auto_payout', 'rejection_reason', 'suspension_reason'];
    }

    // Only the artist's own text fields can be mass assigned; status, owner, review and money fields cannot.
    protected $guarded = ['id', 'user_id', 'status', 'rejection_reason', 'suspension_reason', 'reviewed_by', 'reviewed_at', 'commission_rate', 'is_featured',
        'agreement_accepted_at', 'submitted_at',
        'rating_avg', 'rating_count', 'followers_count'];

    protected function casts(): array
    {
        return [
            'status' => ArtistStatus::class,
            'social_links' => 'array',
            'commission_rate' => 'decimal:2',
            'auto_payout' => 'boolean',
            'rating_avg' => 'decimal:2',
            'is_featured' => 'boolean',
            'reviewed_at' => 'datetime',
            'agreement_accepted_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function registerMediaCollections(): void
    {
        $images = ['image/jpeg', 'image/png', 'image/webp'];

        $this->addMediaCollection('photo')->useDisk('public')->singleFile()->acceptsMimeTypes($images);
        $this->addMediaCollection('cover')->useDisk('public')->singleFile()->acceptsMimeTypes($images);
        // Samples are artworks too: the original stays private, only resized copies are public.
        $this->addMediaCollection('portfolio')->useDisk('originals')->storeConversionsOnDisk('public')->acceptsMimeTypes($images);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('square')->performOnCollections('photo')
            ->fit(Fit::Crop, 400, 400)->format('webp')->quality(82)->queued();
        $this->addMediaConversion('wide')->performOnCollections('cover')
            ->fit(Fit::Max, 1800, 1800)->format('webp')->quality(80)->queued();
        $this->addMediaConversion('medium')->performOnCollections('portfolio')
            ->fit(Fit::Max, 1000, 1000)->format('webp')->quality(82)->queued();
        $this->addMediaConversion('thumb')->performOnCollections('portfolio')
            ->fit(Fit::Max, 400, 400)->format('webp')->quality(80)->queued();
    }

    /** URL of a resized copy; null while it is still being made. */
    public static function convertedUrl(?Media $media, string $conversion): ?string
    {
        return $media?->hasGeneratedConversion($conversion) ? $media->getUrl($conversion) : null;
    }

    public function photoUrl(): ?string
    {
        return self::convertedUrl($this->getFirstMedia('photo'), 'square');
    }

    /** The resized photo, or the original (public) while the copy is being made. */
    public function publicPhotoUrl(): ?string
    {
        return $this->photoUrl() ?? $this->getFirstMedia('photo')?->getUrl();
    }

    public function coverUrl(): ?string
    {
        return self::convertedUrl($this->getFirstMedia('cover'), 'wide');
    }

    /** A unique, readable address part from the name (Bangla-only names get "artist"). */
    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug(Str::limit($name, 50, '')) ?: 'artist';
        // Words used by other addresses under /artists/.
        if (in_array($base, self::RESERVED_SLUGS, true)) {
            $base .= '-artist';
        }
        $slug = $base;
        for ($i = 2; static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** The application can still be changed by the artist (not sent, or sent back). */
    public function isEditable(): bool
    {
        return in_array($this->status, [ArtistStatus::Draft, ArtistStatus::Rejected], true);
    }

    public function hasCompletedProfile(): bool
    {
        return filled($this->display_name) && filled($this->bio) && filled($this->district);
    }

    public function hasCompletedSamples(): bool
    {
        return $this->getMedia('photo')->isNotEmpty() && $this->getMedia('portfolio')->count() >= self::PORTFOLIO_MIN;
    }

    public function hasCompletedPayout(): bool
    {
        return $this->payoutMethods()->exists();
    }

    /** The fee has been worked out (due, or waived by a coupon); paying it comes later. */
    public function hasCompletedFee(): bool
    {
        return $this->registrations()->exists();
    }

    public function hasCompletedIdentity(): bool
    {
        return (bool) $this->verification()->first()?->isComplete();
    }

    /** The first application step still to do before the agreement, or null when all are done. */
    public function firstIncompleteStep(): ?string
    {
        return match (true) {
            !$this->hasCompletedProfile() => 'profile',
            !$this->hasCompletedSamples() => 'samples',
            !$this->hasCompletedPayout() => 'payout',
            !$this->hasCompletedIdentity() => 'identity',
            !$this->hasCompletedFee() => 'fee',
            default => null,
        };
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(ArtistVerification::class);
    }

    /** One NID check per artist (unique in the database). */
    public function verification(): HasOne
    {
        return $this->hasOne(ArtistVerification::class);
    }

    public function payoutMethods(): HasMany
    {
        return $this->hasMany(PayoutMethod::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(ArtistRegistration::class);
    }

    /** The current registration fee record (the newest one). */
    public function registration(): HasOne
    {
        return $this->hasOne(ArtistRegistration::class)->latestOfMany();
    }

    public function artworks(): HasMany
    {
        return $this->hasMany(Artwork::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(ArtistTransaction::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'artist_follows')->withTimestamps();
    }

    public function isApproved(): bool
    {
        return $this->status === ArtistStatus::Approved;
    }

    /** The agreed rate, or the default; never below the platform minimum. */
    public function effectiveCommissionRate(): float
    {
        $minimum = (float) Setting::get('commission.minimum_rate', 15);
        $rate = $this->commission_rate ?? Setting::get('commission.default_rate', $minimum);

        return max((float) $rate, $minimum);
    }

    /** Everything in the ledger, including money still in escrow. */
    public function balance(): float
    {
        return (float) $this->transactions()->sum('amount');
    }

    /** Money that can be withdrawn now (escrow has ended). */
    public function availableBalance(): float
    {
        return (float) $this->transactions()
            ->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now()))
            ->sum('amount');
    }
}
