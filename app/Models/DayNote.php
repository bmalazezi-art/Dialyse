<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Note for one day in the roster header ("Techniker Saal 2", "Teamsitzung 14:00"). */
class DayNote extends Model
{
    protected $fillable = ['date', 'text', 'updated_by'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
