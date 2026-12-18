<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TwoFactorAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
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
     * Do the email + password step, leaving the user pending at the 2FA challenge.
     */
    private function submitPasswordStep(User $user): void
    {
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/two-factor-challenge');

        $this->assertGuest();
    }

    public function test_enabling_two_factor_without_recent_password_confirmation_redirects_and_creates_no_secret(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/profile')
            ->post('/profile/two-factor')
            ->assertRedirect('/confirm-password');

        $this->assertNull($user->fresh()->two_factor_secret);

        // A confirmation older than the 15-minute window is not enough either.
        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => now()->subMinutes(16)->getTimestamp()])
            ->from('/profile')
            ->post('/profile/two-factor')
            ->assertRedirect('/confirm-password');

        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_enabling_two_factor_works_after_a_recent_password_confirmation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])
            ->post('/profile/two-factor')
            ->assertRedirect(route('profile.edit').'#two-factor');

        $this->assertNotNull($user->fresh()->two_factor_secret);
    }

    public function test_regenerating_recovery_codes_requires_the_current_password(): void
    {
        $user = User::factory()->create();
        $this->enableTwoFactorFor($user);
        $hashesBefore = $user->fresh()->two_factor_recovery_codes;

        $this->actingAs($user)
            ->post('/profile/two-factor/recovery-codes', ['password' => 'wrong-password'])
            ->assertSessionHasErrorsIn('twoFactorRecoveryCodes', 'password');

        $this->actingAs($user)
            ->post('/profile/two-factor/recovery-codes', [])
            ->assertSessionHasErrorsIn('twoFactorRecoveryCodes', 'password');

        $this->assertSame($hashesBefore, $user->fresh()->two_factor_recovery_codes);
    }

    public function test_regenerating_recovery_codes_invalidates_the_old_codes(): void
    {
        $user = User::factory()->create();
        $oldCodes = $this->enableTwoFactorFor($user);

        $this->actingAs($user)
            ->post('/profile/two-factor/recovery-codes', ['password' => 'password'])
            ->assertSessionHasNoErrors();

        $newCodes = session('two_factor_recovery_codes');
        $this->assertCount(8, $newCodes);
        $this->assertSame([], array_intersect($oldCodes, $newCodes));

        auth()->logout();
        $this->flushSession();

        // Every old code is now rejected at the login challenge...
        $this->submitPasswordStep($user);

        foreach ($oldCodes as $oldCode) {
            $this->post('/two-factor-challenge', ['recovery_code' => $oldCode])
                ->assertSessionHasErrors('recovery_code');
            $this->assertGuest();

            // Stay under the challenge rate limit; it is tested separately.
            $this->app['cache']->store()->flush();
        }

        // ...and a new one works.
        $this->post('/two-factor-challenge', ['recovery_code' => $newCodes[0]])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_sixth_two_factor_challenge_attempt_within_a_minute_returns_429(): void
    {
        $user = User::factory()->create();
        $this->enableTwoFactorFor($user);
        $this->submitPasswordStep($user);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/two-factor-challenge', ['code' => '000000'])
                ->assertSessionHasErrors('code');
        }

        // Even a correct code is refused once the limit is reached.
        $validCode = (new Google2FA)->getCurrentOtp($user->fresh()->two_factor_secret);

        $this->post('/two-factor-challenge', ['code' => $validCode])
            ->assertStatus(429);

        $this->assertGuest();
    }
}
