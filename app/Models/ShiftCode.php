<?php

namespace App\Models;

use App\Enums\ShiftGroup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftCode extends Model
{
    protected $fillable = [
        'code', 'label', 'color', 'group', 'location_id', 'starts_at', 'ends_at',
        'hours', 'counts_as_work', 'is_vacation', 'confidential', 'active', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'group' => ShiftGroup::class,
            'hours' => 'decimal:2',
            'counts_as_work' => 'boolean',
            'is_vacation' => 'boolean',
            'confidential' => 'boolean',
            'active' => 'boolean',
        ];
    }

    /** Fixed location of this code (VEG/SEG → EGE); null = any (main unit by default). */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
