<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvertimePayout extends Model
{
    protected $fillable = ['employee_id', 'year', 'month', 'hours', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['hours' => 'decimal:4'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
