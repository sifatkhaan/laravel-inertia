<?php

namespace App\Models;

use App\Models\Concerns\HasBanglaFields;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A picture with a line of text at the top of the home page (step 6.1). */
class Banner extends Model
{
    use HasBanglaFields, RecordsActivity;

    public const MAX = 6;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    protected function activityAttributes(): array
    {
        return ['title', 'title_bn', 'subtitle', 'subtitle_bn', 'image', 'link_url', 'is_active', 'starts_at', 'ends_at'];
    }

    /** Switched on and within its dates. */
    public function scopeShowing(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('sort_order')->orderByDesc('id');
    }

    public function imageUrl(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }
}
