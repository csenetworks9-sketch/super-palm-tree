<?php
declare(strict_types=1);
/**
 * Create a staff or admin account (and its branch, if needed) from the command line.
 *
 *   php bin/create-user.php --email=admin@example.com --name="Site Admin" \
 *       --role=admin --branch-code=HQ --branch-name="Head Office"
 *
 * The password is asked for interactively (not shown). For scripts you can set the
 * NEW_USER_PASSWORD environment variable instead. Refuses to run from a web server.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../core/Database.php';
require __DIR__ . '/../core/Model.php';
require __DIR__ . '/../models/Branch.php';
require __DIR__ . '/../models/BranchUser.php';

$opt = getopt('', ['email:', 'name:', 'role::', 'branch-code:', 'branch-name::', 'phone::']);
foreach (['email', 'name', 'branch-code'] as $req) {
    if (empty($opt[$req])) {
        fwrite(STDERR, "Missing --{$req}\nUsage: php bin/create-user.php --email=… --name=… [--role=admin|staff] --branch-code=… [--branch-name=…]\n");
        exit(1);
    }
}
$role = $opt['role'] ?? 'staff';
if (!in_array($role, ['admin', 'staff'], true)) { fwrite(STDERR, "--role must be admin or staff\n"); exit(1); }
if (!filter_var($opt['email'], FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "Invalid email address\n"); exit(1); }

$password = getenv('NEW_USER_PASSWORD') ?: '';
if ($password === '') {
    fwrite(STDOUT, 'Password (min 10 characters): ');
    $tty = stripos(PHP_OS_FAMILY, 'Windows') === false;
    if ($tty) shell_exec('stty -echo 2>/dev/null');
    $password = rtrim((string) fgets(STDIN), "\r\n");
    if ($tty) { shell_exec('stty echo 2>/dev/null'); fwrite(STDOUT, "\n"); }
}
if (strlen($password) < 10) { fwrite(STDERR, "Password must be at least 10 characters\n"); exit(1); }

$branches = new Branch();
$users    = new BranchUser();

if ($users->findByEmail($opt['email'])) { fwrite(STDERR, "A user with that email already exists\n"); exit(1); }

$branch = $branches->findByCode($opt['branch-code']);
if (!$branch) {
    $branchId = $branches->create([
        'code'   => $opt['branch-code'],
        'name'   => $opt['branch-name'] ?? $opt['branch-code'],
        'status' => 'active',
    ]);
    echo "Created branch {$opt['branch-code']} (id {$branchId})\n";
} else {
    $branchId = (int) $branch['id'];
}

$id = $users->createUser([
    'branch_id' => $branchId,
    'name'      => $opt['name'],
    'email'     => $opt['email'],
    'phone'     => $opt['phone'] ?? null,
    'role'      => $role,
    'status'    => 'active',
    'password'  => $password,
]);
echo "Created {$role} user #{$id} ({$opt['email']}). They can enable 2FA after logging in.\n";
