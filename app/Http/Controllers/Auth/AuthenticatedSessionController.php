<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $userAwaitingTwoFactor = $request->authenticate();

        $request->session()->regenerate();

        if ($userAwaitingTwoFactor !== null) {
            // Password was correct but 2FA is on: the user is NOT logged in. Only their id (plus
            // the remember-me choice and a start time, so the state expires) goes in the session.
            $request->session()->put(TwoFactorChallengeController::SESSION_KEY, [
                'user_id' => $userAwaitingTwoFactor->getKey(),
                'remember' => $request->boolean('remember'),
                'started_at' => now()->getTimestamp(),
            ]);

            return redirect()->route('two-factor.challenge');
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
