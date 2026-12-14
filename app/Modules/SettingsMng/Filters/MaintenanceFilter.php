<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\SettingsMng\Libraries\SettingsStateLibrary;

/**
 * Platform Maintenance Mode Filter.
 *
 * Redirects non-privileged users without `settings.access` / `settings.action`
 * (or `superadmin`) to `/maintenance` while `Site.maintenanceMode` is enabled.
 */
final class MaintenanceFilter implements FilterInterface
{
    /**
     * Intercepts incoming requests when maintenance mode is active.
     *
     * @param RequestInterface  $request   Current HTTP request
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return ResponseInterface|void
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        $isSelfTest = is_cli() && ($arguments[0] ?? '') === 'selftest_maintenance';
        if (is_cli() && ! $isSelfTest) {
            return;
        }

        if ($isSelfTest && ($arguments[1] ?? '') === 'on') {
            $isMaintenance = true;
        } else {
            try {
                $isMaintenance = (bool) (setting('Site.maintenanceMode') ?? false);
            } catch (\Throwable $e) {
                return;
            }
        }

        if (! $isMaintenance) {
            return;
        }

        $uriPath = $request->getUri()->getPath();
        $uri     = HostProfileLibrary::normalizeRoutePath((string) $uriPath);

        // Safe public paths accessible during maintenance mode
        $allowedPatterns = [
            'maintenance',
            'login',
            'login/*',
            'auth/*',
            'forgot-password',
            'logout',
            'legal/*',
            'support/contact',
            'dist/*',
            'assets/*',
            'uploads/*',
            'favicon.ico',
            'favicon.svg',
            'switch-language*',
            'switch-engine*',
            'csp-report',
        ];

        foreach ($allowedPatterns as $pattern) {
            if ($pattern === $uri || fnmatch($pattern, $uri)) {
                return;
            }
        }

        // Allow logged-in users holding settings permissions or superadmin membership
        // without starting a PHP session on cookie-less guest requests (`[KI-21]`)
        $sessionCookie = (string) (config('Session')->cookieName ?: 'ci_session');
        $hasSession    = session_status() === PHP_SESSION_ACTIVE
            || ($request instanceof IncomingRequest && $sessionCookie !== '' && $request->getCookie($sessionCookie) !== null);

        if ($hasSession) {
            try {
                $auth = service('auth');
                if ($auth->loggedIn()) {
                    $user = $auth->user();
                    if ($user !== null && ! $user->isBanned() && ($user->inGroup('superadmin') || $user->can('settings.access') || $user->can('settings.action'))) {
                        return;
                    }
                }
            } catch (\Throwable $e) {
                // Fall through to maintenance response when DB or auth service is unavailable
            }
        }

        $wantsJson = ($request instanceof IncomingRequest) && (
            $request->isAJAX()
            || str_contains(strtolower($request->getHeaderLine('Accept')), 'application/json')
            || str_starts_with($uri, 'api/')
            || str_contains($uri, '/api/')
        );

        if ($wantsJson) {
            SettingsStateLibrary::syncRuntimeLocale($request);

            return service('response')
                ->noCache()
                ->setStatusCode(503)
                ->setHeader('Retry-After', '300')
                ->setJSON([
                    'status'  => 'error',
                    'success' => false,
                    'message' => lang('App.error_pages.maint_title'),
                ]);
        }

        return redirect()->to(site_url('maintenance'));
    }

    /**
     * No post-processing required after controller execution.
     *
     * @param RequestInterface  $request   Current HTTP request
     * @param ResponseInterface $response  Current HTTP response
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return void
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): void
    {
        // No post-response action needed
    }
}
