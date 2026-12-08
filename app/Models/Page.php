<?php

namespace App\Models;

use App\Models\Concerns\HasBanglaFields;
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    use HasBanglaFields;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }
}
