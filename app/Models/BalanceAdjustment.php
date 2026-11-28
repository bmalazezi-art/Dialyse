<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** SOLL / Saldo alt set by hand for one person and month (null = calculated). */
class BalanceAdjustment extends Model
{
    protected $fillable = ['employee_id', 'year', 'month', 'target', 'balance_prev', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['target' => 'decimal:4', 'balance_prev' => 'decimal:4'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
