<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Second login step for users with 2FA. Reachable only while the session holds a
 * "pending 2FA" user id, which AuthenticatedSessionController::store sets after a
 * correct email and password.
 */
class TwoFactorChallengeController extends Controller
{
    /**
     * Session key for the pending state: ['user_id' => int, 'remember' => bool, 'started_at' => int].
     */
    public const SESSION_KEY = 'login.two_factor';

    /**
     * How long after the password step the code may be entered.
     */
    private const PENDING_LIFETIME_SECONDS = 600;

    /**
     * Show the code entry page, or send the visitor back to login if nothing is pending.
     */
    public function create(Request $request): View|RedirectResponse
    {
        if ($this->pendingUser($request) === null) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    /**
     * Check a TOTP or recovery code and only then log the user in.
     */
    public function store(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return redirect()->route('login');
        }

        $validated = $request->validate([
            'code' => ['nullable', 'required_without:recovery_code', 'string', 'max:16'],
            'recovery_code' => ['nullable', 'required_without:code', 'string', 'max:64'],
        ]);

        $usingRecoveryCode = blank($validated['code'] ?? null);

        $passed = $usingRecoveryCode
            ? $twoFactor->consumeRecoveryCode($user, (string) $validated['recovery_code'])
            : $twoFactor->verifyAndConsumeCode($user, (string) $validated['code']);

        if (! $passed) {
            throw ValidationException::withMessages([
                $usingRecoveryCode ? 'recovery_code' : 'code' => $usingRecoveryCode
                    ? 'That recovery code is invalid or has already been used.'
                    : 'That code is invalid or has already been used.',
            ]);
        }

        $remember = (bool) $request->session()->get(self::SESSION_KEY.'.remember', false);

        $request->session()->forget(self::SESSION_KEY);

        Auth::login($user, $remember);

        // New session id now that the user is fully authenticated (prevents session fixation).
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * The user waiting for the 2FA step, or null if there is no valid pending state.
     * An expired or unusable pending state is cleared.
     */
    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (! is_array($pending) || ! isset($pending['user_id'], $pending['started_at'])) {
            return null;
        }

        $expired = now()->getTimestamp() - (int) $pending['started_at'] > self::PENDING_LIFETIME_SECONDS;
        $user = $expired ? null : User::find($pending['user_id']);

        if ($user === null || ! $user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->forget(self::SESSION_KEY);

            return null;
        }

        return $user;
    }
}
