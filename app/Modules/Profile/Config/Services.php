<?php

declare(strict_types=1);

namespace Modules\Profile\Config;

use CodeIgniter\Config\BaseService;
use CodeIgniter\Database\ConnectionInterface;
use Modules\Profile\Services\LocationService;
use Modules\Profile\Services\ProfileService;

/**
 * CodeIgniter 4 Official Module Service Factory for the Profile Module.
 *
 * Automatically discovered by `BaseService::buildServicesCache()` when `'services'`
 * is enabled in `Config\Modules::$aliases` (`service('profileService')` and `service('locationService')`).
 */
final class Services extends BaseService
{
    /**
     * Returns the shared or new instance of `ProfileService`.
     *
     * @param bool $getShared Whether to return a shared singleton instance.
     *
     * @return ProfileService
     */
    public static function profileService(bool $getShared = true): ProfileService
    {
        if ($getShared) {
            return static::getSharedInstance('profileService');
        }

        return new ProfileService();
    }

    /**
     * Returns the shared or new instance of `LocationService`.
     *
     * @param ConnectionInterface|null $db        Optional database connection override for DI/testing.
     * @param bool                     $getShared Whether to return a shared singleton instance.
     *
     * @return LocationService
     */
    public static function locationService(?ConnectionInterface $db = null, bool $getShared = true): LocationService
    {
        if ($getShared) {
            return static::getSharedInstance('locationService', $db);
        }

        return new LocationService($db);
    }
}
