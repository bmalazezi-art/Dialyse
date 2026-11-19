<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonthlyBalance extends Model
{
    protected $fillable = [
        'employee_id', 'year', 'month', 'target_hours', 'actual_hours', 'paid_hours',
        'balance_prev', 'balance_new', 'vacation_left',
    ];

    protected function casts(): array
    {
        return [
            'target_hours' => 'decimal:2',
            'actual_hours' => 'decimal:2',
            'paid_hours' => 'decimal:2',
            'balance_prev' => 'decimal:2',
            'balance_new' => 'decimal:2',
            'vacation_left' => 'decimal:1',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
