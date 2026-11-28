<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** Marks on a day, e.g. Plasmapherese in SLK (then SLK needs a 3rd person). */
class DayFlag extends Model
{
    protected $fillable = ['date', 'plasmapheresis'];

    protected function casts(): array
    {
        return ['date' => 'date', 'plasmapheresis' => 'boolean'];
    }

    /** @return array<string, true> 'Y-m-d' => true for Plasmapherese days in the period */
    public static function plasmapheresisDays(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return self::where('plasmapheresis', true)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()
            ->mapWithKeys(fn (self $f) => [$f->date->toDateString() => true])->all();
    }

    /** Staff SLK needs on a Plasmapherese day (config dialyse.plasmapheresis_slk_staff, default 3). */
    public static function plasmapheresisStaff(): int
    {
        return (int) config('dialyse.plasmapheresis_slk_staff', 3);
    }
}
