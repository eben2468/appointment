<?php
/**
 * ---------------------------------------------------------------------------
 * VVU Executive Appointment Management System
 * Office of the Vice-Chancellor, Valley View University
 *
 * Front controller. Every request enters here.
 * ---------------------------------------------------------------------------
 */
declare(strict_types=1);

if (PHP_VERSION_ID < 80200) {
    http_response_code(500);
    exit('This application requires PHP 8.2 or newer. Detected: ' . PHP_VERSION);
}

// Bootstrap: these three classes are needed before the autoloader they register
// is available, so they are required by hand. Everything else is autoloaded.
require __DIR__ . '/app/Core/Autoloader.php';
require __DIR__ . '/app/Core/Path.php';
require __DIR__ . '/app/Core/Kernel.php';

use App\Core\Kernel;

$kernel = new Kernel(__DIR__);
$kernel->run();
