<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * Biblio Module Routes (Auto-discovered by CodeIgniter 4 when app/Modules/Biblio is present)
 *
 * Web / HTML routes point to `Modules\Biblio\Controllers\Biblio*Controller`
 * JSON API routes point to `Modules\Biblio\Controllers\Api\Biblio*ApiController`
 * Tab providers (`BiblioTabDashboardController`, `BiblioTabProfileController`) are registered in `Config/Module.php`.
 *
 * @var RouteCollection $routes
 */

// Book routes
$routes->group('bibliobook', ['namespace' => 'Modules\Biblio\Controllers', 'filter' => ['csrf']], static function (RouteCollection $routes): void {
    $routes->get('', 'BiblioBookController::index', ['filter' => ['custom_permission:book.access', 'session']]);
    $routes->post('', 'BiblioBookController::index', ['filter' => ['custom_permission:book.access', 'session', 'throttle:60,60,biblio_book_filter']]);
    $routes->get('csrf', 'Api\BiblioBookApiController::csrf', ['filter' => ['custom_permission:book.access', 'session', 'throttle:60,60,biblio_csrf']]);
    $routes->get('export', 'BiblioBookController::export', ['filter' => ['custom_permission:book.access', 'session', 'throttle:20,60,biblio_book_export']]);
    $routes->get('reset', 'BiblioBookController::reset', ['filter' => ['custom_permission:book.access', 'session']]);
    $routes->get('authorId/(:num)', 'BiblioBookController::authorId/$1', ['filter' => ['custom_permission:book.access', 'session']]);
    $routes->get('categoryId/(:num)', 'BiblioBookController::categoryId/$1', ['filter' => ['custom_permission:book.access', 'session']]);

    $routes->get('show/(:num)', 'BiblioBookController::show/$1', ['filter' => ['custom_permission:book.view', 'session']]);

    $routes->get('add', 'BiblioBookController::add', ['filter' => ['custom_permission:book.action', 'session']]);
    $routes->post('save', 'BiblioBookController::save', ['filter' => ['custom_permission:book.action', 'session', 'throttle:30,60,biblio_book_save']]);
    $routes->get('edit/(:num)', 'BiblioBookController::edit/$1', ['filter' => ['custom_permission:book.action', 'session']]);
    $routes->post('update/(:num)', 'BiblioBookController::update/$1', ['filter' => ['custom_permission:book.action', 'session', 'throttle:30,60,biblio_book_update']]);
    $routes->post('updateall', 'BiblioBookController::updateall', ['filter' => ['custom_permission:book.action', 'session', 'throttle:20,60,biblio_book_bulk']]);
    $routes->post('delete/(:num)', 'BiblioBookController::delete/$1', ['filter' => ['custom_permission:book.action', 'session', 'throttle:30,60,biblio_book_delete']]);
    $routes->post('active/(:num)', 'BiblioBookController::active/$1', ['filter' => ['custom_permission:book.action', 'session', 'throttle:60,60,biblio_book_active']]);

    // Vue & AJAX JSON API routes (Dedicated API Controller)
    $routes->post('api/list', 'Api\BiblioBookApiController::list', ['filter' => ['custom_permission:book.access', 'session', 'throttle:60,60,biblio_book_api_list']]);
    $routes->get('api/show/(:num)', 'Api\BiblioBookApiController::show/$1', ['filter' => ['custom_permission:book.view', 'session']]);
    $routes->get('api/add-data', 'Api\BiblioBookApiController::addData', ['filter' => ['custom_permission:book.action', 'session']]);
    $routes->post('api/save', 'Api\BiblioBookApiController::save', ['filter' => ['custom_permission:book.action', 'session', 'throttle:30,60,biblio_book_api_save']]);
    $routes->get('api/edit/(:num)', 'Api\BiblioBookApiController::edit/$1', ['filter' => ['custom_permission:book.action', 'session']]);
    $routes->post('api/update/(:num)', 'Api\BiblioBookApiController::update/$1', ['filter' => ['custom_permission:book.action', 'session', 'throttle:30,60,biblio_book_api_update']]);
    $routes->post('api/delete/(:num)', 'Api\BiblioBookApiController::delete/$1', ['filter' => ['custom_permission:book.action', 'session', 'throttle:30,60,biblio_book_api_delete']]);
    $routes->post('api/updateall', 'Api\BiblioBookApiController::updateAll', ['filter' => ['custom_permission:book.action', 'session', 'throttle:20,60,biblio_book_api_bulk']]);
    $routes->post('api/gallery/delete/(:num)', 'Api\BiblioBookApiController::deleteGalleryImage/$1', ['filter' => ['custom_permission:book.action', 'session', 'throttle:30,60,biblio_gallery_del']]);
    $routes->post('api/gallery/set-cover/(:num)', 'Api\BiblioBookApiController::setCoverFromGallery/$1', ['filter' => ['custom_permission:book.action', 'session', 'throttle:30,60,biblio_gallery_cov']]);
    $routes->post('api/gallery/reorder/(:num)', 'Api\BiblioBookApiController::reorderGalleryImage/$1', ['filter' => ['custom_permission:book.action', 'session', 'throttle:60,60,biblio_gallery_ord']]);

    // Single-segment pagination placeholder route (always registered last in the group)
    $routes->get('(:num)', 'BiblioBookController::index/$1', ['filter' => ['custom_permission:book.access', 'session']]);
});

// Author routes
$routes->group('biblioauthor', ['namespace' => 'Modules\Biblio\Controllers', 'filter' => ['csrf']], static function (RouteCollection $routes): void {
    $routes->get('', 'BiblioAuthorController::index', ['filter' => ['custom_permission:author.access', 'session']]);
    $routes->post('', 'BiblioAuthorController::index', ['filter' => ['custom_permission:author.access', 'session', 'throttle:60,60,biblio_author_filter']]);
    $routes->get('export', 'BiblioAuthorController::export', ['filter' => ['custom_permission:author.access', 'session', 'throttle:20,60,biblio_author_export']]);
    $routes->get('reset', 'BiblioAuthorController::reset', ['filter' => ['custom_permission:author.access', 'session']]);

    $routes->get('add', 'BiblioAuthorController::add', ['filter' => ['custom_permission:author.action', 'session']]);
    $routes->post('save', 'BiblioAuthorController::save', ['filter' => ['custom_permission:author.action', 'session', 'throttle:30,60,biblio_author_save']]);
    $routes->get('edit/(:num)', 'BiblioAuthorController::edit/$1', ['filter' => ['custom_permission:author.action', 'session']]);
    $routes->post('update/(:num)', 'BiblioAuthorController::update/$1', ['filter' => ['custom_permission:author.action', 'session', 'throttle:30,60,biblio_author_update']]);
    $routes->post('delete/(:num)', 'BiblioAuthorController::delete/$1', ['filter' => ['custom_permission:author.action', 'session', 'throttle:30,60,biblio_author_delete']]);

    // Vue & AJAX JSON API routes (Dedicated API Controller)
    $routes->post('api/list', 'Api\BiblioAuthorApiController::list', ['filter' => ['custom_permission:author.access', 'session', 'throttle:60,60,biblio_author_api_list']]);
    $routes->get('api/edit/(:num)', 'Api\BiblioAuthorApiController::edit/$1', ['filter' => ['custom_permission:author.action', 'session']]);
    $routes->post('api/save', 'Api\BiblioAuthorApiController::save', ['filter' => ['custom_permission:author.action', 'session', 'throttle:30,60,biblio_author_api_save']]);
    $routes->post('api/update/(:num)', 'Api\BiblioAuthorApiController::update/$1', ['filter' => ['custom_permission:author.action', 'session', 'throttle:30,60,biblio_author_api_update']]);
    $routes->post('api/delete/(:num)', 'Api\BiblioAuthorApiController::delete/$1', ['filter' => ['custom_permission:author.action', 'session', 'throttle:30,60,biblio_author_api_delete']]);

    // Single-segment pagination placeholder route (always registered last in the group)
    $routes->get('(:num)', 'BiblioAuthorController::index/$1', ['filter' => ['custom_permission:author.access', 'session']]);
});

// Category routes
$routes->group('bibliocategory', ['namespace' => 'Modules\Biblio\Controllers', 'filter' => ['csrf']], static function (RouteCollection $routes): void {
    $routes->get('', 'BiblioCategoryController::index', ['filter' => ['custom_permission:category.access', 'session']]);
    $routes->post('', 'BiblioCategoryController::index', ['filter' => ['custom_permission:category.access', 'session', 'throttle:60,60,biblio_cat_filter']]);
    $routes->get('export', 'BiblioCategoryController::export', ['filter' => ['custom_permission:category.access', 'session', 'throttle:20,60,biblio_cat_export']]);
    $routes->get('reset', 'BiblioCategoryController::reset', ['filter' => ['custom_permission:category.access', 'session']]);

    $routes->get('add', 'BiblioCategoryController::add', ['filter' => ['custom_permission:category.action', 'session']]);
    $routes->post('save', 'BiblioCategoryController::save', ['filter' => ['custom_permission:category.action', 'session', 'throttle:30,60,biblio_cat_save']]);
    $routes->get('edit/(:num)', 'BiblioCategoryController::edit/$1', ['filter' => ['custom_permission:category.action', 'session']]);
    $routes->post('update/(:num)', 'BiblioCategoryController::update/$1', ['filter' => ['custom_permission:category.action', 'session', 'throttle:30,60,biblio_cat_update']]);
    $routes->post('delete/(:num)', 'BiblioCategoryController::delete/$1', ['filter' => ['custom_permission:category.action', 'session', 'throttle:30,60,biblio_cat_delete']]);

    // Vue & AJAX JSON API routes (Dedicated API Controller)
    $routes->post('api/list', 'Api\BiblioCategoryApiController::list', ['filter' => ['custom_permission:category.access', 'session', 'throttle:60,60,biblio_cat_api_list']]);
    $routes->get('api/edit/(:num)', 'Api\BiblioCategoryApiController::edit/$1', ['filter' => ['custom_permission:category.action', 'session']]);
    $routes->post('api/save', 'Api\BiblioCategoryApiController::save', ['filter' => ['custom_permission:category.action', 'session', 'throttle:30,60,biblio_cat_api_save']]);
    $routes->post('api/update/(:num)', 'Api\BiblioCategoryApiController::update/$1', ['filter' => ['custom_permission:category.action', 'session', 'throttle:30,60,biblio_cat_api_update']]);
    $routes->post('api/delete/(:num)', 'Api\BiblioCategoryApiController::delete/$1', ['filter' => ['custom_permission:category.action', 'session', 'throttle:30,60,biblio_cat_api_delete']]);

    // Single-segment pagination placeholder route (always registered last in the group)
    $routes->get('(:num)', 'BiblioCategoryController::index/$1', ['filter' => ['custom_permission:category.access', 'session']]);
});

// BiblioSystem routes
$routes->group('bibliosystem', ['namespace' => 'Modules\Biblio\Controllers', 'filter' => ['csrf']], static function (RouteCollection $routes): void {
    $routes->get('logs', 'BiblioSystemController::logs', ['filter' => ['custom_permission:admin.access', 'session']]);
    $routes->post('logs', 'BiblioSystemController::logs', ['filter' => ['custom_permission:admin.access', 'session', 'throttle:60,60,biblio_sys_logs']]);
    $routes->get('logs/reset', 'BiblioSystemController::resetLogs', ['filter' => ['custom_permission:admin.access', 'session']]);
    $routes->get('logs/(:num)', 'BiblioSystemController::logs/$1', ['filter' => ['custom_permission:admin.access', 'session']]);

    $routes->get('trash', 'BiblioSystemController::trash', ['filter' => ['custom_permission:admin.access', 'session']]);
    $routes->post('trash', 'BiblioSystemController::trash', ['filter' => ['custom_permission:admin.access', 'session', 'throttle:60,60,biblio_sys_trash']]);
    $routes->get('trash/reset', 'BiblioSystemController::resetTrash', ['filter' => ['custom_permission:admin.access', 'session']]);
    $routes->get('trash/reset/(:segment)', 'BiblioSystemController::resetTrash/$1', ['filter' => ['custom_permission:admin.access', 'session']]);
    $routes->post('trash/bulk/(:segment)', 'BiblioSystemController::bulkTrashAction/$1', ['filter' => ['custom_permission:admin.access', 'session', 'throttle:20,60,biblio_sys_bulk']]);
    $routes->get('trash/(:segment)/(:num)', 'BiblioSystemController::trash/$1/$2', ['filter' => ['custom_permission:admin.access', 'session']]);
    $routes->get('trash/(:segment)', 'BiblioSystemController::trash/$1', ['filter' => ['custom_permission:admin.access', 'session']]);
    $routes->post('trash/(:segment)', 'BiblioSystemController::trash/$1', ['filter' => ['custom_permission:admin.access', 'session', 'throttle:60,60,biblio_sys_trash']]);

    $routes->post('restore/(:segment)/(:num)', 'BiblioSystemController::restore/$1/$2', ['filter' => ['custom_permission:admin.access', 'session', 'throttle:30,60,biblio_sys_restore']]);
    $routes->post('purge/(:segment)/(:num)', 'BiblioSystemController::purge/$1/$2', ['filter' => ['custom_permission:admin.access', 'session', 'throttle:30,60,biblio_sys_purge']]);
    $routes->post('autopurge', 'BiblioSystemController::autoPurge', ['filter' => ['custom_permission:admin.access', 'session', 'throttle:10,60,biblio_sys_autopurge']]);

    // Vue 3 (MPA) server-side paginated JSON endpoints (Dedicated API Controller)
    $routes->post('api/logs', 'Api\BiblioSystemApiController::logs', ['filter' => ['custom_permission:admin.access', 'session', 'throttle:60,60,biblio_sys_api_logs']]);
    $routes->post('api/trash/(:segment)', 'Api\BiblioSystemApiController::trash/$1', ['filter' => ['custom_permission:admin.access', 'session', 'throttle:60,60,biblio_sys_api_trash']]);
});

// External Desktop & Mobile REST API v1 routes (Shield Bearer PAT + Rate Limit)
$routes->group('api/v1/biblio', ['namespace' => 'Modules\Biblio\Controllers', 'filter' => ['tokens', 'throttle:60,60,biblio_api_v1']], static function (RouteCollection $routes): void {
    $routes->get('books', 'Api\V1\BiblioCatalogV1Controller::books');
    $routes->get('books/(:num)', 'Api\V1\BiblioCatalogV1Controller::showBook/$1');
});
