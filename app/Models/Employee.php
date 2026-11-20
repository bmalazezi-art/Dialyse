<?php

namespace App\Models;

use App\Enums\EmployeeRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'first_name', 'last_name', 'role', 'employment_pct',
        'is_core', 'can_work_ege', 'ege_only', 'can_do_pd', 'vacation_days_per_year', 'opening_balance', 'active', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'role' => EmployeeRole::class,
            'employment_pct' => 'integer',
            'is_core' => 'boolean',
            'can_work_ege' => 'boolean',
            'ege_only' => 'boolean',
            'can_do_pd' => 'boolean',
            'vacation_days_per_year' => 'decimal:1',
            'opening_balance' => 'decimal:2',
            'active' => 'boolean',
        ];
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => "{$this->first_name} {$this->last_name}");
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    /** Display order everywhere: core staff first, then by employment % (100, 80, 70 …), then manual order. */
    public function scopeRosterOrder(Builder $query): void
    {
        $query->orderByDesc('is_core')->orderByDesc('employment_pct')->orderBy('sort')->orderBy('last_name');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rosterEntries(): HasMany
    {
        return $this->hasMany(RosterEntry::class);
    }

    public function balances(): HasMany
    {
        return $this->hasMany(MonthlyBalance::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(StaffRequest::class);
    }
}
