<?php
declare(strict_types=1);

use App\Controllers\Integration\PublicProductImageController;

/** @var \FastRoute\RouteCollector $routes */
$routes->addRoute('GET', '/media/products/{key}', [
    'handler' => [PublicProductImageController::class, 'show'],
    'middleware' => [],
]);
