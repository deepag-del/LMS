<?php

namespace App\Models;

use App\Casts\DateOnly;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['show_until' => DateOnly::class];
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function scopeCurrent($q)
    {
        return $q->where(fn ($w) => $w->whereNull('show_until')->orWhereDate('show_until', '>=', today()));
    }
}
