<?php

namespace App\Models;

use App\Casts\DateOnly;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    public const CATEGORIES = [
        'travel' => 'Travel', 'office' => 'Office supplies', 'utilities' => 'Utilities',
        'maintenance' => 'Repairs & maintenance', 'it' => 'IT & software', 'food' => 'Food & pantry',
        'courier' => 'Courier & postage', 'other' => 'Other',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => DateOnly::class, 'paid_on' => DateOnly::class, 'amount' => 'decimal:2'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
