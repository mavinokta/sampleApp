<?php

namespace Config;

use CodeIgniter\Autoloader\FileLocator;
use CodeIgniter\Config\BaseService;

/**
 * Services Configuration file.
 *
 * Services are simply other classes/libraries that the system uses
 * to do its job. This is used by CodeIgniter to allow the core of the
 * framework to be swapped out easily without affecting the usage within
 * the rest of your application.
 */
class Services extends BaseService
{
    /**
     * Override the default FileLocator with ModularFileLocator (from ModuleMng) so views,
     * helpers, and language files inside app/Modules/* are auto-discovered.
     * Falls back safely to CodeIgniter's native FileLocator if ModuleMng is not present.
     */
    public static function locator(bool $getShared = true)
    {
        if ($getShared) {
            if (empty(static::$instances['locator'])) {
                static::$instances['locator'] = static::locator(false);
            }

            return static::$mocks['locator'] ?? static::$instances['locator'];
        }

        $locatorFile = APPPATH . 'Modules/ModuleMng/Libraries/ModularFileLocator.php';
        if (is_file($locatorFile)) {
            require_once $locatorFile;

            return new \Modules\ModuleMng\Libraries\ModularFileLocator(static::autoloader());
        }

        return new FileLocator(static::autoloader());
    }
}
