<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Artwork */
class ArtworkResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $variant = $this->relationLoaded('mainVariant') ? $this->mainVariant : null;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'kind' => $this->kind,
            'surface' => $this->surface,
            'width' => $this->width,
            'height' => $this->height,
            'depth' => $this->depth,
            'unit' => $this->unit,
            'orientation' => $this->orientation,
            'is_fragile' => $this->is_fragile,
            'image_url' => $this->imageUrl(),
            'video_url' => $this->videoUrl(),
            'rating_avg' => (float) $this->rating_avg,
            'status' => $this->status?->value,
            'price' => $variant?->price,
            'stock' => $variant?->stock,
            'variant_id' => $variant?->id,
            'category' => $this->whenLoaded('category', fn () => $this->category?->only('id', 'name', 'name_bn', 'slug', 'parent_id')),
            'materials' => $this->whenLoaded('materials', fn () => $this->materials->pluck('name')),
            // Public artist card: no phone or email (customers contact through the platform).
            'artist' => $this->whenLoaded('artist', fn () => [
                'display_name' => $this->artist->display_name,
                'slug' => $this->artist->slug,
                'bio' => $this->artist->bio,
                'district' => $this->artist->district,
                'rating_avg' => (float) $this->artist->rating_avg,
                'image_url' => \App\Support\PublicUrl::for($this->artist->user?->image),
            ]),
        ];
    }
}
