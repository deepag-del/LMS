<?php

namespace App\Models;

use App\Casts\DateOnly;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    public const STATUSES = [
        'present' => 'Present', 'wfh' => 'Work from home', 'half_day' => 'Half day',
        'leave' => 'On leave', 'absent' => 'Absent',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => DateOnly::class];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
