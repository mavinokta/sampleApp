<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Sample (Hello World) Module Routes (`app/Modules/Sample/Config/Routes.php`).
 *
 * Defines protected Dual-Engine starter module routes (`/sample/*`) enforced by
 * `['session', 'csrf']` and Shield `custom_permission:sample.*` filters.
 *
 * @var RouteCollection $routes
 */
$routes->group('sample', ['namespace' => 'Modules\Sample\Controllers', 'filter' => ['session', 'csrf']], static function (RouteCollection $routes): void {
    $routes->get('', 'SampleController::index', ['filter' => 'custom_permission:sample.access']);
    $routes->get('api', 'SampleController::api', ['filter' => 'custom_permission:sample.access']);
    $routes->get('csrf', 'SampleController::csrf', ['filter' => 'custom_permission:sample.access']);
    $routes->post('save', 'SampleController::save', ['filter' => 'custom_permission:sample.action']);
    $routes->post('active/(:num)', 'SampleController::active/$1', ['filter' => 'custom_permission:sample.action']);
});
