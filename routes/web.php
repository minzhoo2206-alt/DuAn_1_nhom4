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
$routes->addRoute('GET', '/cart', [
    'handler' => [\App\Controllers\Store\CartController::class, 'index'],
    'middleware' => [],
]);

$routes->addRoute('POST', '/cart/add', [
    'handler' => [\App\Controllers\Store\CartController::class, 'add'],
    'middleware' => [],
]);
$routes->addRoute('GET', '/products', [
    'handler' => [ProductController::class, 'index'],
    'middleware' => [],
]);
$routes->addRoute('GET', '/login', [
    'handler' => [\App\Controllers\Store\AuthController::class, 'loginForm'],
    'middleware' => [],
]);

$routes->addRoute('POST', '/login', [
    'handler' => [\App\Controllers\Store\AuthController::class, 'login'],
    'middleware' => [],
]); 
$routes->addRoute('GET', '/profile', [
    'handler' => [\App\Controllers\Store\AuthController::class, 'profile'],
    'middleware' => [],
]);
$routes->addRoute('POST', '/cart/update', [
    'handler' => [\App\Controllers\Store\CartController::class, 'update'],
    'middleware' => [],
]);