<?php

declare(strict_types=1);

namespace Modules\Biblio\Controllers;

use Modules\Biblio\Libraries\BiblioBookService;

/**
 * BiblioTabDashboardController Class (Dashboard AddTab Data Provider)
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURAL CONNECTIONS (Called By / Calls):
 * - Manifest : `app/Modules/Biblio/Config/Module.php` (`$dashboardTabs`)
 * - Caller   : `Modules\ModuleMng\Libraries\ModuleAddTabsLibrary::loadModuleDashboardTabs()`
 * - Library  : `BiblioBookService::getDashboardTabData()`
 * - Views    :
 *   - HTML + Alpine.js : `app/Modules/Biblio/Views/addtabs/dashboard/index.php`
 *   - Vue 3 (MPA)        : `app/Modules/Biblio/Frontend/views/BiblioTabDashboard.vue`
 * -----------------------------------------------------------------------------
 */
final class BiblioTabDashboardController
{
    /**
     * Prepares live summary metrics and recent book records for the Biblio Dashboard tab.
     *
     * @return array{booksCount: int, authorsCount: int, categoriesCount: int, trashedCount: int, recentBooks: list<array{id: int, name: string, isbn: string, is_active: int}>, permissions: array{bookAccess: bool, bookView: bool, bookAction: bool, authorAccess: bool, categoryAccess: bool, adminAccess: bool}}
     */
    public static function getData(): array
    {
        return BiblioBookService::getDashboardTabData();
    }
}
