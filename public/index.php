<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Before the autoloader, whose own message about an old PHP is hard to understand.
if (PHP_VERSION_ID < 80401) {
    http_response_code(503);
    exit('OpenGallery needs PHP 8.4.1 or newer. This server runs PHP '.PHP_VERSION.'. Change the PHP version in your hosting control panel.');
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
