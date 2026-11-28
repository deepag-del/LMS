<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Support\Carbon;

/** Calendar date stored as plain "Y-m-d" (no time part), read back as Carbon. */
class DateOnly implements CastsAttributes
{
    public function get($model, string $key, $value, array $attributes)
    {
        return $value === null ? null : Carbon::parse($value)->startOfDay();
    }

    public function set($model, string $key, $value, array $attributes)
    {
        return $value === null || $value === '' ? null : Carbon::parse($value)->toDateString();
    }
}
