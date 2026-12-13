<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * MenuMng Module Routes (`app/Modules/MenuMng/Config/Routes.php`).
 *
 * Defines protected administration routes for sidebar navigation hierarchy (`/menumng`),
 * the authenticated user sidebar tree JSON endpoint (`/menumng/api`), and multi-language
 * menu label management (`/menulangmng`).
 *
 * @var RouteCollection $routes
 */

// Sidebar menu hierarchy & item management routes (/menumng)
$routes->group('menumng', ['namespace' => 'Modules\MenuMng\Controllers', 'filter' => ['csrf']], static function (RouteCollection $routes): void {
    $routes->get('', 'MenuMngController::index', ['filter' => ['custom_permission:menu.access', 'session', 'throttle:60,60,menumng_read']]);
    $routes->get('api', 'MenuMngController::apiMenu', ['filter' => ['custom_permission', 'session', 'throttle:120,60,menumng_api']]);
    $routes->get('state', 'MenuMngController::state', ['filter' => ['custom_permission:menu.access', 'session', 'throttle:60,60,menumng_read']]);
    $routes->get('csrf', 'MenuMngController::csrf', ['filter' => ['custom_permission:menu.access', 'session', 'throttle:60,60,menumng_csrf']]);
    $routes->post('save', 'MenuMngController::save', ['filter' => ['custom_permission:menu.action', 'session', 'throttle:30,60,menumng_write']]);
    $routes->post('update/(:num)', 'MenuMngController::update/$1', ['filter' => ['custom_permission:menu.action', 'session', 'throttle:30,60,menumng_write']]);
    $routes->post('active/(:num)', 'MenuMngController::active/$1', ['filter' => ['custom_permission:menu.action', 'session', 'throttle:30,60,menumng_write']]);
    $routes->post('delete/(:num)', 'MenuMngController::delete/$1', ['filter' => ['custom_permission:menu.action', 'session', 'throttle:30,60,menumng_write']]);
    $routes->post('reorder', 'MenuMngController::reorder', ['filter' => ['custom_permission:menu.action', 'session', 'throttle:30,60,menumng_write']]);
});

// Multi-language menu translation & active locale management routes (/menulangmng)
$routes->group('menulangmng', ['namespace' => 'Modules\MenuMng\Controllers', 'filter' => ['csrf']], static function (RouteCollection $routes): void {
    $routes->get('', 'MenuLangMngController::index', ['filter' => ['custom_permission:menu.access', 'session', 'throttle:60,60,menulang_read']]);
    $routes->get('state', 'MenuLangMngController::state', ['filter' => ['custom_permission:menu.access', 'session', 'throttle:60,60,menulang_read']]);
    $routes->post('save', 'MenuLangMngController::save', ['filter' => ['custom_permission:menu.action', 'session', 'throttle:30,60,menulang_write']]);
    $routes->post('save-languages', 'MenuLangMngController::saveLanguages', ['filter' => ['custom_permission:menu.action', 'session', 'throttle:30,60,menulang_write']]);
});
