<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * TOTP (RFC 6238) second factor, implemented without third-party code so every line can be
 * explained and tested against the RFC's published vectors.
 *
 * - 160-bit random secret, base32 encoded (compatible with Google Authenticator, Authy, 1Password).
 * - 6 digits, 30-second step, HMAC-SHA1 (the authenticator-app standard).
 * - verify() accepts +/- 1 step for clock drift and allows each time step to be used only once
 *   per user, so an intercepted code cannot be replayed.
 */
class TotpService
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public function code(string $secret, ?int $timestamp = null, int $digits = 6, int $period = 30): string
    {
        return $this->hotp($secret, intdiv($timestamp ?? time(), $period), $digits);
    }

    /** True at most once per time step per user. */
    public function verify(int $userId, string $secret, string $code, int $window = 1): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $current = intdiv(time(), 30);
        $matchedStep = null;

        // Check every step in the window (no early exit) so timing does not reveal which one matched.
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals($this->hotp($secret, $current + $i, 6), $code)) {
                $matchedStep = $current + $i;
            }
        }

        if ($matchedStep === null) {
            return false;
        }

        return Cache::add("mfa:used:{$userId}:{$matchedStep}", 1, 120);
    }

    public function otpauthUri(string $account, string $secret, string $issuer): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s&algorithm=SHA1&digits=6&period=30',
            rawurlencode($issuer),
            rawurlencode($account),
            $secret,
            rawurlencode($issuer)
        );
    }

    private function hotp(string $secret, int $counter, int $digits): string
    {
        $hash = hash_hmac('sha1', pack('J', $counter), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;

        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($value % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function base32Decode(string $encoded): string
    {
        $encoded = strtoupper(preg_replace('/[\s=]/', '', $encoded) ?? '');

        $bits = '';
        foreach (str_split($encoded) as $char) {
            $pos = strpos(self::ALPHABET, $char);
            if ($pos === false) {
                continue;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $bytes .= chr(bindec($byte));
            }
        }

        return $bytes;
    }
}
