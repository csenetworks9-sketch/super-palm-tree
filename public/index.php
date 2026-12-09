<?php
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

// Composer autoload (for endroid/qr-code)
require __DIR__ . '/../vendor/autoload.php';

// Core
require __DIR__ . '/../core/Database.php';
require __DIR__ . '/../core/Model.php';
require __DIR__ . '/../core/Response.php';
require __DIR__ . '/../core/Auth.php';
require __DIR__ . '/../core/Crypto.php';
require __DIR__ . '/../core/Totp.php';
require __DIR__ . '/../core/QrCode.php';   // ← NEW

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

// ... rest unchanged
