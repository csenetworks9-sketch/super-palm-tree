<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Composer autoload (only needed for endroid/qr-code; the app still runs without it)
$autoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($autoload)) {
    require $autoload;
}

// Core
require __DIR__ . '/../core/Database.php';
require __DIR__ . '/../core/Model.php';
require __DIR__ . '/../core/Response.php';
require __DIR__ . '/../core/Request.php';
require __DIR__ . '/../core/Router.php';
require __DIR__ . '/../core/Auth.php';
require __DIR__ . '/../core/Crypto.php';
require __DIR__ . '/../core/Totp.php';
require __DIR__ . '/../core/QrCode.php';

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

// Anything uncaught becomes a clean JSON 500 (details go to the server log only)
set_exception_handler(function (Throwable $e): void {
    error_log('[app] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        Response::error('Server error', 500);
    }
});

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

// ---------------------------------------------------------------------
// Routes
// ---------------------------------------------------------------------
$router = new Router();

$router->add('GET', '/', function (): void {
    Response::ok(['service' => 'Event Management API', 'status' => 'running']);
});
$router->add('GET', '/health', function (): void {
    Response::ok(['status' => 'up']);
});

// Authentication & 2FA
$router->add('POST', '/auth/login',                [AuthController::class, 'login']);
$router->add('POST', '/auth/2fa/verify',           [AuthController::class, 'verify2fa']);
$router->add('POST', '/auth/logout',               [AuthController::class, 'logout']);
$router->add('GET',  '/auth/me',                   [AuthController::class, 'me']);
$router->add('POST', '/auth/2fa/setup',            [AuthController::class, 'setup2fa']);
$router->add('POST', '/auth/2fa/confirm',          [AuthController::class, 'confirm2fa']);
$router->add('POST', '/auth/2fa/disable',          [AuthController::class, 'disable2fa']);
$router->add('POST', '/auth/2fa/backup-codes',     [AuthController::class, 'regenerateBackupCodes']);

// Branches
$router->add('GET',    '/branches',                [BranchController::class, 'index']);
$router->add('POST',   '/branches',                [BranchController::class, 'store']);
$router->add('GET',    '/branches/{id}',           [BranchController::class, 'show']);
$router->add('PUT',    '/branches/{id}',           [BranchController::class, 'update']);
$router->add('DELETE', '/branches/{id}',           [BranchController::class, 'destroy']);

// Events
$router->add('GET',    '/events',                  [EventController::class, 'index']);
$router->add('POST',   '/events',                  [EventController::class, 'store']);
$router->add('GET',    '/events/{id}',             [EventController::class, 'show']);
$router->add('PUT',    '/events/{id}',             [EventController::class, 'update']);
$router->add('DELETE', '/events/{id}',             [EventController::class, 'destroy']);

// Participants (event data)
$router->add('GET',    '/events/{id}/participants', [EventDataController::class, 'indexByEvent']);
$router->add('POST',   '/events/{id}/participants', [EventDataController::class, 'store']);
$router->add('PUT',    '/participants/{id}',        [EventDataController::class, 'update']);
$router->add('DELETE', '/participants/{id}',        [EventDataController::class, 'destroy']);
$router->add('POST',   '/participants/{id}/restore', [EventDataController::class, 'restore']);

// A customer's history across events, looked up by NIC
$router->add('GET',    '/customers/{nic}/events',   [EventDataController::class, 'indexByCustomer']);

// ---------------------------------------------------------------------
// Dispatch
// ---------------------------------------------------------------------
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$path = Router::resolvePath($_SERVER['REQUEST_URI'] ?? '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
$router->dispatch($method, $path);
