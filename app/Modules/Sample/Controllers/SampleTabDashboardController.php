<?php

declare(strict_types=1);

namespace Modules\Sample\Controllers;

use Modules\Sample\Models\SampleModel;

/**
 * SampleTabDashboardController (`app/Modules/Sample/Controllers/SampleTabDashboardController.php`).
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURAL CONNECTIONS (Called By / Calls):
 * - Manifest : `app/Modules/Sample/Config/Module.php` (`$dashboardTabs`)
 * - Caller   : `Modules\ModuleMng\Libraries\ModuleAddTabsLibrary::getDashboardTabs()`
 * - Model    : `SampleModel::getDashboardTabData()`
 * - Views    :
 *   - HTML + Alpine.js : `app/Modules/Sample/Views/addtabs/dashboard/index.php`
 *   - Vue 3 (MPA)        : `app/Modules/Sample/Frontend/views/SampleTabDashboard.vue`
 * -----------------------------------------------------------------------------
 */
final class SampleTabDashboardController
{
    /**
     * Prepares live summary metrics and recent item records for the Sample Dashboard tab.
     *
     * @return array{totalItems: int, activeItems: int, trashedItems: int, profileCount: int, canAccessSample: bool, recentItems: list<array{id: int, name: string, description: string, updated_at: string, is_active: int}>}
     */
    public static function getData(): array
    {
        return (new SampleModel())->getDashboardTabData();
    }
}

