<?php
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Generate a random Base32 secret (default 160-bit = 32 chars). */
    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    /** Build the otpauth:// URI used by authenticator apps / QR generators. */
    public static function provisioningUri(string $secret, string $account, string $issuer): string
    {
        $label = rawurlencode($issuer) . ':' . rawurlencode($account);
        $params = http_build_query([
            'secret'    => $secret,
            'issuer'    => $issuer,
            'algorithm' => 'SHA1',
            'digits'    => 6,
            'period'    => 30,
        ], '', '&', PHP_QUERY_RFC3986);
        return "otpauth://totp/{$label}?{$params}";
    }

    /** Verify a user-supplied 6-digit code against the secret. */
    public static function verify(string $secret, string $code, int $window = 1, int $period = 30, int $digits = 6): bool
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== $digits) return false;

        $key  = self::base32Decode($secret);
        $now  = time();
        $step = intdiv($now, $period);

        for ($i = -$window; $i <= $window; $i++) {
            $calc = self::hotp($key, $step + $i, $digits);
            if (hash_equals($calc, $code)) {
                return true;
            }
        }
        return false;
    }

    /** Return the time-step of the current window (used for replay protection). */
    public static function currentStep(int $period = 30): int
    {
        return intdiv(time(), $period);
    }

    // ---------- internals ----------

    private static function hotp(string $key, int $counter, int $digits): string
    {
        $binCounter = pack('J', $counter);           // 64-bit big-endian
        $hash       = hash_hmac('sha1', $binCounter, $key, true);
        $offset     = ord($hash[19]) & 0x0F;
        $part       = substr($hash, $offset, 4);
        $value      = unpack('N', $part)[1] & 0x7FFFFFFF;
        return str_pad((string) ($value % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function base32Encode(string $data): string
    {
        $bits = '';
        foreach (str_split($data) as $ch) {
            $bits .= str_pad(decbin(ord($ch)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $out  .= self::ALPHABET[bindec($chunk)];
        }
        return $out;
    }

    public static function base32Decode(string $b32): string
    {
        $b32  = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $b32));
        $bits = '';
        foreach (str_split($b32) as $ch) {
            $pos = strpos(self::ALPHABET, $ch);
            if ($pos === false) continue;
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) $out .= chr(bindec($byte));
        }
        return $out;
    }
}
