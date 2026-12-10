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
$routes->group('', ['namespace' => 'Modules\ThemeMng\Controllers', 'filter' => ['csrf']], static function (RouteCollection $routes): void {
    $routes->get('/', 'Home::index');
    $routes->get('landing', 'Home::landing');
    $routes->get('landing/(:segment)', 'Home::landing/$1');
    $routes->get('preview-page/(:segment)', 'Home::previewPage/$1', ['filter' => 'session']);
    $routes->get('dashboard', 'Home::index', ['filter' => 'session']);
    $routes->get('dashboard/csrf', 'Home::csrfRefresh', ['filter' => ['session', 'throttle:30,60,csrf_refresh']]);
    $routes->post('switch-engine/(:segment)', 'Home::switchEngine/$1', ['filter' => 'session']);
    $routes->get('switch-engine/(:segment)', 'Home::switchEngine/$1', ['filter' => 'session']);
    $routes->post('switch-language/(:segment)', 'Home::switchLanguage/$1');
    $routes->get('switch-language/(:segment)', 'Home::switchLanguage/$1');
});
