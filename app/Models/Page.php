<?php

namespace App\Models;

use App\Models\Concerns\HasBanglaFields;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;

/** A page the team edits (step 6.1): About, Terms, Privacy, Return policy, Delivery, Contact, the Artist Agreement. */
class Page extends Model
{
    use HasBanglaFields, RecordsActivity;

    public const FOOTER_GROUPS = ['help', 'legal'];

    protected $guarded = ['id', 'updated_by'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }

    /** Every change to a page's words is kept in the activity log, so an old version can always be found. */
    protected function activityAttributes(): array
    {
        return ['slug', 'title', 'title_bn', 'body', 'body_bn', 'is_published', 'footer_group'];
    }
}
