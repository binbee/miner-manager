<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Validates a mining pool URL such as stratum+tcp://pool.example.com:3333.
 *
 * Accepts only the stratum+tcp:// and stratum+ssl:// schemes, followed by a
 * hostname or IPv4 address and a port (1-65535), with nothing else around
 * them: no spaces, credentials, paths or query strings. Max 255 characters.
 */
class StratumPoolUrl implements ValidationRule
{
    public const MAX_LENGTH = 255;

    /**
     * Scheme, then a hostname made of DNS labels (which also matches IPv4), then a port.
     * The D modifier stops "$" from matching before a trailing newline.
     */
    private const PATTERN = '/^stratum\+(?:tcp|ssl):\/\/'
        .'(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*'
        .':(?<port>[0-9]{1,5})$/D';

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || strlen($value) > self::MAX_LENGTH) {
            $fail('The :attribute must be a stratum URL of at most '.self::MAX_LENGTH.' characters.');

            return;
        }

        if (preg_match(self::PATTERN, $value, $matches) !== 1) {
            $fail('The :attribute must look like stratum+tcp://host:port or stratum+ssl://host:port, with no spaces.');

            return;
        }

        $port = (int) $matches['port'];

        if ($port < 1 || $port > 65535) {
            $fail('The :attribute port must be between 1 and 65535.');
        }
    }
}
