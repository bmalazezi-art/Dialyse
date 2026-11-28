<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Stunden abbauen": for `months` months from start_year/start_month a person works
 * `hours` less per month (mode reduce) or only `hours` per month (mode limit).
 */
class HourPlan extends Model
{
    public const REDUCE = 'reduce';

    public const LIMIT = 'limit';

    protected $fillable = ['employee_id', 'start_year', 'start_month', 'months', 'mode', 'hours', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['hours' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function start(): CarbonImmutable
    {
        return CarbonImmutable::create($this->start_year, $this->start_month, 1);
    }

    public function end(): CarbonImmutable
    {
        return $this->start()->addMonthsNoOverflow($this->months - 1);
    }

    /** 1-based number of the given month within the plan ("Monat 2 von 3"). */
    public function monthNumber(int $year, int $month): int
    {
        return (int) $this->start()->diffInMonths(CarbonImmutable::create($year, $month, 1)) + 1;
    }

    /** Plans that cover the given month. */
    public function scopeCovering(Builder $query, int $year, int $month): void
    {
        $index = $year * 12 + $month - 1;
        $query->whereRaw('(start_year * 12 + start_month - 1) <= ?', [$index])
            ->whereRaw('(start_year * 12 + start_month - 1 + months - 1) >= ?', [$index]);
    }

    /** Target hours for the planner after applying this plan to the normal target. */
    public function apply(float $target): float
    {
        return $this->mode === self::LIMIT
            ? min($target, (float) $this->hours)
            : max(0, $target - (float) $this->hours);
    }
}
