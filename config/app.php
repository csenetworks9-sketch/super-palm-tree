<?php
/**
 * Application settings.
 * Override with environment variables (APP_KEY, TOTP_ISSUER) or by creating
 * config/app.local.php (ignored by git) that returns an array with the same keys.
 *
 * Generate the key with:  php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
 * Keep it secret and never change it afterwards, or stored 2FA secrets become unreadable.
 */
$config = [
    // 32-byte base64-encoded key
    'app_key'        => getenv('APP_KEY') ?: 'REPLACE_WITH_BASE64_KEY_FROM_COMMAND_ABOVE',
    'totp_issuer'    => getenv('TOTP_ISSUER') ?: 'NIC Event Tracker',
    'totp_period'    => 30,
    'totp_digits'    => 6,
    'totp_window'    => 1,       // ±1 step tolerance (30s each side)
    'backup_code_count' => 10,
];

$local = __DIR__ . '/app.local.php';
if (is_file($local)) {
    $config = array_replace($config, require $local);
}

return $config;
