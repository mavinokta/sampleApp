<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * RoleMng Module Routes (`app/Modules/RoleMng/Config/Routes.php`).
 *
 * Manages the role-group permission matrix and user-level role/permission assignments
 * aggregated from `Config\AuthGroups` and `app/Modules/{ModuleName}/Config/Registrar.php`.
 *
 * @var RouteCollection $routes
 */
$routes->group('rolemng', ['namespace' => 'Modules\RoleMng\Controllers', 'filter' => ['csrf']], static function (RouteCollection $routes): void {
    // Global Role Group & Permission Matrix routes
    $routes->get('', 'UserMngPermissionController::groupsList', ['filter' => ['custom_permission:rolemng.access', 'session', 'throttle:60,60,rolemng_read']]);
    $routes->get('api', 'UserMngPermissionController::apiGroups', ['filter' => ['custom_permission:rolemng.access', 'session', 'throttle:60,60,rolemng_read']]);
    $routes->get('csrf', 'UserMngPermissionController::csrfToken', ['filter' => ['custom_permission:rolemng.access', 'session', 'throttle:30,60,rolemng_csrf']]);
    $routes->get('group-users/(:segment)', 'UserMngPermissionController::groupUsers/$1', ['filter' => ['custom_permission:rolemng.view,rolemng.action', 'session', 'throttle:60,60,rolemng_read']]);
    $routes->post('save', 'UserMngPermissionController::saveGroup', ['filter' => ['custom_permission:rolemng.action', 'session', 'throttle:20,60,rolemng_write', 'sudo']]);
    $routes->post('remove-group-member', 'UserMngPermissionController::removeGroupMember', ['filter' => ['custom_permission:rolemng.action', 'session', 'throttle:20,60,rolemng_write', 'sudo']]);
    $routes->post('revoke-direct-permission', 'UserMngPermissionController::revokeDirectPermission', ['filter' => ['custom_permission:rolemng.action', 'session', 'throttle:20,60,rolemng_write', 'sudo']]);

    // Per-user role & direct permission assignment routes
    $routes->get('permissions/(:num)', 'UserMngPermissionController::index/$1', ['filter' => ['custom_permission:rolemng.view,rolemng.action', 'session', 'throttle:60,60,rolemng_read']]);
    $routes->post('updateuserpermissions/(:num)', 'UserMngPermissionController::updateUserPermissions/$1', ['filter' => ['custom_permission:rolemng.action', 'session', 'throttle:20,60,rolemng_write', 'sudo']]);
});
