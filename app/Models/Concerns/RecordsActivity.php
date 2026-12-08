<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Writes an activity log entry (who, when, old value -> new value) whenever one
 * of the model's important fields changes. Each model lists those fields in
 * activityAttributes(); passwords, tokens and payout numbers are never listed.
 */
trait RecordsActivity
{
    use LogsActivity;

    /** @return list<string> */
    abstract protected function activityAttributes(): array;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('changes')
            ->logOnly($this->activityAttributes())
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
