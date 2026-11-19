<?php

namespace App\Models;

use App\Enums\ShiftGroup;
use Illuminate\Database\Eloquent\Model;

class ShiftCode extends Model
{
    protected $fillable = [
        'code', 'label', 'color', 'group', 'starts_at', 'ends_at',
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
}
