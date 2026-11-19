<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffRequest extends Model
{
    protected $fillable = [
        'employee_id', 'type', 'start_date', 'end_date', 'shift_code_id',
        'swap_with_employee_id', 'message', 'status', 'decided_by',
        'decided_at', 'admin_comment',
    ];

    protected function casts(): array
    {
        return [
            'type' => RequestType::class,
            'status' => RequestStatus::class,
            'start_date' => DateOnly::class,
            'end_date' => DateOnly::class,
            'decided_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shiftCode(): BelongsTo
    {
        return $this->belongsTo(ShiftCode::class);
    }

    public function swapWith(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'swap_with_employee_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
