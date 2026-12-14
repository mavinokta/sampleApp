<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\SettingsMng\Libraries\SettingsStateLibrary;
use RuntimeException;

/**
 * CoreRuntimeFilter — Global Mandatory Core Integrity & Early Locale Bootstrap Filter.
 *
 * Runs in `Config\Filters::$required['before']` via `SettingsMng\Config\Registrar::Filters()`
 * so stock `app/Controllers/BaseController.php` remains 100% unmodified while guaranteeing
 * (even on unrouted 404 error responses):
 * 1. Mandatory 8 core modules are verified on disk before any vendor Shield controller, stateless
 *    API endpoint, or web controller executes.
 * 2. Active request and Language service locales are synchronized (`[KI-17]`) without starting
 *    a PHP session on cookie-less guest requests (`[KI-21]`).
 */
final class CoreRuntimeFilter implements FilterInterface
{
    /**
     * Verifies mandatory core modules and synchronizes runtime locale before controller execution.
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

        ModuleManager::verifyCoreModulesOrFail();

        if (! is_cli()) {
            SettingsStateLibrary::syncRuntimeLocale($request);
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
}
