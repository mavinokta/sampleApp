<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Session\Handlers\FileHandler;
use Modules\ModuleMng\Libraries\ModuleDiscoveryLibrary;
use Modules\SettingsMng\Libraries\IpStrikeBoxLibrary;
use Modules\SettingsMng\Libraries\SecurityPolicyLibrary;
use Modules\SettingsMng\Services\RequestContext;

/**
 * IpGuardFilter — Global Auto-Ban Gate, GET Flood Ceiling & Security Response Tracker.
 *
 * Executes at the start (`before`) and end (`after`) of web requests via
 * `SettingsMng\Config\Registrar::Filters()` to:
 * 1. Short-circuit temporarily banned IPs (`IpStrikeBoxLibrary::isBlocked`) with HTTP 429 + `Retry-After`.
 * 2. Record Honeypot strikes on public authentication POST endpoints before CodeIgniter's `Honeypot` aborts.
 * 3. Enforce a global per-IP dynamic PHP `GET` rate limit (`GET_RATE_CAPACITY` per minute).
 * 4. Record `403` and `404` strikes in `after()` and shutdown hooks when exception rendering bypasses `after()`.
 */
final class IpGuardFilter implements FilterInterface
{
    /**
     * Maximum dynamic PHP `GET` requests permitted per IP per minute.
     *
     * @var int
     */
    public const GET_RATE_CAPACITY = 180;

    /**
     * Route prefixes protected by CI4 Honeypot bot traps on POST requests.
     *
     * @var list<string>
     */
    private const HONEYPOT_POST_PATHS = [
        'login',
        'register',
        'forgot-password',
    ];

    /**
     * Tracks whether the shutdown fallback listener was already registered in this PHP process.
     *
     * @var bool
     */
    private static bool $shutdownRegistered = false;

    /**
     * Active client IP for the currently executing request (cleared in `after()` and `post_system`).
     *
     * @var string
     */
    private static string $activeRequestIp = '';

    /**
     * Active normalized path for the currently executing request (cleared in `after()` and `post_system`).
     *
     * @var string
     */
    private static string $activeRequestPath = '';

    /**
     * Resets per-request shutdown tracking context (safe for FrankenPHP Worker Mode between requests).
     *
     * @return void
     */
    public static function resetRequestContext(): void
    {
        self::$activeRequestIp   = '';
        self::$activeRequestPath = '';
    }

    /**
     * Enforces active IP bans, Honeypot strike capture, and global GET throttling before routing.
     *
     * @param RequestInterface  $request   Current HTTP request
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return ResponseInterface|void
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        $isSelfTest = is_cli() && ($arguments[0] ?? '') === 'selftest_ip_guard';
        if (is_cli() && ! $isSelfTest) {
            return;
        }

        IpStrikeBoxLibrary::resetRequestFlag();

        $ctx  = RequestContext::current();
        $ip   = (string) ($request->getIPAddress() ?: '127.0.0.1');
        $path = $ctx->normalizedPath($request);

        $ban = IpStrikeBoxLibrary::isBlocked($ip);
        if ($ban !== null) {
            $isSuperAdminRecovery = $ctx->hasSessionCookie($request)
                && $this->isRecoveryPath($path)
                && IpStrikeBoxLibrary::isCurrentActorExemptSuperadmin();

            if (! $isSuperAdminRecovery) {
                return $this->buildTooManyRequestsResponse($request, (int) ($ban['retry_after'] ?? 60), true);
            }
        }

        if ($request instanceof IncomingRequest && strtolower($request->getMethod()) === 'post' && $this->isHoneypotPath($path)) {
            try {
                if (service('honeypot')->hasContent($request)) {
                    IpStrikeBoxLibrary::recordStrike($ip, 'honeypot', '/' . $path, $isSelfTest);
                }
            } catch (\Throwable $e) {
            }
        }

        if (strtoupper($request->getMethod()) === 'GET') {
            try {
                $policy    = SecurityPolicyLibrary::getPolicy();
                $getLimit  = (int) ($policy['globalGetLimitPerMinute'] ?? self::GET_RATE_CAPACITY);
                $bucketKey = $this->resolveGetThrottleBucketKey($request, $ip);
                $throttler = service('throttler');
                if ($throttler->check($bucketKey, $getLimit, MINUTE) === false) {
                    $retryAfter = max(1, (int) $throttler->getTokentime());

                    return $this->buildTooManyRequestsResponse($request, $retryAfter, false);
                }
            } catch (\Throwable $e) {
            }
        }

        self::$activeRequestIp   = $ip;
        self::$activeRequestPath = $path;

        if (! is_cli() && ! self::$shutdownRegistered) {
            self::$shutdownRegistered = true;
            register_shutdown_function(static function (): void {
                $shutdownIp   = self::$activeRequestIp;
                $shutdownPath = self::$activeRequestPath;
                if ($shutdownIp === '' || IpStrikeBoxLibrary::hasRecordedStrikeForRequest()) {
                    return;
                }

                try {
                    $statusCode = service('response')->getStatusCode();
                    if ($statusCode === 403) {
                        IpStrikeBoxLibrary::recordStrike($shutdownIp, 'http_403', '/' . $shutdownPath);
                    } elseif ($statusCode === 404) {
                        IpStrikeBoxLibrary::recordStrike($shutdownIp, 'http_404', '/' . $shutdownPath);
                    }
                } catch (\Throwable $e) {
                }
            });
        }
    }

    /**
     * Records IP strikes for non-exception 403 and 404 responses emitted by filters or controllers.
     *
     * @param RequestInterface  $request   Current HTTP request
     * @param ResponseInterface $response  Outgoing HTTP response
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return void
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): void
    {
        self::resetRequestContext();

        if (is_cli() || IpStrikeBoxLibrary::hasRecordedStrikeForRequest()) {
            return;
        }

        $statusCode = $response->getStatusCode();
        if ($statusCode !== 403 && $statusCode !== 404) {
            return;
        }

        $ip     = (string) ($request->getIPAddress() ?: '127.0.0.1');
        $norm   = RequestContext::current()->normalizedPath($request);
        $path   = '/' . $norm;
        $reason = $statusCode === 403 ? 'http_403' : 'http_404';

        IpStrikeBoxLibrary::recordStrike($ip, $reason, $path);
    }

    /**
     * Resolves the global `GET` rate-limit bucket key without starting a PHP session (`[KI-21]`, `[A1]`).
     *
     * Keys active authenticated actors by user ID (`throttle_get_global_u{id}`), isolates verified
     * existing `FileHandler` browser sessions behind shared office NATs (`throttle_get_global_s_{hash}`),
     * and falls back to IPv4 / IPv6 `/64` subject keying for guests and forged cookies.
     *
     * @param RequestInterface $request Current HTTP request
     * @param string           $ip      Client IP address
     *
     * @return string
     */
    private function resolveGetThrottleBucketKey(RequestInterface $request, string $ip): string
    {
        if (function_exists('auth')) {
            try {
                $hasActiveSession = session_status() === PHP_SESSION_ACTIVE;
                if (! $hasActiveSession && is_cli()) {
                    $sessField        = (string) (config('Auth')->sessionConfig['field'] ?? 'user');
                    $hasActiveSession = session()->get($sessField) !== null;
                }
                if ($hasActiveSession && auth('session')->loggedIn()) {
                    $actorId = max(0, (int) (auth('session')->id() ?? 0));
                    if ($actorId > 0) {
                        return 'throttle_get_global_u' . $actorId;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        if (session_status() !== PHP_SESSION_ACTIVE && $request instanceof IncomingRequest) {
            try {
                $sessionCfg = config('Session');
                if (($sessionCfg->driver ?? '') === FileHandler::class) {
                    $cookieName = (string) ($sessionCfg->cookieName ?: 'ci_session');
                    $cookieVal  = $cookieName !== '' ? (string) ($request->getCookie($cookieName) ?? '') : '';
                    if (preg_match('/\A[0-9a-f]{32}\z/', $cookieVal) === 1) {
                        $rawSavePath = trim((string) ($sessionCfg->savePath ?? ''));
                        if ($rawSavePath === '') {
                            $rawSavePath = trim((string) ini_get('session.save_path'));
                        }
                        $savePath    = rtrim($rawSavePath !== '' ? $rawSavePath : (WRITEPATH . 'session'), '/\\');
                        $ipPrefix    = ! empty($sessionCfg->matchIP) ? md5((string) $request->getIPAddress()) : '';
                        $sessionFile = $savePath . DIRECTORY_SEPARATOR . $cookieName . $ipPrefix . $cookieVal;
                        if (is_file($sessionFile)) {
                            return 'throttle_get_global_s_' . md5($cookieVal);
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        return 'throttle_get_global_' . IpStrikeBoxLibrary::subjectKey($ip);
    }

    /**
     * Checks whether the normalized path is a superadmin IP-ban recovery endpoint
     * (core `settings`/`login`/`logout` or an active module's `banRecoveryPrefixes`).
     *
     * @param string $path Normalized lowercase route path without leading slash
     *
     * @return bool
     */
    private function isRecoveryPath(string $path): bool
    {
        if (str_starts_with($path, 'settings') || str_starts_with($path, 'login') || str_starts_with($path, 'logout')) {
            return true;
        }

        foreach (ModuleDiscoveryLibrary::getActiveManifestPrefixes('banRecoveryPrefixes') as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks whether the normalized URI path is covered by authentication Honeypot trapping.
     *
     * @param string $path Normalized route path without leading slash
     *
     * @return bool
     */
    private function isHoneypotPath(string $path): bool
    {
        if (in_array($path, self::HONEYPOT_POST_PATHS, true)) {
            return true;
        }

        return str_starts_with($path, 'login/') || str_starts_with($path, 'register/') || str_starts_with($path, 'auth/a/');
    }

    /**
     * Builds a standardized HTTP 429 JSON or localized plain/HTML response with `Retry-After`.
     *
     * @param RequestInterface $request    Current HTTP request
     * @param int              $retryAfter Remaining cooldown duration in seconds
     * @param bool             $isAutoBan  True when caused by IP Strike Box, false for GET flood limit
     *
     * @return ResponseInterface
     */
    private function buildTooManyRequestsResponse(RequestInterface $request, int $retryAfter, bool $isAutoBan): ResponseInterface
    {
        $ctx = RequestContext::current();
        $ctx->syncLightweightLocale($request, false);

        $minutes = max(1, (int) ceil($retryAfter / 60));
        $message = $isAutoBan
            ? lang('Settings.throttle.ip_temporarily_blocked', [$minutes])
            : lang('Settings.throttle.too_many_requests');

        $response = service('response')
            ->noCache()
            ->setStatusCode(429)
            ->setHeader('Retry-After', (string) $retryAfter);

        if ($ctx->wantsJson($request)) {
            return $response->setJSON([
                'status'     => 'error',
                'success'    => false,
                'message'    => $message,
                'retryAfter' => $retryAfter,
            ]);
        }

        return $response->setBody($message);
    }
}
