<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\ModuleMng\Libraries\ModuleDiscoveryLibrary;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\SettingsMng\Libraries\SettingsStateLibrary;
use Modules\SettingsMng\Services\RequestContext;
use RuntimeException;

/**
 * CoreRuntimeFilter — Global Early Locale & Bootstrap Snapshot Filter.
 *
 * Runs in `Config\Filters::$required['before']` immediately after `ip_guard` via
 * `SettingsMng\Config\Registrar::Filters()` so stock `app/Controllers/BaseController.php`
 * remains 100% unmodified while guaranteeing (after banned/flood traffic is rejected):
 * 1. Bootstrap module/host JSON snapshots are self-healed post-discovery when missing or expired.
 * 2. Active request and Language service locales are synchronized (`[KI-17]`) without starting
 *    a PHP session on cookie-less guest requests (`[KI-21]`) or stateless asset/API endpoints.
 *
 * Disk-level mandatory 8-core-module integrity checks (`ModuleManager::verifyCoreModulesOrFail()`)
 * run at deploy/CLI time (`php spark app:check`, `app:install`, `ci4:audit`) rather than stat'ing
 * 8 manifest files on every HTTP request.
 */
final class CoreRuntimeFilter implements FilterInterface
{
    /**
     * Warms expired bootstrap snapshots and synchronizes runtime locale for accepted requests.
     *
     * @param RequestInterface  $request   Current HTTP or CLI request
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return void
     */
    public function before(RequestInterface $request, $arguments = null): void
    {
        if (! class_exists(ModuleManager::class)) {
            throw new RuntimeException('Core Integrity Error: Mandatory ModuleMng core module is missing.');
        }

        ModuleManager::ensureBootstrapEnabledMapReady();

        if (! is_cli()) {
            if (! ModuleDiscoveryLibrary::isDbUnavailableForRequest()) {
                HostProfileLibrary::refreshAllowedHostsCacheIfStale();
            }
            $ctx  = RequestContext::current();
            $path = $ctx->normalizedPath($request);
            if ($this->isStatelessAssetOrApiPath($path)) {
                $ctx->syncLightweightLocale($request);
            } else {
                SettingsStateLibrary::syncRuntimeLocale($request);
            }
        }
    }

    /**
     * Post-request hook (unused).
     *
     * @param RequestInterface  $request   Current HTTP or CLI request
     * @param ResponseInterface $response  Outgoing HTTP response
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return void
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): void
    {
        // No post-response action needed
    }

    /**
     * Identifies stateless asset, beacon, and Bearer API paths that must never acquire a PHP web session lock.
     *
     * @param string $path Normalized lowercase route path
     *
     * @return bool
     */
    private function isStatelessAssetOrApiPath(string $path): bool
    {
        if (in_array($path, ['favicon.svg', 'favicon.ico', 'csp-report'], true)) {
            return true;
        }

        return str_starts_with($path, 'i18n/') || str_starts_with($path, 'api/v1/');
    }
}
