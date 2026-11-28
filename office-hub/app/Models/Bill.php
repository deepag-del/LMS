<?php

namespace App\Models;

use App\Casts\DateOnly;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A payable (we owe a vendor) or receivable (a customer owes us). */
class Bill extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['bill_date' => DateOnly::class, 'due_date' => DateOnly::class, 'paid_on' => DateOnly::class, 'amount' => 'decimal:2'];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function scopeOpen($q)
    {
        return $q->whereNull('paid_on');
    }

    public function getStateAttribute(): string
    {
        if ($this->paid_on) {
            return $this->kind === 'payable' ? 'paid' : 'received';
        }

        return $this->due_date->isBefore(today()) ? 'overdue' : 'open';
    }
}
