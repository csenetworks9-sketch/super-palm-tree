<?php
/**
 * Database settings.
 * Override any value with an environment variable (DB_HOST, DB_PORT, DB_NAME,
 * DB_USER, DB_PASS) or by creating config/database.local.php, which returns an
 * array with the same keys and is ignored by git. Do not commit real passwords.
 */
$config = [
    'host'     => getenv('DB_HOST') ?: '127.0.0.1',
    'port'     => (int) (getenv('DB_PORT') ?: 3306),
    'database' => getenv('DB_NAME') ?: 'your_db',
    'username' => getenv('DB_USER') ?: 'your_user',
    'password' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'your_pass',
    'charset'  => 'utf8mb4',
];

$local = __DIR__ . '/database.local.php';
if (is_file($local)) {
    $config = array_replace($config, require $local);
}

return $config;
