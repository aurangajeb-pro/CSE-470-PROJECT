<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AccountController extends Controller
{
    public function profile(Request $request): View
    {
        return view('auth.profile', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:200'],
            'business_name' => ['nullable', 'string', 'max:200'],
        ]);
        if ($request->user()->isBusinessVerified()) {
            unset($data['business_name']);
        }
        $request->user()->update($data);

        return back()->with('success', 'Profile updated. Existing order documents keep their original details.');
    }

    public function changePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ]);
        $request->user()->update(['password' => $data['password']]);
        Auth::logoutOtherDevices($data['password']);
        $request->session()->regenerate();

        return back()->with('success', 'Password updated. Other sessions must sign in again.');
    }

    public function forgot(): View
    {
        return view('auth.recovery');
    }

    public function sendReset(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            return back()->withErrors(['email' => 'Password recovery email is unavailable. Contact an administrator.']);
        }

        try {
            Password::sendResetLink(['email' => strtolower($data['email'])]);
        } catch (TransportExceptionInterface) {
            Log::warning('Password recovery SMTP transport failed.');
        }

        return back()->with('success', 'If the account exists, a password reset link will be sent.');
    }

    public function resetForm(Request $request, string $token): View
    {
        return view('auth.recovery', ['token' => $token, 'email' => $request->string('email')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        $data['email'] = strtolower($data['email']);
        $status = Password::reset($data, fn ($user, $password) => $user->update(['password' => $password]));

        return $status === Password::PasswordReset
            ? redirect()->route('login')->with('success', 'Password reset. Sign in with your new password.')
            : back()->withErrors(['email' => 'The reset link is invalid or expired. Request a new link.']);
    }
}
