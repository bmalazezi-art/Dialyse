<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** New account: choose a password from the invitation link, then go straight into the app. */
class InvitationController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $user = User::where('email', $request->query('email'))->first();
        if ($user?->locale) {
            app()->setLocale($user->locale);
        }

        return Inertia::render('auth/accept-invitation', [
            'token' => $token,
            'email' => (string) $request->query('email'),
            'name' => $user?->name,
            'translations' => json_decode((string) @file_get_contents(lang_path(app()->getLocale().'.json')), true) ?: [],
            'locale' => app()->getLocale(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $activated = null;
        $status = Password::broker('invites')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request, &$activated) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                    'activated_at' => now(),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();
                event(new PasswordReset($user));
                $activated = $user;
            },
        );

        if ($status !== Password::PasswordReset || ! $activated) {
            throw ValidationException::withMessages(['email' => [__('errors.invite_invalid')]]);
        }

        Auth::login($activated);
        $request->session()->regenerate();

        return to_route('dashboard');
    }
}
