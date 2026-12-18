<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Models\User;
use App\Services\TwoFactorAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorLoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Put a user straight into the "2FA enabled" state and return their plain recovery codes.
     *
     * @return list<string>
     */
    private function enableTwoFactorFor(User $user): array
    {
        $twoFactor = app(TwoFactorAuthentication::class);
        $recoveryCodes = $twoFactor->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => $twoFactor->generateSecret(),
            'two_factor_recovery_codes' => $twoFactor->hashRecoveryCodes($recoveryCodes),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $recoveryCodes;
    }

    /**
     * The code an authenticator app would show right now.
     */
    private function currentCodeFor(User $user): string
    {
        return (new Google2FA)->getCurrentOtp($user->fresh()->two_factor_secret);
    }

    /**
     * Email + password step for a 2FA user: they must end up pending, not logged in.
     */
    private function submitPasswordStep(User $user): void
    {
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/two-factor-challenge');

        $this->assertGuest();
    }

    private function logOutAndForgetSession(): void
    {
        auth()->logout();
        $this->flushSession();
    }

    public function test_correct_password_does_not_authenticate_a_two_factor_user(): void
    {
        $user = User::factory()->create();
        $this->enableTwoFactorFor($user);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/two-factor-challenge');

        $this->assertGuest();
        $this->assertSame($user->id, session(TwoFactorChallengeController::SESSION_KEY.'.user_id'));
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_challenge_redirects_to_login_without_pending_state_and_ignores_posted_codes(): void
    {
        $user = User::factory()->create();
        $this->enableTwoFactorFor($user);

        $this->get('/two-factor-challenge')->assertRedirect('/login');

        $this->post('/two-factor-challenge', ['code' => $this->currentCodeFor($user)])
            ->assertRedirect('/login');

        $this->assertGuest();
        // The valid code was not consumed either.
        $this->assertNull($user->fresh()->two_factor_last_used_at);
    }

    public function test_valid_code_logs_the_user_in_and_regenerates_the_session(): void
    {
        $user = User::factory()->create();
        $this->enableTwoFactorFor($user);
        $this->submitPasswordStep($user);

        // The test client does not send the session cookie back by itself, which would give
        // every request a fresh id and make this test meaningless. Send it explicitly.
        $sessionIdBeforeCode = session()->getId();
        $this->withCookie(config('session.cookie'), $sessionIdBeforeCode);

        // Control: a request that does not log in keeps the same session id.
        $validCode = $this->currentCodeFor($user);
        $this->post('/two-factor-challenge', ['code' => $validCode === '000000' ? '111111' : '000000'])
            ->assertSessionHasErrors('code');
        $this->assertSame($sessionIdBeforeCode, session()->getId());

        $this->post('/two-factor-challenge', ['code' => $validCode])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($sessionIdBeforeCode, session()->getId());
        $this->assertNull(session(TwoFactorChallengeController::SESSION_KEY));
    }

    public function test_wrong_code_is_rejected_and_the_user_stays_logged_out(): void
    {
        $user = User::factory()->create();
        $this->enableTwoFactorFor($user);
        $this->submitPasswordStep($user);

        $validCode = $this->currentCodeFor($user);
        $wrongCode = $validCode === '000000' ? '111111' : '000000';

        $this->post('/two-factor-challenge', ['code' => $wrongCode])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_reused_code_from_the_same_time_window_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->enableTwoFactorFor($user);

        $this->submitPasswordStep($user);
        $code = $this->currentCodeFor($user);
        $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        $this->logOutAndForgetSession();

        $this->submitPasswordStep($user);
        $this->post('/two-factor-challenge', ['code' => $code])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_recovery_code_works_once_and_fails_the_second_time(): void
    {
        $user = User::factory()->create();
        $recoveryCodes = $this->enableTwoFactorFor($user);

        $this->submitPasswordStep($user);
        $this->post('/two-factor-challenge', ['recovery_code' => $recoveryCodes[0]])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertCount(7, $user->fresh()->two_factor_recovery_codes);

        $this->logOutAndForgetSession();

        $this->submitPasswordStep($user);
        $this->post('/two-factor-challenge', ['recovery_code' => $recoveryCodes[0]])
            ->assertSessionHasErrors('recovery_code');

        $this->assertGuest();
        $this->assertCount(7, $user->fresh()->two_factor_recovery_codes);
    }

    public function test_disabling_two_factor_requires_the_current_password(): void
    {
        $user = User::factory()->create();
        $this->enableTwoFactorFor($user);

        $this->actingAs($user)
            ->delete('/profile/two-factor', ['password' => 'wrong-password'])
            ->assertSessionHasErrorsIn('twoFactorDisable', 'password');
        $this->assertTrue($user->fresh()->hasEnabledTwoFactorAuthentication());

        $this->actingAs($user)
            ->delete('/profile/two-factor', [])
            ->assertSessionHasErrorsIn('twoFactorDisable', 'password');
        $this->assertTrue($user->fresh()->hasEnabledTwoFactorAuthentication());

        $this->actingAs($user)
            ->delete('/profile/two-factor', ['password' => 'password'])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
    }

    public function test_two_factor_secret_is_encrypted_in_the_database(): void
    {
        $user = User::factory()->create();
        $this->enableTwoFactorFor($user);

        $plainSecret = $user->fresh()->two_factor_secret;
        $rawStoredValue = DB::table('users')->where('id', $user->id)->value('two_factor_secret');

        $this->assertNotSame($plainSecret, $rawStoredValue);
        $this->assertStringNotContainsString($plainSecret, $rawStoredValue);
        $this->assertSame($plainSecret, Crypt::decryptString($rawStoredValue));
    }

    public function test_enabling_needs_a_valid_confirmation_code(): void
    {
        $user = User::factory()->create();
        $recentlyConfirmedPassword = ['auth.password_confirmed_at' => now()->getTimestamp()];

        $this->actingAs($user)->withSession($recentlyConfirmedPassword)->post('/profile/two-factor');
        $this->assertNotNull($user->fresh()->two_factor_secret);

        $validCode = $this->currentCodeFor($user);
        $wrongCode = $validCode === '000000' ? '111111' : '000000';

        $this->actingAs($user)->withSession($recentlyConfirmedPassword)
            ->post('/profile/two-factor/confirm', ['code' => $wrongCode])
            ->assertSessionHasErrorsIn('twoFactorConfirm', 'code');

        $this->assertFalse($user->fresh()->hasEnabledTwoFactorAuthentication());

        // 2FA is still off, so login does not ask for a code.
        $this->logOutAndForgetSession();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        $this->actingAs($user)->withSession($recentlyConfirmedPassword)
            ->post('/profile/two-factor/confirm', ['code' => $validCode])
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->hasEnabledTwoFactorAuthentication());
    }

    public function test_users_without_two_factor_log_in_normally(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertNull(session(TwoFactorChallengeController::SESSION_KEY));
        $this->get('/dashboard')->assertOk();
    }

    public function test_profile_form_cannot_set_two_factor_fields(): void
    {
        $twoFactorFields = [
            'two_factor_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            'two_factor_recovery_codes' => [hash('sha256', 'ATTACKERCODE0000')],
            'two_factor_confirmed_at' => now()->toDateTimeString(),
            'two_factor_last_used_at' => 99999999999,
        ];

        // A user without 2FA cannot switch it on with an attacker-chosen secret.
        $userWithout2fa = User::factory()->create();
        $this->actingAs($userWithout2fa)
            ->patch('/profile', ['name' => 'New Name', 'email' => $userWithout2fa->email] + $twoFactorFields)
            ->assertSessionHasNoErrors();

        $userWithout2fa->refresh();
        $this->assertSame('New Name', $userWithout2fa->name);
        $this->assertNull($userWithout2fa->two_factor_secret);
        $this->assertNull($userWithout2fa->two_factor_recovery_codes);
        $this->assertNull($userWithout2fa->two_factor_confirmed_at);
        $this->assertNull($userWithout2fa->two_factor_last_used_at);

        // A user with 2FA cannot clear or replace their settings with it either.
        $userWith2fa = User::factory()->create();
        $this->enableTwoFactorFor($userWith2fa);
        $before = $userWith2fa->fresh()->only(array_keys($twoFactorFields));

        $this->actingAs($userWith2fa)
            ->patch('/profile', ['name' => 'Other Name', 'email' => $userWith2fa->email] + $twoFactorFields)
            ->assertSessionHasNoErrors();

        $this->assertEquals($before, $userWith2fa->fresh()->only(array_keys($twoFactorFields)));
    }
}
