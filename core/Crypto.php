<?php
class Crypto
{
    private static ?string $key = null;

    private static function key(): string
    {
        if (self::$key === null) {
            $cfg = require __DIR__ . '/../config/app.php';
            $raw = base64_decode($cfg['app_key'], true);
            if ($raw === false || strlen($raw) !== 32) {
                throw new RuntimeException('app_key must be 32 bytes, base64-encoded');
            }
            self::$key = $raw;
        }
        return self::$key;
    }

    public static function encrypt(string $plain): string
    {
        $iv  = random_bytes(12);
        $tag = '';
        $ct  = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($ct === false) throw new RuntimeException('Encrypt failed');
        return base64_encode($iv . $tag . $ct);
    }

    public static function decrypt(string $encoded): ?string
    {
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 28) return null;
        $iv  = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ct  = substr($raw, 28);
        $pt  = openssl_decrypt($ct, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return $pt === false ? null : $pt;
    }
}
