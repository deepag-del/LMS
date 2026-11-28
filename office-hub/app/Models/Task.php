<?php

namespace App\Models;

use App\Casts\DateOnly;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    public const AREAS = ['admin' => 'Admin', 'hr' => 'HR', 'finance' => 'Finance'];

    public const PRIORITIES = ['high' => 'High', 'normal' => 'Normal', 'low' => 'Low'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_date' => DateOnly::class, 'done_at' => 'datetime'];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOpen($q)
    {
        return $q->whereNull('done_at');
    }

    public function getTaskStateAttribute(): string
    {
        return match (true) {
            (bool) $this->done_at => 'done',
            $this->is_overdue => 'overdue',
            $this->due_date?->isToday() ?? false => 'today',
            default => 'open',
        };
    }

    public function getIsOverdueAttribute(): bool
    {
        return ! $this->done_at && $this->due_date && $this->due_date->isBefore(today());
    }
}
