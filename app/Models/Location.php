<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    protected $fillable = ['code', 'name'];

    public function staffingRules(): HasMany
    {
        return $this->hasMany(StaffingRule::class);
    }
}
