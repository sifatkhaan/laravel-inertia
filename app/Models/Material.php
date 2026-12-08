<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Material extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'name_bn', 'slug'];

    public function artworks(): BelongsToMany
    {
        return $this->belongsToMany(Artwork::class);
    }
}
