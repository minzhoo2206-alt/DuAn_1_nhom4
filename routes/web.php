<?php

declare(strict_types=1);

use App\Core\HealthController;

/** @var \FastRoute\RouteCollector $routes */
$routes->addRoute('GET', '/health', [
    'handler' => [HealthController::class, 'index'],
    'middleware' => [],
]);

require __DIR__ . '/admin-local.php';
require __DIR__ . '/media-local.php';