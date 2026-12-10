<?php

declare(strict_types=1);

namespace Modules\Sample\Controllers;

use Modules\Sample\Models\SampleProfileModel;

/**
 * SampleTabProfileController (`app/Modules/Sample/Controllers/SampleTabProfileController.php`).
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURAL CONNECTIONS (Called By / Calls):
 * - Manifest   : `app/Modules/Sample/Config/Module.php` (`$profileTabs`)
 * - Caller     : `Modules\ModuleMng\Libraries\ModuleUserTabsLibrary` (`getProfileTabsForUser`, `saveProfileTabForUser`)
 * - Model      : `SampleProfileModel` (`getProfileTabData`, `saveProfileTabData`)
 * - Validation : `SampleValidation::getProfileRules()`
 * - Views      :
 *   - HTML + Alpine.js : `app/Modules/Sample/Views/addtabs/profile/index.php`
 *   - Vue 3 (MPA)        : `app/Modules/Sample/Frontend/views/SampleTabProfile.vue`
 * -----------------------------------------------------------------------------
 */
final class SampleTabProfileController
{
    /**
     * Prepares data for the Sample (Hello World) inner profile/usermng view.
     *
     * @param int    $userId Target user ID
     * @param string $scope  Execution scope (`'profile'` or `'usermng'`)
     *
     * @return array<string, mixed>
     */
    public static function getData(int $userId, string $scope = 'profile'): array
    {
        return (new SampleProfileModel())->getProfileTabData($userId, $scope);
    }

    /**
     * Validates and persists posted form data from the Sample inner profile/usermng view.
     *
     * @param int                  $userId    Target user ID
     * @param array<string, mixed> $inputData Submitted form payload
     * @param string               $scope     Execution scope (`'profile'` or `'usermng'`)
     *
     * @return array{success: bool, code?: int, message: string, values?: array<string, mixed>, data?: array<string, mixed>}
     */
    public static function saveData(int $userId, array $inputData, string $scope = 'profile'): array
    {
        return (new SampleProfileModel())->saveProfileTabData($userId, $inputData, $scope);
    }
}

