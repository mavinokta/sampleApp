<?php

declare(strict_types=1);

namespace Modules\RoleMng\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\SettingsMng\Libraries\IpStrikeBoxLibrary;

/**
 * Custom Permission Filter (CodeIgniter Shield 1.4+ & Dual-Engine API/HTML Compatible).
 *
 * Redirects unauthorized web requests back to the previous page with a flash error message,
 * or returns a standard HTTP 401/403 JSON payload for Vue 3 SPA and AJAX (`/api/*`) requests.
 */
final class CustomPermissionFilter implements FilterInterface
{
    /**
     * Verifies session authentication, 2FA/ban status, and required Shield permissions before controller execution.
     *
     * @param RequestInterface  $request   Current HTTP request
     * @param list<string>|null $arguments Required permission keys
     *
     * @return ResponseInterface|void
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        $normalizedPath = '/' . trim($request->getUri()->getPath(), '/');
        $acceptHeader   = $request instanceof IncomingRequest ? strtolower($request->getHeaderLine('Accept')) : '';
        $isApiOrAjax    = ($request instanceof IncomingRequest && $request->isAJAX())
            || str_contains($acceptHeader, 'application/json')
            || str_starts_with($normalizedPath, '/api/')
            || str_contains($normalizedPath, '/api/')
            || str_ends_with($normalizedPath, '/api');

        $auth = auth();

        // Redirect pending 2FA or email-activation logins back to the Shield action screen before session checks
        try {
            $sessionAuthenticator = auth('session')->getAuthenticator();
            if ($sessionAuthenticator->isPending()) {
                $routeShow  = route_to('auth-action-show');
                $pendingUrl = (is_string($routeShow) && $routeShow !== '')
                    ? site_url(ltrim($routeShow, '/'))
                    : site_url('auth/a/show');

                if ($isApiOrAjax) {
                    $this->syncActiveLocale($request);

                    return service('response')
                        ->noCache()
                        ->setStatusCode(401)
                        ->setJSON([
                            'success'  => false,
                            'message'  => lang('RoleMng.session_expired'),
                            'redirect' => $pendingUrl,
                        ]);
                }

                return redirect()->to($pendingUrl);
            }
        } catch (\Throwable $e) {
            // Continue with standard authentication check when session authenticator cannot resolve pending state
        }

        // Redirect unauthenticated users to the login page (or return HTTP 401 JSON for API/AJAX requests)
        if (! $auth->loggedIn()) {
            if ($isApiOrAjax) {
                $this->syncActiveLocale($request);

                return service('response')
                    ->noCache()
                    ->setStatusCode(401)
                    ->setJSON([
                        'success'  => false,
                        'message'  => lang('RoleMng.session_expired'),
                        'redirect' => site_url('login'),
                    ]);
            }

            if (
                strtoupper($request->getMethod()) === 'GET'
                && uri_string() !== ltrim((string) route_to('login'), '/')
                && ! str_ends_with($normalizedPath, '/csrf')
            ) {
                session()->setTempdata('beforeLoginUrl', current_url(), 300);
            }

            return redirect()->to(site_url('login'));
        }

        $user = $auth->user();
        if ($user === null || $user->isBanned()) {
            if ($user !== null && $user->isBanned()) {
                $auth->logout();
            }

            if ($isApiOrAjax) {
                $this->syncActiveLocale($request);

                return service('response')
                    ->noCache()
                    ->setStatusCode(401)
                    ->setJSON([
                        'success'  => false,
                        'message'  => lang('RoleMng.session_expired'),
                        'redirect' => site_url('login'),
                    ]);
            }

            return redirect()->to(site_url('login'));
        }

        // Verify permission arguments if provided
        if (empty($arguments)) {
            return;
        }

        $previousUrl  = trim((string) previous_url());
        $fallbackUrl  = (string) (config('Auth')->permissionDeniedRedirect() ?? base_url());
        $redirectUrl  = (
            $previousUrl !== ''
            && $this->isSameOriginUrl($previousUrl)
            && rtrim($previousUrl, '/') !== rtrim(current_url(), '/')
        ) ? $previousUrl : $fallbackUrl;
        $permissions   = $arguments;
        $hasPermission = false;

        // Check single or multiple permissions via official Shield Authorizable::can()
        foreach ($permissions as $permission) {
            if ($user->can($permission)) {
                $hasPermission = true;
                break;
            }
        }

        // Return HTTP 403 JSON for API/AJAX or redirect back with flash error for web requests
        if (! $hasPermission) {
            $this->syncActiveLocale($request);
            IpStrikeBoxLibrary::recordStrike(
                (string) $request->getIPAddress(),
                'http_403',
                $normalizedPath
            );

            if ($isApiOrAjax) {
                return service('response')
                    ->noCache()
                    ->setStatusCode(403)
                    ->setJSON([
                        'success' => false,
                        'message' => lang('RoleMng.no_permission'),
                    ]);
            }

            session()->setFlashdata('error', lang('RoleMng.no_permission'));

            return redirect()->to($redirectUrl);
        }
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

    /**
     * Verifies that a candidate redirect URL belongs to the same HTTP/HTTPS origin as this site.
     *
     * @param string $url Candidate URL from `previous_url()`
     *
     * @return bool True when scheme, host, and normalized port match `site_url('/')`
     */
    private function isSameOriginUrl(string $url): bool
    {
        $targetParts = parse_url($url);
        $baseParts   = parse_url(site_url('/'));
        if (! is_array($targetParts) || ! is_array($baseParts)) {
            return false;
        }

        $scheme = strtolower((string) ($targetParts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $targetHost = strtolower((string) ($targetParts['host'] ?? ''));
        $baseHost   = strtolower((string) ($baseParts['host'] ?? ''));
        if ($targetHost === '' || $baseHost === '' || $targetHost !== $baseHost) {
            return false;
        }

        $targetPort = (int) ($targetParts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $baseScheme = strtolower((string) ($baseParts['scheme'] ?? 'http'));
        $basePort   = (int) ($baseParts['port'] ?? ($baseScheme === 'https' ? 443 : 80));

        return $targetPort === $basePort;
    }

    /**
     * Synchronizes the Language service with the user's session/cookie or site default locale
     * before rendering filter-level localized error responses prior to `BaseController::initController()`.
     *
     * @param RequestInterface $request Current HTTP request instance
     *
     * @return void
     */
    private function syncActiveLocale(RequestInterface $request): void
    {
        try {
            $defaultLang   = function_exists('setting') ? (string) (setting('Site.defaultLanguage') ?? 'tr') : 'tr';
            $allowLangSw   = function_exists('setting') ? (bool) (setting('Site.allowLanguageSwitch') ?? true) : true;
            $supportedLang = function_exists('setting') ? (array) (setting('Site.supportedLanguages') ?? ['tr', 'en']) : ['tr', 'en'];
            $cookieLang    = $request instanceof IncomingRequest ? $request->getCookie('language') : null;

            $lang = ! $allowLangSw
                ? $defaultLang
                : (string) (session()->get('lang') ?? session()->get('language') ?? ($cookieLang ?? $defaultLang));

            if (! in_array($lang, $supportedLang, true)) {
                $lang = $defaultLang;
            }

            if ($lang !== '' && function_exists('service')) {
                service('language')->setLocale($lang);
            }
        } catch (\Throwable $e) {
            // Keep default locale on early bootstrap errors
        }
    }
}
