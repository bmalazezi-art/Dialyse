<?php

namespace App\Enums;

enum ShiftGroup: string
{
    case Early = 'early';
    case Late = 'late';
    case Off = 'off';
    case Absence = 'absence';
    case Training = 'training';
    case Office = 'office';

    /** Groups that count towards daily staffing coverage. */
    public function isCoverage(): bool
    {
        return in_array($this, [self::Early, self::Late], true);
    }
}
