<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * LegalMng Module Routes (`app/Modules/LegalMng/Config/Routes.php`).
 *
 * Defines public legal document routes (`/legal/*`) and protected administration
 * routes (`/legalmng/*`) with session, CSRF, granular Shield permissions, and
 * tiered rate-limiting (`throttle`) filters.
 *
 * @var RouteCollection $routes
 */

// Public legal page display and JSON modal API routes
$routes->group('legal', ['namespace' => 'Modules\LegalMng\Controllers', 'filter' => 'throttle:60,60,legal_public'], static function (RouteCollection $routes): void {
    $routes->get('api/list', 'LegalPublicController::apiList');
    $routes->get('(:segment)', 'LegalPublicController::show/$1');
});

// Administration panel (/legalmng) routes (protected by custom_permission before session, CSRF, and throttle)
$routes->group('legalmng', ['namespace' => 'Modules\LegalMng\Controllers', 'filter' => ['csrf']], static function (RouteCollection $routes): void {
    $routes->get('', 'LegalMngController::index', ['filter' => ['custom_permission:legalmng.access', 'session', 'throttle:60,60,legalmng_read']]);
    $routes->get('csrf', 'LegalMngController::csrf', ['filter' => ['custom_permission:legalmng.access', 'session', 'throttle:60,60,legalmng_read']]);
    $routes->get('state', 'LegalMngController::state', ['filter' => ['custom_permission:legalmng.access', 'session', 'throttle:60,60,legalmng_read']]);
    $routes->post('save', 'LegalMngController::save', ['filter' => ['custom_permission:legalmng.action', 'session', 'throttle:30,60,legalmng_write']]);
    $routes->post('update/(:num)', 'LegalMngController::update/$1', ['filter' => ['custom_permission:legalmng.action', 'session', 'throttle:30,60,legalmng_write']]);
    $routes->post('active/(:num)', 'LegalMngController::toggleActive/$1', ['filter' => ['custom_permission:legalmng.action', 'session', 'throttle:30,60,legalmng_write']]);
    $routes->post('reorder/(:num)', 'LegalMngController::reorder/$1', ['filter' => ['custom_permission:legalmng.action', 'session', 'throttle:30,60,legalmng_write']]);
    $routes->post('save-imprint', 'LegalMngController::saveImprint', ['filter' => ['custom_permission:legalmng.action', 'session', 'throttle:30,60,legalmng_write']]);
    $routes->post('delete/(:num)', 'LegalMngController::delete/$1', ['filter' => ['custom_permission:legalmng.action', 'session', 'throttle:15,60,legalmng_critical', 'sudo']]);
    $routes->post('toggle-setting', 'LegalMngController::toggleSetting', ['filter' => ['custom_permission:legalmng.action', 'session', 'throttle:15,60,legalmng_critical']]);
    $routes->post('seed-defaults', 'LegalMngController::seedDefaults', ['filter' => ['custom_permission:legalmng.action', 'session', 'throttle:15,60,legalmng_critical']]);
});
