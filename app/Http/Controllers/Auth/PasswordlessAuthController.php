<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Station;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use App\Models\AccessInvite;

class PasswordlessAuthController extends Controller
{
    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function authenticateByEmail(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);
        $email = Str::lower(trim($validated['email']));

        if (!empty($validated['password'])) {
            if (Auth::guard('station')->attempt(['email' => $email, 'password' => $validated['password']])) {
                $station = Auth::guard('station')->user();
                if (!in_array($station->role, ['admin', 'superadmin'], true)) {
                    Auth::guard('station')->logout();
                    return back()->withErrors(['email' => 'Only an administrator can use password sign-in.'])->onlyInput('email');
                }
                $request->session()->regenerate();
                $request->session()->put('login_expires_at', now()->addHours(5));
                Auth::shouldUse('station');
                return redirect()->route('admin.dashboard');
            }

            return back()->withErrors(['email' => 'The email or password is incorrect.'])->onlyInput('email');
        }

        $user = User::where('email', $email)->first();
        if ($user && $user->is_active && !$user->revoked_at && $user->email_verified_at && $user->access_expires_at && now()->lt($user->access_expires_at)) {
            $code = Str::random(64);
            $expiresAt = now()->addMinutes(15);
            $inviteUrl = route('invite.redeem', ['code' => $code]);
            $invite = AccessInvite::create([
                'token_hash' => AccessInvite::hashCode($code),
                'label' => $user->name,
                'station_id' => $user->current_station_id,
                'role' => 'operator',
                'max_uses' => 1,
                'uses_count' => 0,
                'expires_at' => $expiresAt,
                'user_id' => $user->id,
                'invite_url' => $inviteUrl,
                'purpose' => 'login',
            ]);
            $user->forceFill(['access_invite_id' => $invite->id, 'access_link' => $inviteUrl])->save();

            Mail::raw("Hello {$user->name},\n\nUse this one-time link to sign in to the PickUp Hub PWA. It expires in 15 minutes and your login session lasts five hours.\n\n{$inviteUrl}\n\nIf you did not request this link, you can ignore this email.", function ($message) use ($user) {
                $message->to($user->email)->subject('Your PickUp Hub login link');
            });
        }

        return back()->with('success', 'If this email belongs to an active account, a login link has been sent.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->with('success', 'You have been successfully signed out.');
    }
}
