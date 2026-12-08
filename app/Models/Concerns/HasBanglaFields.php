<?php

namespace App\Models\Concerns;

/**
 * For models with an English column and an optional Bangla twin (name / name_bn).
 * translated('name') gives the Bangla text on Bangla pages, else the English one.
 */
trait HasBanglaFields
{
    public function translated(string $field): ?string
    {
        if (app()->getLocale() === 'bn' && filled($this->getAttribute("{$field}_bn"))) {
            return $this->getAttribute("{$field}_bn");
        }

        return $this->getAttribute($field) ?? $this->getAttribute("{$field}_bn");
    }
}
