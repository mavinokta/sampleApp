<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * UserMng Module Routes (`app/Modules/UserMng/Config/Routes.php`).
 *
 * Biblio Gold Standard Security Parity:
 * - All state-changing operations use POST inside `['filter' => ['session', 'csrf']]`.
 * - `GET /usermng/csrf` refreshes CSRF tokens for 0ms SPA / Alpine fetch calls.
 *
 * @var RouteCollection $routes
 */

// Official CodeIgniter Shield authentication routes (login, register, magic-link, auth actions, logout)
service('auth')->routes($routes);

// Public password reset / magic-link routes
$routes->get('forgot-password', '\CodeIgniter\Shield\Controllers\MagicLinkController::loginView');
$routes->post('forgot-password', '\CodeIgniter\Shield\Controllers\MagicLinkController::loginAction', ['filter' => ['csrf', 'throttle:10,60,forgot_pwd']]);
$routes->get('sifremi-unuttum', '\CodeIgniter\Shield\Controllers\MagicLinkController::loginView');
$routes->post('sifremi-unuttum', '\CodeIgniter\Shield\Controllers\MagicLinkController::loginAction', ['filter' => ['csrf', 'throttle:10,60,forgot_pwd']]);

// Public Google OAuth 2.0 sign-in and consent-verified registration routes
$routes->get('auth/google', '\Modules\UserMng\Controllers\GoogleLoginController::redirectToGoogle', ['filter' => 'throttle:20,60,google_auth_init']);
$routes->get('auth/google/callback', '\Modules\UserMng\Controllers\GoogleLoginController::callback', ['filter' => 'throttle:20,60,google_auth_cb']);
$routes->get('auth/google/complete', '\Modules\UserMng\Controllers\GoogleLoginController::completeView');
$routes->post('auth/google/complete', '\Modules\UserMng\Controllers\GoogleLoginController::completeSubmit', ['filter' => ['csrf', 'legal_consent', 'throttle:10,60,google_auth_complete']]);

$routes->group('usermng', ['namespace' => 'Modules\UserMng\Controllers', 'filter' => ['session', 'csrf', 'custom_permission:usermng.access']], static function (RouteCollection $routes): void {
    // CSRF & SPA Revalidation API endpoints
    $routes->get('csrf', 'UserMngListController::csrf', ['filter' => 'throttle:30,60,usermng_csrf']);
    $routes->get('api/list', 'UserMngListController::apiList', ['filter' => 'throttle:60,60,usermng_read']);
    $routes->get('api/detail/(:num)', 'UserMngProfileController::apiDetail/$1', ['filter' => ['custom_permission:usermng.view,usermng.action', 'throttle:60,60,usermng_read']]);
    $routes->get('states/(:segment)', 'UserMngProfileController::getStatesByCountry/$1', ['filter' => 'throttle:60,60,usermng_read']);

    // List controller routes
    $routes->get('', 'UserMngListController::index', ['filter' => 'throttle:60,60,usermng_read']);
    $routes->post('', 'UserMngListController::index', ['filter' => 'throttle:60,60,usermng_filter']);
    $routes->get('export', 'UserMngListController::export', ['filter' => ['custom_permission:usermng.view,usermng.action', 'throttle:10,60,usermng_export']]);
    $routes->get('reset', 'UserMngListController::reset', ['filter' => 'throttle:60,60,usermng_read']);
    $routes->get('index/(:num)', 'UserMngListController::index/$1', ['filter' => 'throttle:60,60,usermng_read']);
    $routes->post('delete/(:num)', 'UserMngListController::delete/$1', ['filter' => ['custom_permission:usermng.action', 'throttle:20,60,usermng_write']]);
    $routes->post('active/(:num)', 'UserMngListController::active/$1', ['filter' => ['custom_permission:usermng.action', 'throttle:20,60,usermng_write']]);

    // Add controller routes
    $routes->get('add', 'UserMngAddController::index', ['filter' => ['custom_permission:usermng.action', 'throttle:60,60,usermng_read']]);
    $routes->post('add/save', 'UserMngAddController::save', ['filter' => ['custom_permission:usermng.action', 'throttle:20,60,usermng_write']]);

    // Profile controller routes
    $routes->get('edit/(:num)', 'UserMngProfileController::index/$1', ['filter' => ['custom_permission:usermng.view,usermng.action', 'throttle:60,60,usermng_read']]);
    $routes->post('updateprofile/(:num)', 'UserMngProfileController::updateProfile/$1', ['filter' => ['custom_permission:usermng.action', 'throttle:20,60,usermng_write']]);
    $routes->post('updateProfileImage/(:num)', 'UserMngProfileController::updateProfileImage/$1', ['filter' => ['custom_permission:usermng.action', 'throttle:20,60,usermng_write']]);
    $routes->post('updatenotes/(:num)', 'UserMngProfileController::updateNotes/$1', ['filter' => ['custom_permission:usermng.action', 'throttle:20,60,usermng_write']]);

    // Dynamic Module Profile Tabs controller route
    $routes->post('module-tab/(:num)/(:segment)', 'UserMngProfileController::saveModuleTab/$1/$2', ['filter' => ['custom_permission:usermng.action', 'throttle:20,60,usermng_write']]);

    // Status controller route
    $routes->get('show/(:num)', 'UserMngStatusController::show/$1', ['filter' => ['custom_permission:usermng.view,usermng.action', 'throttle:60,60,usermng_read']]);

    // Security controller routes
    $routes->post('changepassword/(:num)', 'UserMngSecurityController::changePassword/$1', ['filter' => ['custom_permission:usermng.action', 'throttle:10,60,usermng_pwd']]);

    // Single-segment pagination placeholder route (always registered last in the group)
    $routes->get('(:num)', 'UserMngListController::index/$1', ['filter' => 'throttle:60,60,usermng_read']);
});
