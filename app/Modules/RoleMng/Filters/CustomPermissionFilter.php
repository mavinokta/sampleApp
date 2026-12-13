<?php

declare(strict_types=1);

namespace Modules\RoleMng\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\RoleMng\Libraries\RoleAccessPolicyLibrary;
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
        $relPath        = RoleAccessPolicyLibrary::normalizeRelativeAppPath($request->getUri()->getPath());
        $normalizedPath = '/' . $relPath;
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
                && $relPath !== ltrim((string) route_to('login'), '/')
                && ! str_ends_with($normalizedPath, '/csrf')
                && ! str_ends_with($normalizedPath, '/state')
                && ! str_contains($normalizedPath, '/group-users/')
                && ! str_ends_with($normalizedPath, '/permission-users')
                && ! str_ends_with($normalizedPath, '/countries')
                && ! str_contains($normalizedPath, '/cities/')
                && ! str_contains($normalizedPath, '/states/')
                && ! str_ends_with($normalizedPath, '/exportData')
                && ! str_contains($normalizedPath, '/google/')
                && ! str_contains($normalizedPath, '/switch-engine/')
                && ! str_contains($normalizedPath, '/switch-language/')
                && ! str_contains($normalizedPath, '/api/')
                && ! str_ends_with($normalizedPath, '/api')
            ) {
                session()->setTempdata('beforeLoginUrl', current_url(), 300);
            }

            return redirect()->to(site_url('login'));
        }

        $user           = $auth->user();
        $actions        = function_exists('setting') ? (array) (setting('Auth.actions') ?? []) : [];
        $registerAction = (string) ($actions['register'] ?? '');
        $hasActivator   = $registerAction !== '' && str_contains($registerAction, 'Activator');
        $isBlockedUser  = $user === null
            || $user->isBanned()
            || (! $user->active && ! $hasActivator);
        if ($isBlockedUser) {
            if ($user !== null) {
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

        $fallbackUrl   = (string) (config('Auth')->permissionDeniedRedirect() ?? site_url('/'));
        $rawPrevUrl    = (string) previous_url();
        $rawPrevHost   = (string) (parse_url($rawPrevUrl, PHP_URL_HOST) ?? '');
        $redirectUrl   = RoleAccessPolicyLibrary::resolveSafeReturnUrl($rawPrevHost !== '' ? $rawPrevUrl : '', $fallbackUrl);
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
                        'success'    => false,
                        'error_code' => 'FORBIDDEN',
                        'message'    => lang('RoleMng.no_permission'),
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
            $sessionCookie = (string) (config('Session')->cookieName ?: 'ci_session');
            $hasSession    = session_status() === PHP_SESSION_ACTIVE
                || ($request instanceof IncomingRequest && $sessionCookie !== '' && $request->getCookie($sessionCookie) !== null);
            $sessionLang   = $hasSession ? (session()->get('lang') ?? session()->get('language')) : null;

            $lang = ! $allowLangSw
                ? $defaultLang
                : (string) ($sessionLang ?? ($cookieLang ?? $defaultLang));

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
