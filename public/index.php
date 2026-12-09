<?php
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

// Core
require __DIR__ . '/../core/Database.php';
require __DIR__ . '/../core/Model.php';
require __DIR__ . '/../core/Response.php';
require __DIR__ . '/../core/Auth.php';
require __DIR__ . '/../core/Crypto.php';
require __DIR__ . '/../core/Totp.php';

// Models
require __DIR__ . '/../models/Branch.php';
require __DIR__ . '/../models/NicData.php';
require __DIR__ . '/../models/Event.php';
require __DIR__ . '/../models/EventData.php';
require __DIR__ . '/../models/BranchUser.php';

// Controllers
require __DIR__ . '/../controllers/AuthController.php';
require __DIR__ . '/../controllers/BranchController.php';
require __DIR__ . '/../controllers/EventController.php';
require __DIR__ . '/../controllers/EventDataController.php';

set_exception_handler(function (Throwable $e) {
    error_log($e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    Response::error('Server error', 500);
});

$method = $_SERVER['REQUEST_METHOD'];
$path   = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/') ?: '/';

$routes = [
    // ----- Auth / 2FA -----
    ['POST', '#^/api/login$#',                    fn() => (new AuthController())->login()],
    ['POST', '#^/api/login/verify-2fa$#',         fn() => (new AuthController())->verify2fa()],
    ['POST', '#^/api/logout$#',                   fn() => (new AuthController())->logout()],
    ['GET',  '#^/api/me$#',                       fn() => (new AuthController())->me()],
    ['POST', '#^/api/2fa/setup$#',                fn() => (new AuthController())->setup2fa()],
    ['POST', '#^/api/2fa/confirm$#',              fn() => (new AuthController())->confirm2fa()],
    ['POST', '#^/api/2fa/disable$#',              fn() => (new AuthController())->disable2fa()],
    ['POST', '#^/api/2fa/backup-codes/regenerate$#',
        fn() => (new AuthController())->regenerateBackupCodes()],

    // ----- Branches -----
    ['GET',    '#^/api/branches$#',        fn() => (new BranchController())->index()],
    ['GET',    '#^/api/branches/(\d+)$#',  fn($id) => (new BranchController())->show((int)$id)],
    ['POST',   '#^/api/branches$#',        fn() => (new BranchController())->store()],
    ['PUT',    '#^/api/branches/(\d+)$#',  fn($id) => (new BranchController())->update((int)$id)],
    ['DELETE', '#^/api/branches/(\d+)$#',  fn($id) => (new BranchController())->destroy((int)$id)],

    // ----- Events -----
    ['GET',    '#^/api/events$#',         fn() => (new EventController())->index()],
    ['GET',    '#^/api/events/(\d+)$#',   fn($id) => (new EventController())->show((int)$id)],
    ['POST',   '#^/api/events$#',         fn() => (new EventController())->store()],
    ['PUT',    '#^/api/events/(\d+)$#',   fn($id) => (new EventController())->update((int)$id)],
    ['DELETE', '#^/api/events/(\d+)$#',   fn($id) => (new EventController())->destroy((int)$id)],

    // ----- Participants / EventData -----
    ['GET',    '#^/api/events/(\d+)/participants$#',
        fn($id) => (new EventDataController())->indexByEvent((int)$id)],
    ['POST',   '#^/api/events/(\d+)/participants$#',
        fn($id) => (new EventDataController())->store((int)$id)],
    ['GET',    '#^/api/customers/([^/]+)/events$#',
        fn($nic) => (new EventDataController())->indexByCustomer(urldecode($nic))],
    ['PUT',    '#^/api/participants/(\d+)$#',
        fn($id) => (new EventDataController())->update((int)$id)],
    ['DELETE', '#^/api/participants/(\d+)$#',
        fn($id) => (new EventDataController())->destroy((int)$id)],
    ['POST',   '#^/api/participants/(\d+)/restore$#',
        fn($id) => (new EventDataController())->restore((int)$id)],
];

foreach ($routes as [$m, $re, $cb]) {
    if ($m === $method && preg_match($re, $path, $mm)) {
        array_shift($mm);
        $cb(...$mm);
        exit;
    }
}

Response::error('Not found', 404);
