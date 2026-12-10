<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Profile Module Routes (`app/Modules/Profile/Config/Routes.php`).
 *
 * Biblio Gold Standard Security: All routes are protected by `['session', 'csrf']`,
 * Shield `custom_permission:profile.*` filters, and tiered rate-limit `throttle` buckets.
 *
 * @var RouteCollection $routes
 */
$routes->group('profile', ['namespace' => 'Modules\Profile\Controllers', 'filter' => ['session', 'csrf']], static function (RouteCollection $routes): void {
    $routes->get('', 'ProfileController::profile', ['filter' => ['custom_permission:profile.access', 'throttle:60,60,profile_read']]);

    // CSRF & SPA JSON data endpoints
    $routes->get('csrf', 'ProfileController::csrf', ['filter' => ['custom_permission:profile.access', 'throttle:60,60,profile_csrf']]);
    $routes->get('api/data', 'ProfileController::apiData', ['filter' => ['custom_permission:profile.access', 'throttle:60,60,profile_read']]);

    // Profile info, avatar & password update routes (POST only)
    $routes->post('update', 'ProfileController::updateProfile', ['filter' => ['custom_permission:profile.action', 'throttle:20,60,profile_write']]);
    $routes->post('updateProfileImage', 'ProfileController::updateProfileImage', ['filter' => ['custom_permission:profile.action', 'throttle:10,60,profile_upload']]);
    $routes->post('changePassword', 'ProfileController::changePassword', ['filter' => ['custom_permission:profile.action', 'throttle:10,60,profile_sec']]);

    // Country, city & state lookup endpoints
    $routes->get('countries', 'ProfileController::getCountries', ['filter' => ['custom_permission:profile.access', 'throttle:120,60,profile_lookup']]);
    $routes->get('cities/(:segment)', 'ProfileController::getCities/$1', ['filter' => ['custom_permission:profile.access', 'throttle:120,60,profile_lookup']]);
    $routes->get('states/(:segment)', 'ProfileController::getStates/$1', ['filter' => ['custom_permission:profile.access', 'throttle:120,60,profile_lookup']]);

    // Email change & verification routes
    $routes->post('requestEmailChange', 'ProfileSecurityController::requestEmailChange', ['filter' => ['custom_permission:profile.action', 'throttle:10,60,profile_sec']]);
    $routes->post('verifyEmail', 'ProfileSecurityController::verifyEmail', ['filter' => ['custom_permission:profile.action', 'throttle:10,60,profile_sec']]);
    $routes->get('verify-email/(:segment)', 'ProfileSecurityController::verifyEmailLink/$1', ['filter' => ['custom_permission:profile.action', 'throttle:30,60,profile_read']]);
    $routes->post('verify-email/(:segment)', 'ProfileSecurityController::confirmVerifyEmailLink/$1', ['filter' => ['custom_permission:profile.action', 'throttle:10,60,profile_sec']]);

    // Google OAuth account link & disconnect routes
    $routes->get('google/connect', 'ProfileSecurityController::googleConnect', ['filter' => ['custom_permission:profile.action', 'throttle:15,60,profile_sec']]);
    $routes->get('google/callback', 'ProfileSecurityController::googleCallback', ['filter' => ['custom_permission:profile.action', 'throttle:15,60,profile_sec']]);
    $routes->post('google/disconnect', 'ProfileSecurityController::googleDisconnect', ['filter' => ['custom_permission:profile.action', 'throttle:15,60,profile_sec']]);

    // Dynamic Module Profile Tabs save route (POST only)
    $routes->post('module-tab/(:segment)', 'ProfileSecurityController::saveModuleTab/$1', ['filter' => ['custom_permission:profile.action', 'throttle:20,60,profile_write']]);

    // KVKK / GDPR Data Export (`profile.view`), 6563 ETK Marketing Consent, 5651 Session Revocation & Account Closure
    $routes->get('exportData', 'ProfileSecurityController::exportPersonalData', ['filter' => ['custom_permission:profile.view', 'throttle:10,60,profile_export']]);
    $routes->post('toggleMarketingConsent', 'ProfileSecurityController::toggleMarketingConsent', ['filter' => ['custom_permission:profile.action', 'throttle:20,60,profile_write']]);
    $routes->post('revokeSessions', 'ProfileSecurityController::revokeOtherSessions', ['filter' => ['custom_permission:profile.action', 'throttle:20,60,profile_write']]);
    $routes->post('revokeDevice', 'ProfileSecurityController::revokeSingleDevice', ['filter' => ['custom_permission:profile.action', 'throttle:20,60,profile_write']]);
    $routes->post('deleteAccount', 'ProfileSecurityController::deleteMyAccount', ['filter' => ['custom_permission:profile.action', 'throttle:5,60,profile_sec']]);
});
