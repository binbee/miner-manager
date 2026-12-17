<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP two-factor authentication: secrets, QR codes, single-use code checks and recovery codes.
 */
class TwoFactorAuthentication
{
    /**
     * Accept codes from one 30-second step either side of now, for clock drift.
     */
    private const WINDOW = 1;

    private const RECOVERY_CODE_COUNT = 8;

    /**
     * Recovery codes are 16 characters from this base32 alphabet: 80 bits of randomness.
     */
    private const RECOVERY_CODE_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const RECOVERY_CODE_LENGTH = 16;

    public function __construct(private Google2FA $google2fa) {}

    /**
     * Generate a new random base32 TOTP secret (160 bits).
     */
    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /**
     * Render the otpauth:// QR code as an inline SVG string. Generated locally: the secret
     * never goes to an external QR service.
     */
    public function qrCodeSvg(User $user, string $secret): string
    {
        $otpauthUrl = $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $secret);

        $writer = new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd));

        // Drop the XML declaration so the SVG can be embedded directly in HTML.
        return trim(preg_replace('/^<\?xml[^>]*\?>/', '', $writer->writeString($otpauthUrl)));
    }

    /**
     * Verify a 6-digit code and consume its time step so the same code can never be used twice.
     *
     * The user row is locked for the check-and-update, so two concurrent requests with the
     * same code cannot both succeed.
     */
    public function verifyAndConsumeCode(User $user, string $code): bool
    {
        if (preg_match('/^[0-9]{6}$/D', $code) !== 1) {
            return false;
        }

        return DB::transaction(function () use ($user, $code): bool {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if ($lockedUser === null || $lockedUser->two_factor_secret === null) {
                return false;
            }

            // verifyKeyNewer() only accepts a time step later than the last one we accepted,
            // which rejects replays. It must get an integer: with null it returns true instead
            // of the matched time step. 0 means "never used".
            $acceptedTimeStep = $this->google2fa->verifyKeyNewer(
                $lockedUser->two_factor_secret,
                $code,
                $lockedUser->two_factor_last_used_at ?? 0,
                self::WINDOW,
            );

            if (! is_int($acceptedTimeStep)) {
                return false;
            }

            $lockedUser->forceFill(['two_factor_last_used_at' => $acceptedTimeStep])->save();
            $user->forceFill(['two_factor_last_used_at' => $acceptedTimeStep])->syncOriginalAttribute('two_factor_last_used_at');

            return true;
        });
    }

    /**
     * Generate fresh plain-text recovery codes (formatted XXXX-XXXX-XXXX-XXXX).
     *
     * @return list<string>
     */
    public function generateRecoveryCodes(): array
    {
        $codes = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $characters = '';

            for ($j = 0; $j < self::RECOVERY_CODE_LENGTH; $j++) {
                $characters .= self::RECOVERY_CODE_ALPHABET[random_int(0, strlen(self::RECOVERY_CODE_ALPHABET) - 1)];
            }

            $codes[] = implode('-', str_split($characters, 4));
        }

        return $codes;
    }

    /**
     * Hash recovery codes for storage. SHA-256 is enough here because each code is 80 random
     * bits, far too many to brute-force; slow password hashing is for low-entropy secrets.
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    public function hashRecoveryCodes(array $codes): array
    {
        return array_map(fn (string $code): string => $this->hashRecoveryCode($code), $codes);
    }

    /**
     * Use up a recovery code: if it matches an unused one, remove it and return true.
     */
    public function consumeRecoveryCode(User $user, string $code): bool
    {
        $normalizedCode = $this->normalizeRecoveryCode($code);

        if (strlen($normalizedCode) !== self::RECOVERY_CODE_LENGTH) {
            return false;
        }

        $submittedHash = $this->hashRecoveryCode($normalizedCode);

        return DB::transaction(function () use ($user, $submittedHash): bool {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $storedHashes = $lockedUser?->two_factor_recovery_codes ?? [];

            $matchedIndex = null;

            // Compare against every stored hash in constant time; don't stop at the first match.
            foreach ($storedHashes as $index => $storedHash) {
                if (is_string($storedHash) && hash_equals($storedHash, $submittedHash)) {
                    $matchedIndex = $index;
                }
            }

            if ($matchedIndex === null) {
                return false;
            }

            unset($storedHashes[$matchedIndex]);
            $remainingHashes = array_values($storedHashes);

            $lockedUser->forceFill(['two_factor_recovery_codes' => $remainingHashes])->save();
            $user->forceFill(['two_factor_recovery_codes' => $remainingHashes])->syncOriginalAttribute('two_factor_recovery_codes');

            return true;
        });
    }

    private function hashRecoveryCode(string $code): string
    {
        return hash('sha256', $this->normalizeRecoveryCode($code));
    }

    /**
     * Accept codes typed in lower case or with spaces/dashes in any position.
     */
    private function normalizeRecoveryCode(string $code): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $code));
    }
}
