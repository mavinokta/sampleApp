<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Settings Module Routes (Auto-discovered from `app/Modules/SettingsMng/Config/Routes.php`).
 *
 * Official CodeIgniter 4 & Biblio Gold Standard Security Rules:
 * - All `/settings` endpoints are protected by `['custom_permission:settings.*', 'session', 'throttle:...']`
 *   plus group-level `'csrf'` so expired AJAX sessions return JSON `401` cleanly.
 * - All state-changing operations (`save`, `api/save`, `set-landing`, `clear-cache`) accept `POST` only
 *   and require `custom_permission:settings.action`.
 *
 * @var RouteCollection $routes
 */
$routes->get('maintenance', '\Modules\SettingsMng\Controllers\MaintenanceController::index', ['filter' => 'throttle:60,60,maintenance_read']);

$routes->group('settings', ['namespace' => 'Modules\SettingsMng\Controllers', 'filter' => ['csrf']], static function (RouteCollection $routes): void {
    $routes->get('', 'SettingsController::index', ['filter' => ['custom_permission:settings.access', 'session', 'throttle:60,60,settings_read']]);
    $routes->get('csrf', 'SettingsController::csrf', ['filter' => ['custom_permission:settings.access', 'session', 'throttle:60,60,settings_read']]);
    $routes->post('save', 'SettingsController::save', ['filter' => ['custom_permission:settings.action', 'session', 'throttle:30,60,settings_write']]);
    $routes->get('api', 'SettingsController::apiGet', ['filter' => ['custom_permission:settings.access', 'session', 'throttle:60,60,settings_read']]);
    $routes->post('api/save', 'SettingsController::apiSave', ['filter' => ['custom_permission:settings.action', 'session', 'throttle:30,60,settings_write']]);
    $routes->post('set-landing', 'SettingsController::setLandingTheme', ['filter' => ['custom_permission:settings.action', 'session', 'throttle:30,60,settings_write']]);
    $routes->post('clear-cache', 'SettingsController::clearCache', ['filter' => ['custom_permission:settings.action', 'session', 'throttle:10,60,settings_critical']]);
    $routes->post('host-profiles', 'SettingsController::saveHostProfiles', ['filter' => ['custom_permission:settings.action', 'session', 'throttle:10,60,settings_critical', 'sudo']]);
    $routes->post('security-policy', 'SettingsController::saveSecurityPolicy', ['filter' => ['custom_permission:settings.action', 'session', 'throttle:10,60,settings_critical', 'sudo']]);
    $routes->post('telegram/save', 'SettingsTelegramController::save', ['filter' => ['custom_permission:settings.action', 'session', 'throttle:20,60,settings_telegram_save']]);
    $routes->post('telegram/test', 'SettingsTelegramController::test', ['filter' => ['custom_permission:settings.action', 'session', 'throttle:5,60,settings_telegram_test']]);
});
