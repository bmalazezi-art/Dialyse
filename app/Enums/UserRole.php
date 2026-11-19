<?php

namespace App\Enums;

enum UserRole: string
{
    /** Head nurse / secretary: edits roster, approves requests. */
    case Admin = 'admin';
    /** Read-only access to the roster. */
    case Doctor = 'doctor';
    /** Nurses and trainees: own schedule + requests. */
    case Staff = 'staff';
}
