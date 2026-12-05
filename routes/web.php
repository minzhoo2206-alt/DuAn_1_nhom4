<?php

declare(strict_types=1);

use App\Controllers\Store\HomeController;
use App\Controllers\Store\ProductController;
use App\Core\HealthController;

/** @var \FastRoute\RouteCollector $routes */
$routes->addRoute('GET', '/health', [
    'handler' => [HealthController::class, 'index'],
    'middleware' => [],
]);

require __DIR__ . '/admin-local.php';
$routes->addRoute('GET', '/', [
    'handler' => [HomeController::class, 'index'],
    'middleware' => [],
]);
$routes->addRoute('GET', '/products/{slug}', [
    'handler' => [ProductController::class, 'show'],
    'middleware' => [],
]);
require __DIR__ . '/media-local.php';
$routes->addRoute('GET', '/products', [
    'handler' => [ProductController::class, 'index'],
    'middleware' => [],
]);