<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Services;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Negotiate;
use CodeIgniter\HTTP\RequestInterface;
use Config\Services;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\ThemeMng\Libraries\LayoutViewData;
use Throwable;

/**
 * RequestContext — Unified Per-Request Context & Resolution Service (`DEBT-14`).
 *
 * Consolidates duplicated path normalization, JSON/AJAX negotiation, session/remember cookie
 * detection, UI locale synchronization (`Cookie::$prefix` aware, `lang` > `language` priority),
 * and Dual-Engine mode resolution into a single CodeIgniter 4 discovered service
 * (`service('requestcontext')`).
 *
 * Immutable HTTP request derivations (`normalizedPath`, `wantsJson`, `host`, cookie presence)
 * are memoized per `spl_object_id($request)` so normal web/worker requests compute each value
 * once while multi-request CLI self-tests automatically refresh whenever a new Request object
 * is passed.
 */
final class RequestContext
{
    /**
     * Object ID of the currently bound `RequestInterface` instance for memoized lookups.
     *
     * @var int|null
     */
    private ?int $boundRequestId = null;

    /**
     * Memoized normalized relative route path for the bound request.
     *
     * @var string|null
     */
    private ?string $memoNormalizedPath = null;

    /**
     * Memoized JSON expectation flag for the bound request.
     *
     * @var bool|null
     */
    private ?bool $memoWantsJson = null;

    /**
     * Memoized normalized HTTP hostname for the bound request.
     *
     * @var string|null
     */
    private ?string $memoHost = null;

    /**
     * Memoized session-cookie presence flag for the bound request.
     *
     * @var bool|null
     */
    private ?bool $memoHasSessionCookie = null;

    /**
     * Memoized session-or-remember-cookie presence flag for the bound request.
     *
     * @var bool|null
     */
    private ?bool $memoHasSessionOrAuthCookie = null;

    /**
     * Returns the shared `RequestContext` service instance (`service('requestcontext')`).
     *
     * @return self
     */
    public static function current(): self
    {
        if (function_exists('service')) {
            try {
                $svc = service('requestcontext');
                if ($svc instanceof self) {
                    return $svc;
                }
            } catch (Throwable $e) {
                // Fall back to fresh instance if service discovery is unavailable
            }
        }

        return new self();
    }

    /**
     * Resets the shared `requestcontext` service instance (safe for Worker Mode & CLI tests).
     *
     * @return void
     */
    public static function reset(): void
    {
        try {
            Services::resetSingle('requestcontext');
        } catch (Throwable $e) {
            // Ignore when Services container is not initialized
        }
    }

    /**
     * Clears memoized per-request properties on this instance.
     *
     * @return void
     */
    public function resetMemo(): void
    {
        $this->boundRequestId              = null;
        $this->memoNormalizedPath          = null;
        $this->memoWantsJson               = null;
        $this->memoHost                    = null;
        $this->memoHasSessionCookie        = null;
        $this->memoHasSessionOrAuthCookie  = null;
    }

    /**
     * Normalizes an arbitrary URI path string by decoding percent sequences (3 passes),
     * unifying slashes, stripping subdirectory `Config\App::$baseURL` prefixes, and removing
     * repeated leading `index.php` segments.
     *
     * @param string $rawPath Raw request path or route path
     *
     * @return string Clean lowercase path without leading/trailing slashes
     */
    public static function normalizePathString(string $rawPath): string
    {
        $decoded = $rawPath;
        for ($i = 0; $i < 3; $i++) {
            $next = rawurldecode($decoded);
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
        }

        $clean = str_replace('\\', '/', $decoded);
        $clean = (string) preg_replace('#/+#', '/', $clean);
        $clean = strtolower(trim($clean, '/'));

        while ($clean === 'index.php' || str_starts_with($clean, 'index.php/')) {
            $clean = $clean === 'index.php' ? '' : ltrim(substr($clean, strlen('index.php/')), '/');
        }

        try {
            $baseUrl  = function_exists('config') ? (string) (config('App')->baseURL ?? '') : '';
            $basePath = strtolower(trim((string) (parse_url($baseUrl, PHP_URL_PATH) ?? ''), '/'));
            if ($basePath !== '' && ($clean === $basePath || str_starts_with($clean, $basePath . '/'))) {
                $clean = $clean === $basePath ? '' : ltrim(substr($clean, strlen($basePath)), '/');
            }
        } catch (Throwable $e) {
            // Preserve normalized path when App config is unavailable
        }

        while ($clean === 'index.php' || str_starts_with($clean, 'index.php/')) {
            $clean = $clean === 'index.php' ? '' : ltrim(substr($clean, strlen('index.php/')), '/');
        }

        return $clean;
    }

    /**
     * Returns the normalized lowercase route path for the active or supplied request.
     *
     * @param RequestInterface|null $request Optional explicit request instance
     *
     * @return string
     */
    public function normalizedPath(?RequestInterface $request = null): string
    {
        $req = $this->resolveRequest($request);
        if ($req === null) {
            return '';
        }

        $this->bindRequest($req);
        if ($this->memoNormalizedPath !== null) {
            return $this->memoNormalizedPath;
        }

        $rawPath                  = (string) $req->getUri()->getPath();
        $this->memoNormalizedPath = self::normalizePathString($rawPath);

        return $this->memoNormalizedPath;
    }

    /**
     * Determines whether the active or supplied HTTP request expects a JSON response.
     *
     * Honors CI4 `IncomingRequest::isAJAX()`, `IncomingRequest::is('json')`, API route paths
     * (`api`, `api/...`, `.../api/...`, `.../api`), and strict RFC-7231 `Accept` media negotiation
     * via a fresh `Negotiate` instance (avoiding shared-service staleness across tests/workers).
     *
     * @param RequestInterface|null $request Optional explicit request instance
     *
     * @return bool
     */
    public function wantsJson(?RequestInterface $request = null): bool
    {
        $req = $this->resolveRequest($request);
        if (! ($req instanceof IncomingRequest)) {
            return false;
        }

        $this->bindRequest($req);
        if ($this->memoWantsJson !== null) {
            return $this->memoWantsJson;
        }

        if ($req->isAJAX() || $req->is('json')) {
            $this->memoWantsJson = true;

            return true;
        }

        $normPath = $this->normalizedPath($req);
        if (
            $normPath === 'api'
            || str_starts_with($normPath, 'api/')
            || str_contains('/' . $normPath . '/', '/api/')
            || str_ends_with('/' . $normPath, '/api')
        ) {
            $this->memoWantsJson = true;

            return true;
        }

        $accept = strtolower($req->getHeaderLine('Accept'));
        if ($accept !== '' && str_contains($accept, 'json')) {
            $negotiated = (new Negotiate($req))->media(['text/html', 'application/json'], true);
            if ($negotiated === 'application/json') {
                $this->memoWantsJson = true;

                return true;
            }
            if (str_contains($accept, '+json') && ! str_contains($accept, 'text/html')) {
                $this->memoWantsJson = true;

                return true;
            }
        }

        $this->memoWantsJson = false;

        return false;
    }

    /**
     * Returns the normalized lowercase hostname for the active or supplied request.
     *
     * @param RequestInterface|null $request Optional explicit request instance
     *
     * @return string
     */
    public function host(?RequestInterface $request = null): string
    {
        $req = $this->resolveRequest($request);
        if ($req !== null) {
            $this->bindRequest($req);
            if ($this->memoHost !== null) {
                return $this->memoHost;
            }
        }

        $resolved = '';
        try {
            $rawHost = ($req !== null && method_exists($req, 'getServer')) ? (string) $req->getServer('HTTP_HOST') : '';
            $norm    = HostProfileLibrary::normalizeHost($rawHost);
            if ($norm !== '') {
                $resolved = $norm;
            }
        } catch (Throwable $e) {
            $resolved = '';
        }

        if ($resolved === '') {
            try {
                $baseUrl  = (string) (config('App')->baseURL ?? '');
                $resolved = HostProfileLibrary::normalizeHost($baseUrl);
            } catch (Throwable $e) {
                $resolved = '';
            }
        }

        if ($req !== null) {
            $this->memoHost = $resolved;
        }

        return $resolved;
    }

    /**
     * Checks whether a PHP session is already active or the incoming request carries a session cookie
     * (`Config\Session::$cookieName`, unprefixed per CI4 `BaseHandler`).
     *
     * @param RequestInterface|null $request Optional explicit request instance
     *
     * @return bool
     */
    public function hasSessionCookie(?RequestInterface $request = null): bool
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }

        $req = $this->resolveRequest($request);
        if (! ($req instanceof IncomingRequest)) {
            return false;
        }

        $this->bindRequest($req);
        if ($this->memoHasSessionCookie !== null) {
            return $this->memoHasSessionCookie;
        }

        $result = false;
        try {
            $sessionCookieName = (string) (config('Session')->cookieName ?? 'ci_session');
            $result            = $sessionCookieName !== '' && $req->getCookie($sessionCookieName) !== null;
        } catch (Throwable $e) {
            $result = false;
        }

        $this->memoHasSessionCookie = $result;

        return $result;
    }

    /**
     * Checks whether execution runs under CLI, has an active PHP session, or carries a session
     * or Shield remember-me cookie so cookie-less guest HTTP visits stay 100% session-free (`[KI-21]`).
     *
     * @param RequestInterface|null $request Optional explicit request instance
     *
     * @return bool
     */
    public function hasSessionOrAuthCookie(?RequestInterface $request = null): bool
    {
        if (is_cli() || session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }

        $req = $this->resolveRequest($request);
        if (! ($req instanceof IncomingRequest)) {
            return false;
        }

        $this->bindRequest($req);
        if ($this->memoHasSessionOrAuthCookie !== null) {
            return $this->memoHasSessionOrAuthCookie;
        }

        if ($this->hasSessionCookie($req)) {
            $this->memoHasSessionOrAuthCookie = true;

            return true;
        }

        $result = false;
        try {
            $cookiePrefix   = (string) (setting('Cookie.prefix') ?? config('Cookie')->prefix ?? '');
            $authSessionCfg = (array) (setting('Auth.sessionConfig') ?? config('Auth')->sessionConfig ?? []);
            $rawRemember    = (string) ($authSessionCfg['rememberCookieName'] ?? 'remember');
            $prefixedRem    = $cookiePrefix . $rawRemember;

            if ($prefixedRem !== '' && $req->getCookie($prefixedRem) !== null) {
                $result = true;
            } elseif ($rawRemember !== '' && $req->getCookie($rawRemember) !== null) {
                $result = true;
            }
        } catch (Throwable $e) {
            $result = false;
        }

        $this->memoHasSessionOrAuthCookie = $result;

        return $result;
    }

    /**
     * Resolves the active UI locale using a single canonical priority across filters, controllers,
     * layouts, and event listeners (`override` -> `session('lang') ?? session('language')` ->
     * prefixed/unprefixed `language` cookie -> `Site.defaultLanguage`), without starting a session
     * on cookie-less guest requests.
     *
     * @param RequestInterface|null $request          Optional explicit request instance
     * @param string|null           $explicitOverride Optional explicit locale override
     *
     * @return string Normalized lowercase locale code
     */
    public function resolveLocale(?RequestInterface $request = null, ?string $explicitOverride = null): string
    {
        $policy      = $this->readLocalePolicy();
        $defaultLang = $policy['default'];
        $allowSwitch = $policy['allowSwitch'];
        $supported   = $policy['supported'];

        if ($explicitOverride !== null && trim($explicitOverride) !== '') {
            $explicit = strtolower(trim($explicitOverride));
            if (preg_match('/^[a-z]{2,5}$/', $explicit) === 1 && in_array($explicit, $supported, true)) {
                return $explicit;
            }

            return $defaultLang;
        }

        if (! $allowSwitch) {
            return $defaultLang;
        }

        $req         = $this->resolveRequest($request);
        $sessionLang = '';
        $cookieLang  = '';

        try {
            $canReadSession = session_status() === PHP_SESSION_ACTIVE
                || (! is_cli() && ! headers_sent() && $this->hasSessionCookie($req));
            if ($canReadSession) {
                $session     = session();
                $sessionLang = strtolower(trim((string) ($session->get('lang') ?? $session->get('language') ?? '')));
            }
        } catch (Throwable $e) {
            $sessionLang = '';
        }

        if ($req instanceof IncomingRequest) {
            $cookieLang = $this->readLanguageCookie($req);
        }

        $candidate = $sessionLang !== '' ? $sessionLang : $cookieLang;
        if ($candidate !== '' && preg_match('/^[a-z]{2,5}$/', $candidate) === 1 && in_array($candidate, $supported, true)) {
            return $candidate;
        }

        return $defaultLang;
    }

    /**
     * Resolves and synchronizes the active locale into both `IncomingRequest` and `service('language')`.
     *
     * @param RequestInterface|null $request          Optional explicit request instance
     * @param string|null           $explicitOverride Optional explicit locale override
     *
     * @return string Active synchronized locale code
     */
    public function syncLocale(?RequestInterface $request = null, ?string $explicitOverride = null): string
    {
        $policy    = $this->readLocalePolicy();
        $resolved  = $this->resolveLocale($request, $explicitOverride);
        $req       = $this->resolveRequest($request);
        $supported = $policy['supported'];

        try {
            if ($req instanceof IncomingRequest) {
                $validLocales = array_values(array_unique(array_merge(['en', 'tr'], $supported)));
                $req->setValidLocales($validLocales)->setLocale($resolved);
            }
            if (function_exists('service')) {
                service('language')->setLocale($resolved);
            }
        } catch (Throwable $e) {
            // Keep resolved locale string even if request or language service is unavailable
        }

        return $resolved;
    }

    /**
     * Synchronizes a safe locale for early short-circuit responses (`429` IP ban / flood limit)
     * without querying the database (`setting()`) or starting a PHP session on cookieless guests.
     *
     * @param RequestInterface|null $request Optional explicit request instance
     *
     * @return string Active synchronized locale code (`tr`, `en`, or `de`)
     */
    public function syncLightweightLocale(?RequestInterface $request = null): string
    {
        $supported = ['tr', 'en', 'de'];
        $candidate = '';

        if (session_status() === PHP_SESSION_ACTIVE) {
            try {
                $session   = session();
                $candidate = strtolower(trim((string) ($session->get('lang') ?? $session->get('language') ?? '')));
            } catch (Throwable $e) {
                $candidate = '';
            }
        }

        $req = $this->resolveRequest($request);
        if ($candidate === '' && $req instanceof IncomingRequest) {
            $candidate = $this->readLanguageCookie($req);
        }

        $resolved = in_array($candidate, $supported, true) ? $candidate : 'tr';

        try {
            if ($req instanceof IncomingRequest) {
                $req->setValidLocales($supported)->setLocale($resolved);
            }
            if (function_exists('service')) {
                service('language')->setLocale($resolved);
            }
        } catch (Throwable $e) {
            // Keep resolved locale string even if request or language service is unavailable
        }

        return $resolved;
    }

    /**
     * Resolves the active Dual-Engine mode (`html` or `vue`) honoring hybrid HTML fallback,
     * `Site.defaultEngine`, `Site.allowEngineSwitch`, and `Site.supportedEngines`.
     *
     * @param string|null           $explicitOverride Optional explicit engine override
     * @param RequestInterface|null $request          Optional explicit request instance
     *
     * @return string `'html'` or `'vue'`
     */
    public function resolveEngine(?string $explicitOverride = null, ?RequestInterface $request = null): string
    {
        if (class_exists(LayoutViewData::class) && LayoutViewData::isHybridFallbackActive()) {
            return 'html';
        }

        $defaultEngine = 'html';
        $allowSwitch   = true;
        $supported     = ['html', 'vue'];

        try {
            if (function_exists('setting')) {
                $rawDefault    = strtolower(trim((string) (setting('Site.defaultEngine') ?? 'html')));
                $defaultEngine = in_array($rawDefault, ['html', 'vue'], true) ? $rawDefault : 'html';
                $allowSwitch   = (bool) (setting('Site.allowEngineSwitch') ?? true);
                $rawSup        = (array) (setting('Site.supportedEngines') ?? ['html', 'vue']);
                $cleanSup      = array_values(array_unique(array_filter(
                    array_map(static fn (mixed $e): string => strtolower(trim((string) $e)), $rawSup),
                    static fn (string $e): bool => in_array($e, ['html', 'vue'], true)
                )));
                $supported     = $cleanSup !== [] ? $cleanSup : [$defaultEngine];
                if (! in_array($defaultEngine, $supported, true)) {
                    $defaultEngine = $supported[0];
                }
            }
        } catch (Throwable $e) {
            // Preserve safe defaults when Settings storage is unavailable
        }

        if (! $allowSwitch) {
            return $defaultEngine;
        }

        $rawCandidate = '';
        if ($explicitOverride !== null && trim($explicitOverride) !== '') {
            $rawCandidate = $explicitOverride;
        } else {
            try {
                if (is_cli() || session_status() === PHP_SESSION_ACTIVE || $this->hasSessionCookie($request)) {
                    $rawCandidate = (string) (session()->get('frontend_engine') ?? '');
                }
            } catch (Throwable $e) {
                $rawCandidate = '';
            }
        }

        $candidate = strtolower(trim($rawCandidate));

        return in_array($candidate, $supported, true) ? $candidate : $defaultEngine;
    }

    /**
     * Reads Central Site Settings locale policy with safe defaults during DB outages.
     *
     * @return array{default: string, allowSwitch: bool, supported: list<string>}
     */
    private function readLocalePolicy(): array
    {
        $defaultLang = 'tr';
        $allowSwitch = true;
        $supported   = ['tr', 'en', 'de'];

        try {
            if (function_exists('setting')) {
                $rawDef = strtolower(trim((string) (setting('Site.defaultLanguage') ?? 'tr')));
                if ($rawDef !== '' && preg_match('/^[a-z]{2,5}$/', $rawDef) === 1) {
                    $defaultLang = $rawDef;
                }
                $allowSwitch = (bool) (setting('Site.allowLanguageSwitch') ?? true);
                $rawSup      = (array) (setting('Site.supportedLanguages') ?? ['tr', 'en', 'de']);
                $cleanSup    = array_values(array_unique(array_filter(
                    array_map(static fn (mixed $v): string => strtolower(trim((string) $v)), $rawSup),
                    static fn (string $v): bool => preg_match('/^[a-z]{2,5}$/', $v) === 1
                )));
                if ($cleanSup !== []) {
                    $supported = $cleanSup;
                }
            }
        } catch (Throwable $e) {
            // Preserve safe defaults during early bootstrap or DB outages
        }

        if (! in_array($defaultLang, $supported, true)) {
            array_unshift($supported, $defaultLang);
        }

        return [
            'default'     => $defaultLang,
            'allowSwitch' => $allowSwitch,
            'supported'   => $supported,
        ];
    }

    /**
     * Reads the `language` cookie from the given request while honoring `Config\Cookie::$prefix`.
     *
     * @param IncomingRequest $request Active HTTP request instance
     *
     * @return string Lowercase cookie value or empty string
     */
    private function readLanguageCookie(IncomingRequest $request): string
    {
        try {
            $prefix = (string) (config('Cookie')->prefix ?? '');
            if ($prefix !== '') {
                $prefixed = $request->getCookie($prefix . 'language');
                if (is_string($prefixed) && trim($prefixed) !== '') {
                    return strtolower(trim($prefixed));
                }
            }
            $plain = $request->getCookie('language');

            return is_string($plain) ? strtolower(trim($plain)) : '';
        } catch (Throwable $e) {
            return '';
        }
    }

    /**
     * Resolves the explicit or global active request instance safely.
     *
     * @param RequestInterface|null $request Optional explicit request
     *
     * @return RequestInterface|null
     */
    private function resolveRequest(?RequestInterface $request): ?RequestInterface
    {
        if ($request !== null) {
            return $request;
        }

        if (! function_exists('service')) {
            return null;
        }

        try {
            $svc = service('request');

            return $svc instanceof RequestInterface ? $svc : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Binds memoized request fields to `$request` and resets them when the Request object changes.
     *
     * @param RequestInterface $request Active request instance
     *
     * @return void
     */
    private function bindRequest(RequestInterface $request): void
    {
        $reqId = spl_object_id($request);
        if ($this->boundRequestId !== $reqId) {
            $this->resetMemo();
            $this->boundRequestId = $reqId;
        }
    }
}
