<?php

namespace App\Models;

use App\Enums\ArtworkStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use App\Support\PublicUrl;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Artwork extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = ['id', 'status', 'reviewed_by', 'reviewed_at', 'published_at', 'rating_avg',
        'rating_count', 'views_count', 'sold_count'];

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
        ];
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class, 'artist_profile_id');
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

    public function imageUrl(): ?string
    {
        return PublicUrl::for($this->image_path);
    }

    public function videoUrl(): ?string
    {
        return PublicUrl::for($this->video_path);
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
        $query->where('status', ArtworkStatus::Approved)->whereNotNull('published_at');
    }
}
