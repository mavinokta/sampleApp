<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * ThemeMng Module Routes (`app/Modules/ThemeMng/Config/Routes.php`).
 *
 * Manages the active landing theme, dashboard entry point, page previews,
 * and language/frontend-engine switchers.
 *
 * @var RouteCollection $routes
 */
$routes->group('', ['namespace' => 'Modules\ThemeMng\Controllers'], static function (RouteCollection $routes): void {
    // Root `/` is registered by stock `app/Config/Routes.php` via `ThemeMng\Config\Registrar::Routing()`.
    $routes->get('favicon.svg', 'Home::favicon', ['filter' => ['throttle:60,60,favicon_svg']]);
    $routes->get('i18n/(:segment)/(:segment)', 'Home::translationsBundle/$1/$2', ['filter' => ['throttle:120,60,theme_i18n']]);
    $routes->get('landing', 'Home::landing', ['filter' => ['throttle:60,60,landing_public']]);
    $routes->get('landing/(:segment)', 'Home::landing/$1', ['filter' => ['throttle:60,60,landing_public']]);
    $routes->get('preview-page/(:segment)', 'Home::previewPage/$1', ['filter' => ['custom_permission:theme.access,theme.view,modulemng.access,settings.access,legalmng.access', 'session', 'throttle:30,60,theme_preview']]);
    $routes->get('dashboard', 'Home::index', ['filter' => ['custom_permission', 'session', 'throttle:60,60,dashboard_read']]);
    $routes->get('dashboard/csrf', 'Home::csrfRefresh', ['filter' => ['custom_permission', 'session', 'throttle:30,60,csrf_refresh']]);
    $routes->post('switch-engine/(:segment)', 'Home::switchEngine/$1', ['filter' => ['csrf', 'custom_permission', 'session', 'throttle:30,60,engine_switch']]);
    $routes->post('switch-language/(:segment)', 'Home::switchLanguage/$1', ['filter' => ['csrf', 'throttle:30,60,lang_switch']]);
    $routes->get('switch-language/(:segment)', 'Home::switchLanguage/$1', ['filter' => ['throttle:30,60,lang_switch']]);
});
