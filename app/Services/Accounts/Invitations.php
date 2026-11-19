<?php

namespace App\Services\Accounts;

use App\Models\User;
use App\Notifications\InviteUser;
use Illuminate\Support\Facades\Password;

class Invitations
{
    /** Creates a 7-day token and emails it in the person's language. */
    public function send(User $user): void
    {
        $token = Password::broker('invites')->createToken($user);
        $user->notify((new InviteUser($token))->locale($user->locale ?? config('app.locale')));
        $user->forceFill(['invited_at' => now()])->save();
    }
}
