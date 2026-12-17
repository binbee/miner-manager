<?php

namespace App\Http\Controllers;

use App\Services\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;

/**
 * Turning 2FA on and off from the profile page. The 2FA columns are not mass-assignable,
 * so they are only ever set here with forceFill().
 */
class TwoFactorController extends Controller
{
    /**
     * Start setup: create a new secret. 2FA is not active until the user confirms a code.
     */
    public function enable(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return $this->backToProfile()->with('status', 'two-factor-already-enabled');
        }

        $user->forceFill([
            'two_factor_secret' => $twoFactor->generateSecret(),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_at' => null,
        ])->save();

        return $this->backToProfile();
    }

    /**
     * Activate 2FA once the user enters a valid code from their authenticator app.
     */
    public function confirm(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $request->validateWithBag('twoFactorConfirm', [
            'code' => ['required', 'string', 'max:16'],
        ]);

        $user = $request->user();

        if ($user->two_factor_secret === null || $user->hasEnabledTwoFactorAuthentication()) {
            return $this->backToProfile();
        }

        if (! $twoFactor->verifyAndConsumeCode($user, (string) $request->input('code'))) {
            throw ValidationException::withMessages([
                'code' => 'That code is invalid. Check your authenticator app and try again.',
            ])->errorBag('twoFactorConfirm');
        }

        $recoveryCodes = $twoFactor->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $twoFactor->hashRecoveryCodes($recoveryCodes),
        ])->save();

        // Flashed, so the plain codes are shown on the next page only and never again.
        return $this->backToProfile()
            ->with('status', 'two-factor-confirmed')
            ->with('two_factor_recovery_codes', $recoveryCodes);
    }

    /**
     * Turn 2FA off (or cancel an unfinished setup). Requires the current password.
     */
    public function disable(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactorDisable', [
            'password' => ['required', 'current_password'],
        ]);

        $request->user()->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_at' => null,
        ])->save();

        return $this->backToProfile()->with('status', 'two-factor-disabled');
    }

    /**
     * Replace all recovery codes with 8 new ones. Requires the current password.
     * The old codes stop working immediately; the new ones are shown once.
     */
    public function regenerateRecoveryCodes(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $request->validateWithBag('twoFactorRecoveryCodes', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return $this->backToProfile();
        }

        $recoveryCodes = $twoFactor->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => $twoFactor->hashRecoveryCodes($recoveryCodes),
        ])->save();

        return $this->backToProfile()
            ->with('status', 'two-factor-recovery-codes-regenerated')
            ->with('two_factor_recovery_codes', $recoveryCodes);
    }

    private function backToProfile(): RedirectResponse
    {
        return Redirect::to(route('profile.edit').'#two-factor');
    }
}
