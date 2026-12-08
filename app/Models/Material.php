<?php

namespace App\Models;

use App\Models\Concerns\HasBanglaFields;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Material extends Model
{
    use HasBanglaFields, HasFactory;

    protected $fillable = ['name', 'name_bn', 'slug'];

    public function artworks(): BelongsToMany
    {
        return $this->belongsToMany(Artwork::class);
    }
}
