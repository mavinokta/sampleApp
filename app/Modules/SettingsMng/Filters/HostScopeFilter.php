<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Filters;

use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\SettingsMng\Libraries\IpStrikeBoxLibrary;

/**
 * HostScopeFilter — Multi-Host / Subdomain Route Isolation Filter.
 *
 * Runs globally before web requests via `SettingsMng\Config\Registrar::Filters()`
 * and throws a native 404 (`PageNotFoundException`) when:
 * 1. the HTTP Host header is not a configured/allowed hostname,
 * 2. the URL path belongs to a module disallowed on the current host profile, or
 * 3. the routed Controller namespace (`Modules\{Folder}\Controllers\...`) belongs to a
 *    module disallowed on the current host profile (defense-in-depth against routes
 *    that are missing from a module's `routePrefixes` manifest).
 */
final class HostScopeFilter implements FilterInterface
{
    /**
     * Enforces subdomain module route isolation on HTTP web requests.
     *
     * @param RequestInterface  $request   Current HTTP request instance
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return ResponseInterface|void
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        if (is_cli()) {
            return;
        }

        $rawHost = method_exists($request, 'getServer') ? (string) $request->getServer('HTTP_HOST') : '';
        if ($rawHost !== '' && ! HostProfileLibrary::isRequestHostAllowed($rawHost)) {
            $this->logBlocked($request, 'host', $rawHost, '');

            throw PageNotFoundException::forPageNotFound();
        }

        $uri  = $request->getUri();
        $path = method_exists($uri, 'getRoutePath')
            ? (string) $uri->getRoutePath()
            : (method_exists($uri, 'getPath') ? (string) $uri->getPath() : '');

        if (! HostProfileLibrary::isRoutePathAllowedForHost($path) || ! $this->isRoutedControllerAllowed($path)) {
            $this->logBlocked($request, 'route', $rawHost, $path);

            throw PageNotFoundException::forPageNotFound();
        }
    }

    /**
     * Verifies the module that owns the routed Controller is allowed on the current host.
     * Public prefixes (`ALWAYS_ALLOWED_PREFIXES`) and non-module handlers (Shield, closures) pass.
     *
     * @param string $path Current route path
     * @return bool
     */
    private function isRoutedControllerAllowed(string $path): bool
    {
        if (HostProfileLibrary::resolveProfileForHost() === null) {
            return true;
        }

        $normPath = HostProfileLibrary::normalizeRoutePath($path);
        if ($normPath === 'menumng/api') {
            return true;
        }
        $firstSeg = (string) explode('/', $normPath, 2)[0];
        if (in_array($firstSeg, HostProfileLibrary::ALWAYS_ALLOWED_PREFIXES, true)) {
            return true;
        }

        $controller = '';
        try {
            $router     = service('router');
            $resolved   = is_object($router) && method_exists($router, 'controllerName') ? $router->controllerName() : '';
            $controller = is_string($resolved) ? $resolved : '';
        } catch (\Throwable $e) {
            $controller = '';
        }

        if (preg_match('/^\\\\?Modules\\\\([^\\\\]+)\\\\/i', $controller, $matches) !== 1) {
            return true;
        }

        $folder = strtolower($matches[1]);
        foreach (ModuleManager::getAllDiscoveredModules() as $modKey => $mod) {
            if (strtolower((string) ($mod['folder'] ?? $modKey)) === $folder) {
                return HostProfileLibrary::isModuleAllowedForHost((string) $modKey);
            }
        }

        // Unknown module namespace on a restricted host: fail closed
        return false;
    }

    /**
     * Writes a sanitized, rate-limited security log entry for a blocked request.
     * Uses the `error` level so entries are kept under the production Logger threshold (4),
     * and throttles to one entry per client IP + reason per minute to prevent log flooding.
     *
     * @param RequestInterface $request Current HTTP request instance
     * @param string           $reason  Block reason (`host` | `route`)
     * @param string           $rawHost Raw Host header value
     * @param string           $path    Requested route path
     * @return void
     */
    private function logBlocked(RequestInterface $request, string $reason, string $rawHost, string $path): void
    {
        $clean = static fn (string $v): string => substr((string) preg_replace('/[^\x20-\x7E]/', '?', $v), 0, 200);
        $ip    = method_exists($request, 'getIPAddress') ? (string) $request->getIPAddress() : '';

        if ($ip !== '') {
            IpStrikeBoxLibrary::recordStrike($ip, 'host_scope', $path !== '' ? $path : $rawHost);
        }

        try {
            if (! service('throttler')->check('hostscope_log_' . md5($ip . '|' . $reason), 1, MINUTE)) {
                return;
            }
        } catch (\Throwable $e) {
            return;
        }

        log_message('error', '[HostScope] Blocked {reason}: host="{host}" path="{path}" ip={ip}', [
            'reason' => $reason,
            'host'   => $clean($rawHost),
            'path'   => $clean($path),
            'ip'     => $clean($ip),
        ]);

        try {
            Events::trigger('security.host_blocked', [
                'ip'     => $clean($ip),
                'reason' => $reason,
                'host'   => $clean($rawHost),
                'path'   => $clean($path),
            ]);
        } catch (\Throwable $e) {
            // Never interrupt HostScope enforcement when an alert listener fails
        }
    }

    /**
     * Post-request hook (unused).
     *
     * @param RequestInterface  $request   Current HTTP request instance
     * @param ResponseInterface $response  Active HTTP response instance
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return void
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): void
    {
        // No post-response action needed
    }
}
