<?php

declare(strict_types=1);

namespace Modules\Profile\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\Profile\Libraries\UserDeviceTracker;

/**
 * DeviceSessionFilter
 *
 * Enforces immediate remote device-session revocation before controller execution.
 * Skips CLI commands, guest/authentication paths, cookie-less visits, and pending
 * 2FA/activation flows so anonymous caching and Shield auth actions remain intact.
 */
final class DeviceSessionFilter implements FilterInterface
{
    /**
     * Checks whether the current authenticated browser session has been remotely revoked.
     *
     * @param RequestInterface       $request   Incoming HTTP request
     * @param array<int, mixed>|null $arguments Optional filter arguments
     *
     * @return ResponseInterface|null HTTP 401 JSON or login redirect when revoked, null otherwise
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        if ((function_exists('is_cli') && is_cli()) || ! ($request instanceof IncomingRequest)) {
            return null;
        }

        if (class_exists(ModuleManager::class) && ! ModuleManager::isInstalled('profile')) {
            return null;
        }

        $path = $this->normalizePath($request->getUri()->getPath());
        if ($this->shouldSkipPath($path)) {
            return null;
        }

        $cookieName = (string) (config('Session')->cookieName ?: 'ci_session');
        if (empty($request->getCookie($cookieName))) {
            return null;
        }

        $sessionField = (string) (config('Auth')->sessionConfig['field'] ?? 'user');
        if (! session()->has($sessionField)) {
            return null;
        }

        $sessionAuth = auth('session')->getAuthenticator();
        if (method_exists($sessionAuth, 'isPending') && $sessionAuth->isPending()) {
            return null;
        }

        $userId         = (int) (auth()->id() ?? 0);
        $authUser       = auth()->user();
        $actions        = function_exists('setting') ? (array) (setting('Auth.actions') ?? []) : [];
        $registerAction = (string) ($actions['register'] ?? '');
        $hasActivator   = $registerAction !== '' && str_contains($registerAction, 'Activator');
        $isBlocked      = $authUser !== null
            && ($authUser->isBanned() || (! $authUser->active && ! $hasActivator));

        if ($isBlocked) {
            auth()->logout();
        } elseif ($userId <= 0 || UserDeviceTracker::verifyAndTouchCurrentDevice($userId, false)) {
            return null;
        }

        $this->syncActiveLocale($request);
        $response = service('response');
        $response->noCache();

        if ($request->isAJAX()
            || $request->is('json')
            || str_contains(strtolower($request->getHeaderLine('Accept')), 'application/json')
        ) {
            return $response->setStatusCode(401)->setJSON([
                'success'    => false,
                'error_code' => 'SESSION_REVOKED',
                'message'    => lang('Profile.please_login'),
                'redirect'   => site_url('login'),
            ]);
        }

        return redirect()->to(site_url('login'))->with('error', lang('Profile.please_login'));
    }

    /**
     * After-filter hook (no-op).
     *
     * @param RequestInterface       $request   Incoming HTTP request
     * @param ResponseInterface      $response  Outgoing HTTP response
     * @param array<int, mixed>|null $arguments Optional filter arguments
     *
     * @return ResponseInterface|null
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    /**
     * Synchronizes the Language service with session/cookie or site default locale
     * before returning filter-level localized error messages (`LNG-04`).
     *
     * @param IncomingRequest $request Incoming HTTP request instance
     *
     * @return void
     */
    private function syncActiveLocale(IncomingRequest $request): void
    {
        try {
            $defaultLang   = function_exists('setting') ? (string) (setting('Site.defaultLanguage') ?? 'tr') : 'tr';
            $allowLangSw   = function_exists('setting') ? (bool) (setting('Site.allowLanguageSwitch') ?? true) : true;
            $supportedLang = function_exists('setting') ? (array) (setting('Site.supportedLanguages') ?? ['tr', 'en']) : ['tr', 'en'];
            $cookieLang    = $request->getCookie('language');
            $sessionCookie = (string) (config('Session')->cookieName ?: 'ci_session');
            $hasSession    = session_status() === PHP_SESSION_ACTIVE
                || ($sessionCookie !== '' && $request->getCookie($sessionCookie) !== null);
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

    /**
     * Normalizes request paths, decodes percent-encoding, strips subdirectory `baseURL` prefix,
     * and removes repeated leading `index.php` segments.
     *
     * @param string $rawPath Raw URI path
     *
     * @return string Normalized lowercase path without leading/trailing slashes
     */
    private function normalizePath(string $rawPath): string
    {
        $decoded = $rawPath;
        for ($i = 0; $i < 3; $i++) {
            $next = rawurldecode($decoded);
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
        }

        $basePath = rtrim((string) (parse_url(site_url('/'), PHP_URL_PATH) ?? ''), '/');
        $normPath = '/' . ltrim($decoded, '/');
        if ($basePath !== '' && ($normPath === $basePath || str_starts_with($normPath, $basePath . '/'))) {
            $normPath = substr($normPath, strlen($basePath)) ?: '/';
        }

        $path = strtolower(trim($normPath, '/'));
        while ($path === 'index.php' || str_starts_with($path, 'index.php/')) {
            $path = $path === 'index.php' ? '' : ltrim(substr($path, 10), '/');
        }

        return trim($path, '/');
    }

    /**
     * Checks whether the normalized path bypasses device-session verification.
     *
     * @param string $path Normalized lowercase URI path
     *
     * @return bool
     */
    private function shouldSkipPath(string $path): bool
    {
        $exactPaths = ['', 'login', 'register', 'logout', 'forgot-password', 'sifremi-unuttum', 'csp-report', 'maintenance', 'support/contact'];
        if (in_array($path, $exactPaths, true)) {
            return true;
        }

        foreach (['login/', 'register/', 'auth/', 'legal/', 'landing/', 'support/contact/', 'api/v1/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
