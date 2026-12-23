<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\HasBanglaFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasBanglaFields, HasFactory, RecordsActivity;

    /** Fields whose changes are written to the activity log. */
    protected function activityAttributes(): array
    {
        return ['name', 'name_bn', 'parent_id', 'is_active'];
    }

    protected $fillable = ['name', 'name_bn', 'slug', 'parent_id', 'type', 'icon', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    public function artworks(): HasMany
    {
        return $this->hasMany(Artwork::class);
    }

    public const MENU_CACHE = 'categories.menu';

    /** Where this collection is shown: the shop with it chosen. */
    public function shopUrl(): string
    {
        if ($this->parent_id) {
            $parent = $this->relationLoaded('parent') ? $this->parent : $this->parent()->first(['id', 'slug']);

            return '/shop?' . http_build_query(['category' => $parent?->slug, 'sub' => $this->slug]);
        }

        return '/shop?' . http_build_query(['category' => $this->slug]);
    }

    /** Top-level categories with their children, for the menu on every page (cached until a category changes). */
    public static function menu(): \Illuminate\Database\Eloquent\Collection
    {
        return \Illuminate\Support\Facades\Cache::rememberForever(self::MENU_CACHE, fn () => static::topLevel()
            ->with(['children' => fn ($q) => $q->where('is_active', true)->select('id', 'name', 'name_bn', 'slug', 'parent_id')])->get(['id', 'name', 'name_bn', 'slug']));
    }

    protected static function booted(): void
    {
        $forget = fn () => \Illuminate\Support\Facades\Cache::forget(self::MENU_CACHE);
        static::saved($forget);
        static::deleted($forget);
    }

    public function scopeTopLevel(Builder $query): void
    {
        $query->whereNull('parent_id')->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    /** This category and its direct children (subcategories). */
    public function familyIds(): array
    {
        return [$this->id, ...$this->children()->pluck('id')->all()];
    }
}
