<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Artwork */
class ArtworkResource extends JsonResource
{
    /** "medium" for lists, "large" on the product page. */
    private string $imageSize = 'medium';

    public function withImageSize(string $size): static
    {
        $this->imageSize = $size;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $variant = $this->relationLoaded('mainVariant') ? $this->mainVariant : null;

        return [
            'id' => $this->id,
            // Bangla text on Bangla pages when the artist wrote it, else English.
            'title' => $this->translated('title'),
            'slug' => $this->slug,
            'url' => $this->slug ? route('artworks.show', $this->slug, false) : null,
            'description' => $this->translated('description'),
            'kind' => $this->kind,
            'surface' => $this->surface,
            'width' => $this->width,
            'height' => $this->height,
            'depth' => $this->depth,
            'unit' => $this->unit,
            'orientation' => $this->orientation,
            'is_fragile' => $this->is_fragile,
            // Null while a new upload is still being resized.
            'image_url' => $this->imageUrl($this->imageSize),
            'thumb_url' => $this->imageUrl('thumb'),
            // Only the marked 720p copy, never the artist's file; null while it is being prepared.
            'video_url' => ($video = $this->video())['url'] ?? null,
            'videos' => $this->when($this->imageSize === 'large', fn () => $this->videos()),
            'model_url' => $this->when($this->imageSize === 'large', fn () => $this->modelUrl()),
            'spin' => $this->when($this->imageSize === 'large', fn () => $this->spinFrames()),
            'video_poster' => $video['poster'] ?? null,
            'video_preview' => $video['preview'] ?? null,
            'gallery' => $this->when($this->imageSize === 'large', fn () => $this->imageGallery()),
            // Product page only (step 2.7).
            'story' => $this->when($this->imageSize === 'large', fn () => $this->story),
            'year_created' => $this->when($this->imageSize === 'large', fn () => $this->year_created),
            // Step 5.2: whose work it is, on every artwork page.
            'copyright_notice' => $this->when($this->imageSize === 'large', fn () => $this->copyright_notice
                ?: '© ' . ($this->artist?->display_name ?? '') . ', ' . ($this->year_created ?? $this->published_at?->year ?? now()->year)),
            'weight_kg' => $this->when($this->imageSize === 'large', fn () => $this->weight_kg !== null ? (float) $this->weight_kg : null),
            'is_framed' => $this->when($this->imageSize === 'large', fn () => (bool) $this->is_framed),
            'ready_to_ship_days' => $this->when($this->imageSize === 'large', fn () => $this->ready_to_ship_days),
            'rating_count' => $this->when($this->imageSize === 'large', fn () => (int) $this->rating_count),
            'edition' => $variant?->type,
            'styles' => $this->whenLoaded('tags', fn () => $this->tags->where('type', 'style')->map(fn ($tag) => ['slug' => $tag->slug, 'name' => $tag->translated('name')])->values()),
            'subjects' => $this->whenLoaded('tags', fn () => $this->tags->where('type', 'subject')->map(fn ($tag) => ['slug' => $tag->slug, 'name' => $tag->translated('name')])->values()),
            'rating_avg' => (float) $this->rating_avg,
            'status' => $this->status?->value,
            'price' => $variant?->price,
            // Shown struck through when it is higher ("on sale").
            'compare_at_price' => $variant && $variant->compare_at_price > $variant->price ? $variant->compare_at_price : null,
            'stock' => $variant?->stock,
            'prints_from' => $this->prints_from !== null ? (float) $this->prints_from : null,
            'variant_id' => $variant?->id,
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => $this->category->id, 'name' => $this->category->translated('name'), 'slug' => $this->category->slug, 'parent_id' => $this->category->parent_id,
                'parent' => $this->category->relationLoaded('parent') && $this->category->parent ? ['id' => $this->category->parent->id, 'name' => $this->category->parent->translated('name'), 'slug' => $this->category->parent->slug] : null] : null),
            'materials' => $this->whenLoaded('materials', fn () => $this->materials->map->translated('name')),
            // Public artist card: no phone or email (customers contact through the platform).
            'artist' => $this->whenLoaded('artist', fn () => [
                'display_name' => $this->artist->display_name,
                'slug' => $this->artist->slug,
                'url' => $this->artist->isApproved() ? route('artists.show', $this->artist->slug, false) : null,
                'bio' => $this->artist->bio,
                'district' => \App\Support\Bangladesh::districtName($this->artist->district),
                'rating_avg' => (float) $this->artist->rating_avg,
                'image_url' => $this->artist->publicPhotoUrl() ?? $this->artist->user?->avatarUrl(),
            ]),
        ];
    }
}
