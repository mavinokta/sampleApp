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
$routes->group('bibliobook', ['namespace' => 'Modules\Biblio\Controllers', 'filter' => ['session', 'csrf']], static function (RouteCollection $routes): void {
    $routes->get('', 'BiblioBookController::index', ['filter' => 'custom_permission:book.access']);
    $routes->post('', 'BiblioBookController::index', ['filter' => 'custom_permission:book.access']);
    $routes->get('export', 'BiblioBookController::export', ['filter' => 'custom_permission:book.access']);
    $routes->get('reset', 'BiblioBookController::reset', ['filter' => 'custom_permission:book.access']);
    $routes->get('authorId/(:num)', 'BiblioBookController::authorId/$1', ['filter' => 'custom_permission:book.access']);
    $routes->get('categoryId/(:num)', 'BiblioBookController::categoryId/$1', ['filter' => 'custom_permission:book.access']);

    $routes->get('show/(:num)', 'BiblioBookController::show/$1', ['filter' => 'custom_permission:book.view']);

    $routes->get('add', 'BiblioBookController::add', ['filter' => 'custom_permission:book.action']);
    $routes->post('save', 'BiblioBookController::save', ['filter' => 'custom_permission:book.action']);
    $routes->get('edit/(:num)', 'BiblioBookController::edit/$1', ['filter' => 'custom_permission:book.action']);
    $routes->post('update/(:num)', 'BiblioBookController::update/$1', ['filter' => 'custom_permission:book.action']);
    $routes->post('updateall', 'BiblioBookController::updateall', ['filter' => 'custom_permission:book.action']);
    $routes->post('delete/(:num)', 'BiblioBookController::delete/$1', ['filter' => 'custom_permission:book.action']);
    $routes->post('active/(:num)', 'BiblioBookController::active/$1', ['filter' => 'custom_permission:book.action']);

    // Vue & AJAX JSON API routes (Dedicated API Controller)
    $routes->post('api/list', 'Api\BiblioBookApiController::list', ['filter' => 'custom_permission:book.access']);
    $routes->get('api/show/(:num)', 'Api\BiblioBookApiController::show/$1', ['filter' => 'custom_permission:book.view']);
    $routes->get('api/add-data', 'Api\BiblioBookApiController::addData', ['filter' => 'custom_permission:book.action']);
    $routes->post('api/save', 'Api\BiblioBookApiController::save', ['filter' => 'custom_permission:book.action']);
    $routes->get('api/edit/(:num)', 'Api\BiblioBookApiController::edit/$1', ['filter' => 'custom_permission:book.action']);
    $routes->post('api/update/(:num)', 'Api\BiblioBookApiController::update/$1', ['filter' => 'custom_permission:book.action']);
    $routes->post('api/delete/(:num)', 'Api\BiblioBookApiController::delete/$1', ['filter' => 'custom_permission:book.action']);
    $routes->post('api/updateall', 'Api\BiblioBookApiController::updateAll', ['filter' => 'custom_permission:book.action']);
    $routes->post('api/gallery/delete/(:num)', 'Api\BiblioBookApiController::deleteGalleryImage/$1', ['filter' => 'custom_permission:book.action']);
    $routes->post('api/gallery/set-cover/(:num)', 'Api\BiblioBookApiController::setCoverFromGallery/$1', ['filter' => 'custom_permission:book.action']);
    $routes->post('api/gallery/reorder/(:num)', 'Api\BiblioBookApiController::reorderGalleryImage/$1', ['filter' => 'custom_permission:book.action']);

    // Single-segment pagination placeholder route (always registered last in the group)
    $routes->get('(:num)', 'BiblioBookController::index/$1', ['filter' => 'custom_permission:book.access']);
});

// Author routes
$routes->group('biblioauthor', ['namespace' => 'Modules\Biblio\Controllers', 'filter' => ['session', 'csrf']], static function (RouteCollection $routes): void {
    $routes->get('', 'BiblioAuthorController::index', ['filter' => 'custom_permission:author.access']);
    $routes->post('', 'BiblioAuthorController::index', ['filter' => 'custom_permission:author.access']);
    $routes->get('export', 'BiblioAuthorController::export', ['filter' => 'custom_permission:author.access']);
    $routes->get('reset', 'BiblioAuthorController::reset', ['filter' => 'custom_permission:author.access']);

    $routes->get('add', 'BiblioAuthorController::add', ['filter' => 'custom_permission:author.action']);
    $routes->post('save', 'BiblioAuthorController::save', ['filter' => 'custom_permission:author.action']);
    $routes->get('edit/(:num)', 'BiblioAuthorController::edit/$1', ['filter' => 'custom_permission:author.action']);
    $routes->post('update/(:num)', 'BiblioAuthorController::update/$1', ['filter' => 'custom_permission:author.action']);
    $routes->post('delete/(:num)', 'BiblioAuthorController::delete/$1', ['filter' => 'custom_permission:author.action']);

    // Vue & AJAX JSON API routes (Dedicated API Controller)
    $routes->post('api/list', 'Api\BiblioAuthorApiController::list', ['filter' => 'custom_permission:author.access']);
    $routes->get('api/edit/(:num)', 'Api\BiblioAuthorApiController::edit/$1', ['filter' => 'custom_permission:author.action']);
    $routes->post('api/save', 'Api\BiblioAuthorApiController::save', ['filter' => 'custom_permission:author.action']);
    $routes->post('api/update/(:num)', 'Api\BiblioAuthorApiController::update/$1', ['filter' => 'custom_permission:author.action']);
    $routes->post('api/delete/(:num)', 'Api\BiblioAuthorApiController::delete/$1', ['filter' => 'custom_permission:author.action']);

    // Single-segment pagination placeholder route (always registered last in the group)
    $routes->get('(:num)', 'BiblioAuthorController::index/$1', ['filter' => 'custom_permission:author.access']);
});

// Category routes
$routes->group('bibliocategory', ['namespace' => 'Modules\Biblio\Controllers', 'filter' => ['session', 'csrf']], static function (RouteCollection $routes): void {
    $routes->get('', 'BiblioCategoryController::index', ['filter' => 'custom_permission:category.access']);
    $routes->post('', 'BiblioCategoryController::index', ['filter' => 'custom_permission:category.access']);
    $routes->get('export', 'BiblioCategoryController::export', ['filter' => 'custom_permission:category.access']);
    $routes->get('reset', 'BiblioCategoryController::reset', ['filter' => 'custom_permission:category.access']);

    $routes->get('add', 'BiblioCategoryController::add', ['filter' => 'custom_permission:category.action']);
    $routes->post('save', 'BiblioCategoryController::save', ['filter' => 'custom_permission:category.action']);
    $routes->get('edit/(:num)', 'BiblioCategoryController::edit/$1', ['filter' => 'custom_permission:category.action']);
    $routes->post('update/(:num)', 'BiblioCategoryController::update/$1', ['filter' => 'custom_permission:category.action']);
    $routes->post('delete/(:num)', 'BiblioCategoryController::delete/$1', ['filter' => 'custom_permission:category.action']);

    // Vue & AJAX JSON API routes (Dedicated API Controller)
    $routes->post('api/list', 'Api\BiblioCategoryApiController::list', ['filter' => 'custom_permission:category.access']);
    $routes->get('api/edit/(:num)', 'Api\BiblioCategoryApiController::edit/$1', ['filter' => 'custom_permission:category.action']);
    $routes->post('api/save', 'Api\BiblioCategoryApiController::save', ['filter' => 'custom_permission:category.action']);
    $routes->post('api/update/(:num)', 'Api\BiblioCategoryApiController::update/$1', ['filter' => 'custom_permission:category.action']);
    $routes->post('api/delete/(:num)', 'Api\BiblioCategoryApiController::delete/$1', ['filter' => 'custom_permission:category.action']);

    // Single-segment pagination placeholder route (always registered last in the group)
    $routes->get('(:num)', 'BiblioCategoryController::index/$1', ['filter' => 'custom_permission:category.access']);
});

// BiblioSystem routes
$routes->group('bibliosystem', ['namespace' => 'Modules\Biblio\Controllers', 'filter' => ['session', 'csrf', 'custom_permission:admin.access']], static function (RouteCollection $routes): void {
    $routes->get('logs', 'BiblioSystemController::logs');
    $routes->post('logs', 'BiblioSystemController::logs');
    $routes->get('logs/reset', 'BiblioSystemController::resetLogs');
    $routes->get('logs/(:num)', 'BiblioSystemController::logs/$1');

    $routes->get('trash', 'BiblioSystemController::trash');
    $routes->post('trash', 'BiblioSystemController::trash');
    $routes->get('trash/reset', 'BiblioSystemController::resetTrash');
    $routes->get('trash/reset/(:segment)', 'BiblioSystemController::resetTrash/$1');
    $routes->post('trash/bulk/(:segment)', 'BiblioSystemController::bulkTrashAction/$1');
    $routes->get('trash/(:segment)/(:num)', 'BiblioSystemController::trash/$1/$2');
    $routes->get('trash/(:segment)', 'BiblioSystemController::trash/$1');
    $routes->post('trash/(:segment)', 'BiblioSystemController::trash/$1');

    $routes->post('restore/(:segment)/(:num)', 'BiblioSystemController::restore/$1/$2');
    $routes->post('purge/(:segment)/(:num)', 'BiblioSystemController::purge/$1/$2');
    $routes->post('autopurge', 'BiblioSystemController::autoPurge');

    // Vue 3 (MPA) server-side paginated JSON endpoints (Dedicated API Controller)
    $routes->post('api/logs', 'Api\BiblioSystemApiController::logs');
    $routes->post('api/trash/(:segment)', 'Api\BiblioSystemApiController::trash/$1');
});

// External Desktop & Mobile REST API v1 routes (Shield Bearer PAT + Rate Limit)
$routes->group('api/v1/biblio', ['namespace' => 'Modules\Biblio\Controllers', 'filter' => ['tokens', 'throttle:60,60,biblio_api_v1']], static function (RouteCollection $routes): void {
    $routes->get('books', 'Api\V1\BiblioCatalogV1Controller::books');
    $routes->get('books/(:num)', 'Api\V1\BiblioCatalogV1Controller::showBook/$1');
});
