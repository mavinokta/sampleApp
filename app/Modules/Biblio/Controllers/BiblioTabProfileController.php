<?php

declare(strict_types=1);

namespace Modules\Biblio\Controllers;

use Modules\Biblio\Models\BiblioTabProfileModel;

/**
 * BiblioTabProfileController Class (Profile & UserMng AddTab Handler)
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURAL CONNECTIONS (Called By / Calls):
 * - Manifest   : `app/Modules/Biblio/Config/Module.php` (`$profileTabs`)
 * - Caller     : `Modules\ModuleMng\Libraries\ModuleAddTabsLibrary` (`getProfileTabsForUser`, `saveProfileTabForUser`)
 * - Model      : `BiblioTabProfileModel` (`getProfileTabData`, `saveProfileTabData`)
 * - Validation : `BiblioTabProfileValidation`
 * - Views      :
 *   - HTML + Alpine.js : `app/Modules/Biblio/Views/addtabs/profile/index.php`
 *   - Vue 3 (MPA)        : `app/Modules/Biblio/Frontend/views/BiblioTabProfile.vue`
 * -----------------------------------------------------------------------------
 */
final class BiblioTabProfileController
{
    /**
     * Prepares data for the Biblio Library inner tab on `/profile` and `/usermng/edit/(:num)`.
     *
     * @param int    $userId Target user ID
     * @param string $scope  Execution scope (`'profile'` | `'usermng'`)
     *
     * @return array<string, mixed>
     */
    public static function getData(int $userId, string $scope = 'profile'): array
    {
        return (new BiblioTabProfileModel())->getProfileTabData($userId, $scope);
    }

    /**
     * Validates and persists posted form data from the Biblio Library inner tab.
     *
     * @param int                  $userId    Target user ID
     * @param array<string, mixed> $inputData Posted form fields
     * @param string               $scope     Execution scope (`'profile'` | `'usermng'`)
     *
     * @return array{success: bool, message: string, values?: array<string, string>, data?: array<string, mixed>}
     */
    public static function saveData(int $userId, array $inputData, string $scope = 'profile'): array
    {
        return (new BiblioTabProfileModel())->saveProfileTabData($userId, $inputData, $scope);
    }
}
