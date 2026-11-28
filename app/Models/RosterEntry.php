<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RosterEntry extends Model
{
    protected $fillable = [
        'roster_id', 'employee_id', 'date', 'shift_code_id', 'location_id',
        'extra_hours', 'extra_reason', 'note', 'swapped_with_employee_id',
        'locked', 'is_lead', 'lead_manual', 'changed_after_publish', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => DateOnly::class,
            'extra_hours' => 'decimal:6', // exact minutes (20 min = 0.333333 h)
            'locked' => 'boolean',
            'is_lead' => 'boolean',
            'lead_manual' => 'boolean',
            'changed_after_publish' => 'boolean',
        ];
    }

    public function roster(): BelongsTo
    {
        return $this->belongsTo(Roster::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shiftCode(): BelongsTo
    {
        return $this->belongsTo(ShiftCode::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function swappedWith(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'swapped_with_employee_id');
    }
}
