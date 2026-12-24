<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Config;

use CodeIgniter\Config\BaseService;
use Modules\SettingsMng\Services\RequestContext;

/**
 * CodeIgniter 4 Official Module Service Factory for the SettingsMng Module.
 *
 * Automatically discovered by `BaseService::buildServicesCache()` when `'services'`
 * is enabled in `Config\Modules::$aliases` (`service('requestcontext')`).
 */
final class Services extends BaseService
{
    /**
     * Returns the shared or new `RequestContext` instance for the current request lifecycle.
     *
     * @param bool $getShared Whether to return the shared per-request service instance
     *
     * @return RequestContext
     */
    public static function requestcontext(bool $getShared = true): RequestContext
    {
        if ($getShared) {
            return static::getSharedInstance('requestcontext');
        }

        return new RequestContext();
    }
}
