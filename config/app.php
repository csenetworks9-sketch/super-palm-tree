<?php
// Generate with: php -r "echo base64_encode(random_bytes(32));"
return [
    // 32-byte base64-encoded key
    'app_key'        => 'REPLACE_WITH_BASE64_KEY_FROM_COMMAND_ABOVE',
    'totp_issuer'    => 'NIC Event Tracker',
    'totp_period'    => 30,
    'totp_digits'    => 6,
    'totp_window'    => 1,       // ±1 step tolerance (30s each side)
    'backup_code_count' => 10,
];
