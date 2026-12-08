<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Class is renamed to Category when the old item tables go away (step 0.4).
class category extends Model
{
    use HasFactory;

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
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    public function artworks(): HasMany
    {
        return $this->hasMany(Artwork::class, 'category_id');
    }

    // Old structure, kept until step 0.4.
    public function items()
    {
        return $this->hasMany(Item::class);
    }

    public function subCategories()
    {
        return $this->hasMany(SubCategory::class, 'category_id', 'id');
    }
}
