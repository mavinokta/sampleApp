<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * ModuleMng Module Routes (`app/Modules/ModuleMng/Config/Routes.php`).
 *
 * Defines protected administration routes (`/modulemng/*`) for plug-and-play module
 * discovery, SQL synchronization, installation, uninstallation, activation toggles,
 * and permission user inspection.
 *
 * @var RouteCollection $routes
 */
$routes->group('modulemng', ['namespace' => 'Modules\ModuleMng\Controllers', 'filter' => ['csrf']], static function (RouteCollection $routes): void {
    // Module catalog & inspection endpoints (GET)
    $routes->get('', 'ModuleMngController::index', ['filter' => ['custom_permission:modulemng.access', 'session', 'throttle:60,60,modulemng_read']]);
    $routes->get('api', 'ModuleMngController::apiGet', ['filter' => ['custom_permission:modulemng.access', 'session', 'throttle:60,60,modulemng_read']]);
    $routes->get('permission-users', 'ModuleMngController::permissionUsers', ['filter' => ['custom_permission:modulemng.view,modulemng.action', 'session', 'throttle:60,60,modulemng_read']]);
    $routes->get('csrf', 'ModuleMngController::csrf', ['filter' => ['custom_permission:modulemng.access', 'session', 'throttle:30,60,modulemng_csrf']]);

    // Module lifecycle & synchronization endpoints (POST — stricter bucket)
    $routes->post('install-module/(:segment)', 'ModuleMngController::installModule/$1', ['filter' => ['custom_permission:modulemng.action', 'session', 'throttle:10,60,modulemng_lifecycle']]);
    $routes->post('uninstall-module/(:segment)', 'ModuleMngController::uninstallModule/$1', ['filter' => ['custom_permission:modulemng.action', 'session', 'throttle:10,60,modulemng_lifecycle', 'sudo']]);
    $routes->post('update-module/(:segment)', 'ModuleMngController::updateModule/$1', ['filter' => ['custom_permission:modulemng.action', 'session', 'throttle:10,60,modulemng_lifecycle']]);
    $routes->post('sync-module/(:segment)', 'ModuleMngController::syncModule/$1', ['filter' => ['custom_permission:modulemng.action', 'session', 'throttle:10,60,modulemng_lifecycle']]);

    // Metadata, feature toggle, permission revocation, and module settings tab endpoints (POST)
    $routes->post('revoke-permission-user', 'ModuleMngController::revokePermissionUser', ['filter' => ['custom_permission:modulemng.action', 'session', 'throttle:20,60,modulemng_write']]);
    $routes->post('update-module-info/(:segment)', 'ModuleMngController::updateModuleInfo/$1', ['filter' => ['custom_permission:modulemng.action', 'session', 'throttle:20,60,modulemng_write']]);
    $routes->post('toggle-module/(:segment)', 'ModuleMngController::toggleModule/$1', ['filter' => ['custom_permission:modulemng.action', 'session', 'throttle:20,60,modulemng_write']]);
    $routes->post('toggle-module-feature/(:segment)', 'ModuleMngController::toggleModuleFeature/$1', ['filter' => ['custom_permission:modulemng.action', 'session', 'throttle:20,60,modulemng_write']]);
    $routes->post('save-module-tab/(:segment)', 'ModuleMngController::saveModuleTab/$1', ['filter' => ['custom_permission:modulemng.action', 'session', 'throttle:20,60,modulemng_write']]);
});
