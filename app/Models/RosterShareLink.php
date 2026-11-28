<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Secret link for the staff: published plans read-only, without logging in. Only one is valid at a time. */
class RosterShareLink extends Model
{
    protected $fillable = ['token', 'created_by'];

    public static function renew(?int $userId): self
    {
        static::query()->delete();

        return static::create(['token' => Str::random(40), 'created_by' => $userId]);
    }
}
