<?php

namespace Config;

use CodeIgniter\Autoloader\FileLocator;
use CodeIgniter\Autoloader\FileLocatorCached;
use CodeIgniter\Autoloader\FileLocatorInterface;
use CodeIgniter\Config\BaseService;
use Modules\ModuleMng\Libraries\ModularFileLocator;

/**
 * Services Configuration file.
 *
 * Services are simply other classes/libraries that the system uses
 * to do its job. This is used by CodeIgniter to allow the core of the
 * framework to be swapped out easily without affecting the usage within
 * the rest of your application.
 *
 * This file holds any application-specific services, or service overrides
 * that you might need. For more examples, see the core Services file at
 * `system/Config/Services.php` and `system/Config/BaseService.php`.
 */
class Services extends BaseService
{
    /**
     * Overrides CodeIgniter's `BaseService::locator()` with `ModularFileLocator`
     * while preserving official `Config\Optimize::$locatorCacheEnabled` (`FileLocatorCached`)
     * wrapping and mock injection support (`concepts/services.html`, `concepts/autoloader.html`).
     *
     * @param bool $getShared Whether to return the shared service instance
     *
     * @return FileLocatorInterface
     */
    public static function locator(bool $getShared = true): FileLocatorInterface
    {
        if ($getShared) {
            if (! isset(static::$instances['locator'])) {
                $baseLocator  = static::locator(false);
                $cacheEnabled = class_exists(Optimize::class)
                    && (new Optimize())->locatorCacheEnabled;

                static::$instances['locator'] = ($cacheEnabled && $baseLocator instanceof FileLocator)
                    ? new FileLocatorCached($baseLocator)
                    : $baseLocator;
            }

            return static::$mocks['locator'] ?? static::$instances['locator'];
        }

        if (class_exists(ModularFileLocator::class)) {
            return new ModularFileLocator(static::autoloader());
        }

        return new FileLocator(static::autoloader());
    }
}
