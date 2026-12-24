<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Sample (Hello World) Module Routes (`app/Modules/Sample/Config/Routes.php`).
 *
 * Defines protected Dual-Engine starter module routes (`/sample/*`) enforced by
 * `csrf`, Shield `custom_permission:sample.*` (ordered before `session` so expired
 * AJAX requests receive JSON 401), and per-endpoint `throttle` buckets.
 *
 * @var RouteCollection $routes
 */
$routes->group('sample', ['namespace' => 'Modules\Sample\Controllers', 'filter' => ['csrf']], static function (RouteCollection $routes): void {
    $routes->get('', 'SampleController::index', ['filter' => ['custom_permission:sample.access', 'session']]);
    $routes->get('api', 'SampleController::api', ['filter' => ['custom_permission:sample.access', 'session']]);
    $routes->get('csrf', 'SampleController::csrf', ['filter' => ['custom_permission:sample.access', 'session', 'throttle:60,60,sample_csrf']]);
    $routes->post('save', 'SampleController::save', ['filter' => ['custom_permission:sample.action', 'session', 'throttle:30,60,sample_save']]);
    $routes->post('active/(:num)', 'SampleController::active/$1', ['filter' => ['custom_permission:sample.action', 'session', 'throttle:30,60,sample_active']]);
});
