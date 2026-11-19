<?php

namespace App\Models;

use App\Enums\ShiftGroup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffingRule extends Model
{
    protected $fillable = ['location_id', 'weekday', 'shift_group', 'required'];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'shift_group' => ShiftGroup::class,
            'required' => 'integer',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
