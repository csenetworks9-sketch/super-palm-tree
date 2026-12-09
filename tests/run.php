<?php
declare(strict_types=1);
/**
 * Dependency-free tests for the parts that don't need a database.
 *   php tests/run.php
 */
putenv('APP_KEY=' . base64_encode(random_bytes(32)));

require __DIR__ . '/../core/Database.php';
require __DIR__ . '/../core/Model.php';
require __DIR__ . '/../core/Response.php';
require __DIR__ . '/../core/Router.php';
require __DIR__ . '/../core/Crypto.php';
require __DIR__ . '/../core/Totp.php';
require __DIR__ . '/../models/NicData.php';

$pass = 0; $fail = 0;
function check(string $name, bool $ok, string $detail = ''): void {
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   $name\n"; }
    else     { $fail++; echo "  FAIL $name" . ($detail !== '' ? "  ($detail)" : '') . "\n"; }
}
function section(string $t): void { echo "\n$t\n"; }

// ---------------------------------------------------------------- NIC
section('NIC parsing');
$cases = [
    // [nic, format, gender, dob]
    ['853400937V',   'old', 'male',   '1985-12-05'],
    ['853400937v',   'old', 'male',   '1985-12-05'],   // lower-case input is normalised
    ['867200937V',   'old', 'female', '1986-08-07'],   // 720 - 500 = 220 -> 219 in a non-leap year
    ['880600123V',   'old', 'male',   '1988-02-29'],   // leap year, day 60 = 29 Feb
    ['850590123V',   'old', 'male',   '1985-02-28'],
    ['850610123V',   'old', 'male',   '1985-03-01'],   // non-leap: day 61 is 1 Mar
    ['199034000123', 'new', 'male',   '1990-12-05'],
    ['200083401234', 'new', 'female', '2000-11-29'],   // leap year: 834 - 500 = 334
];

foreach ($cases as [$nic, $fmt, $gender, $dob]) {
    $p = NicData::parseNic($nic);
    check("$nic -> $fmt/$gender/$dob",
        $p && $p['format'] === $fmt && $p['gender'] === $gender && $p['dob'] === $dob,
        $p ? json_encode($p) : 'null');
}
foreach (['850600123V' /* 29 Feb in a non-leap year */, '850000123V', '853670123V', '12345', '', 'ABCDEFGHIV',
          '85340093V', '1990340001234', '8534009371V'] as $bad) {
    check("rejects '$bad'", NicData::parseNic($bad) === null);
}

// ---------------------------------------------------------------- TOTP
section('TOTP');
$hotp = new ReflectionMethod(Totp::class, 'hotp');
// RFC 6238 appendix B: secret "12345678901234567890", T=59s (counter 1), 8 digits, SHA-1
check('RFC 6238 test vector', $hotp->invoke(null, '12345678901234567890', 1, 8) === '94287082');
$secret = Totp::generateSecret(20);
check('secret is 32 base32 chars', (bool) preg_match('/^[A-Z2-7]{32}$/', $secret));
check('base32 round trip', Totp::base32Decode(Totp::base32Encode("hello\x00\xff")) === "hello\x00\xff");
$now = $hotp->invoke(null, Totp::base32Decode($secret), Totp::currentStep(), 6);
check('accepts current code', Totp::verify($secret, $now));
check('rejects wrong code',   !Totp::verify($secret, $now === '000000' ? '000001' : '000000'));
check('rejects bad length',   !Totp::verify($secret, '12345'));
check('provisioning uri', str_starts_with(Totp::provisioningUri($secret, 'a@b.lk', 'My App'), 'otpauth://totp/My%20App:a%40b.lk?secret='));

// ---------------------------------------------------------------- Crypto
section('Crypto');
$enc = Crypto::encrypt($secret);
check('round trip', Crypto::decrypt($enc) === $secret);
check('random IV (ciphertexts differ)', Crypto::encrypt($secret) !== $enc);
$raw = base64_decode($enc); $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);
check('tampered ciphertext rejected', Crypto::decrypt(base64_encode($raw)) === null);
check('garbage rejected', Crypto::decrypt('not-base64!!') === null);

// ---------------------------------------------------------------- Router
section('Router');
$rp = fn(string $uri, string $script) => Router::resolvePath($uri, $script);
check('root install',            $rp('/events/5?x=1', '/index.php') === '/events/5');
check('document root = /public', $rp('/events', '/index.php') === '/events');
check('sub-folder install',      $rp('/app/events/5', '/app/public/index.php') === '/events/5' || $rp('/app/events/5', '/app/index.php') === '/events/5');
check('root .htaccess -> /public', $rp('/events/5', '/public/index.php') === '/events/5');
check('/api prefix',             $rp('/api/events', '/index.php') === '/events');
check('/index.php prefix',       $rp('/index.php/events', '/index.php') === '/events');
check('empty path',              $rp('/', '/index.php') === '/');

function route(string $method, string $path): array {
    $out = shell_exec('php ' . escapeshellarg(__DIR__ . '/router_case.php') . ' ' . escapeshellarg($method) . ' ' . escapeshellarg($path) . ' 2>&1');
    return json_decode((string) $out, true) ?? ['raw' => $out];
}
$r = route('GET', '/events/42');
check('GET /events/42 -> int id', ($r['success'] ?? false) && $r['data'] === ['id' => 42, 'type' => 'integer'], json_encode($r));
$r = route('GET', '/customers/853400937V/events');
check('NIC route param', ($r['data']['nic'] ?? '') === '853400937V', json_encode($r));
$r = route('GET', '/events/7/participants');
check('nested route', ($r['data'] ?? '') === 'participants', json_encode($r));
$r = route('GET', '/events/abc');
check('non-numeric id -> 404', ($r['success'] ?? true) === false && ($r['message'] ?? '') === 'Not found', json_encode($r));
$r = route('DELETE', '/events/42');
check('wrong method -> 405', ($r['message'] ?? '') === 'Method not allowed', json_encode($r));
$r = route('GET', '/nope');
check('unknown path -> 404', ($r['message'] ?? '') === 'Not found', json_encode($r));

// ---------------------------------------------------------------- summary
echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
