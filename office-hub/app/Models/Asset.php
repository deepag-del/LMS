<?php

namespace App\Models;

use App\Casts\DateOnly;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Asset extends Model
{
    public const CATEGORIES = ['laptop' => 'Laptop', 'desktop' => 'Desktop', 'phone' => 'Phone', 'printer' => 'Printer',
        'furniture' => 'Furniture', 'vehicle' => 'Vehicle', 'equipment' => 'Equipment', 'other' => 'Other'];

    public const STATUSES = ['in_use' => 'In use', 'spare' => 'Spare', 'repair' => 'In repair', 'retired' => 'Retired'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['purchase_date' => DateOnly::class, 'warranty_until' => DateOnly::class, 'cost' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
