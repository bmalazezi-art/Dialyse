<?php

namespace App\Models;

use App\Enums\ShiftGroup;
use Illuminate\Database\Eloquent\Model;

class ShiftCode extends Model
{
    protected $fillable = [
        'code', 'label', 'color', 'group', 'starts_at', 'ends_at',
        'hours', 'counts_as_work', 'active', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'group' => ShiftGroup::class,
            'hours' => 'decimal:2',
            'counts_as_work' => 'boolean',
            'active' => 'boolean',
        ];
    }
}
