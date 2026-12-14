<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Calea către aplicație. Implicit, aplicația este în folderul părinte al lui public/ (Docker, IIS,
// dezvoltare). La shared hosting, conținutul din public/ ajunge în public_html, iar aplicația stă
// într-un folder deasupra: atunci se setează APP_BASE_PATH (variabilă de mediu sau SetEnv în .htaccess).
// Vezi docs/deploy/shared-hosting.md.
$appBasePath = rtrim((string) (getenv('APP_BASE_PATH') ?: ($_SERVER['APP_BASE_PATH'] ?? dirname(__DIR__))), '/\\');

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $appBasePath.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require $appBasePath.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once $appBasePath.'/bootstrap/app.php';

// Când public/ nu mai e lângă aplicație, asseturile (public/build) și fișierele publice se caută în
// folderul acestui fișier.
if ($appBasePath !== dirname(__DIR__)) {
    $app->usePublicPath(__DIR__);
}

$app->handleRequest(Request::capture());
