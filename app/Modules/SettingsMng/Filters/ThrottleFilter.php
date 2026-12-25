<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Filters;

use CodeIgniter\Events\Events;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Session\Handlers\FileHandler;
use Modules\SettingsMng\Libraries\IpStrikeBoxLibrary;
use Modules\SettingsMng\Services\RequestContext;

/**
 * Official CodeIgniter 4 Throttler Rate-Limiting Filter (`libraries/throttler.html`).
 *
 * Protects POST endpoints and public API routes against brute-force, flood, and DDoS bursts
 * using CodeIgniter 4's token-bucket `service('throttler')`.
 *
 * Subject keying (`C10`):
 * - Scoped route buckets (`'throttle:20,60,usermng_write'`) run after Shield `'session'` (or `'tokens'`)
 *   and key authenticated actors by user ID (`throttle_{scope}_u{id}`) without starting new sessions
 *   on cookie-less guest requests (`[KI-21]`), preventing shared office/NAT false positives.
 * - Global `POST` method buckets (`'throttle'`) and unauthenticated route buckets remain IP-keyed
 *   via `IpStrikeBoxLibrary::subjectKey()` (IPv4 exact, IPv6 `/64` prefix) and grant a
 *   `GLOBAL_NAT_MULTIPLIER` (`5x`) ceiling strictly to requests carrying a verified authenticated session.
 */
final class ThrottleFilter implements FilterInterface
{
    /**
     * Default maximum number of requests allowed per bucket window.
     *
     * @var int
     */
    public const DEFAULT_CAPACITY = 60;

    /**
     * Default bucket refill window in seconds.
     *
     * @var int
     */
    public const DEFAULT_SECONDS  = MINUTE;

    /**
     * Capacity multiplier applied to the shared IP global POST bucket for verified authenticated NAT traffic.
     *
     * @var int
     */
    public const GLOBAL_NAT_MULTIPLIER = 5;

    /**
     * Checks the actor's or client IP's token bucket before executing the controller action.
     *
     * @param RequestInterface  $request   Current HTTP request
     * @param list<string>|null $arguments Optional `[capacity, seconds, bucketScope]` parameters
     *
     * @return ResponseInterface|void Returns HTTP 429 when rate limit is exceeded
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        // Do not throttle automated CLI spark self-tests unless explicitly testing the filter with 'selftest_throttle'
        if (is_cli() && ($arguments[2] ?? '') !== 'selftest_throttle') {
            return;
        }

        $capacity = isset($arguments[0]) && (int) $arguments[0] > 0
            ? (int) $arguments[0]
            : self::DEFAULT_CAPACITY;

        $seconds = isset($arguments[1]) && (int) $arguments[1] > 0
            ? (int) $arguments[1]
            : self::DEFAULT_SECONDS;

        $scope = isset($arguments[2]) && trim((string) $arguments[2]) !== ''
            ? trim((string) $arguments[2])
            : 'global';

        $ipAddress     = (string) ($request->getIPAddress() ?: '127.0.0.1');
        $isScopedRoute = $scope !== 'global';
        $actorId       = $this->resolveAuthenticatedActorId($request, $isScopedRoute);

        if ($isScopedRoute && $actorId > 0) {
            $subjectType = 'user';
            $bucketKey   = 'throttle_' . $scope . '_u' . $actorId;
        } else {
            $subjectType = 'ip';
            $bucketKey   = 'throttle_' . $scope . '_' . IpStrikeBoxLibrary::subjectKey($ipAddress);
            if (! $isScopedRoute && $this->hasVerifiedAuthenticatedSession($request, $actorId)) {
                $capacity *= self::GLOBAL_NAT_MULTIPLIER;
            }
        }

        $throttler = service('throttler');

        if ($throttler->check($bucketKey, $capacity, $seconds) === false) {
            $ctx = RequestContext::current();
            $ctx->syncLocale($request);

            $retryAfter = max(1, (int) $throttler->getTokentime());
            $message    = lang('Settings.throttle.too_many_requests');
            $normPath   = $ctx->normalizedPath($request);

            try {
                Events::trigger('security.throttle_exceeded', [
                    'ip'          => $ipAddress,
                    'subject'     => $subjectType,
                    'user_id'     => $actorId > 0 ? $actorId : null,
                    'scope'       => $scope,
                    'path'        => $normPath,
                    'capacity'    => $capacity,
                    'retry_after' => $retryAfter,
                ]);
            } catch (\Throwable $e) {
                // Never block rate-limit response when an alert listener fails
            }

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
     * Resolves an already-authenticated Shield actor ID without starting a new PHP session (`[KI-21]`).
     *
     * @param RequestInterface $request       Current HTTP request
     * @param bool             $isScopedRoute True when running on a route-level bucket after auth filters
     *
     * @return int Authenticated user ID, or `0` for guest / pending-2FA / unverified requests
     */
    private function resolveAuthenticatedActorId(RequestInterface $request, bool $isScopedRoute): int
    {
        if (! function_exists('auth')) {
            return 0;
        }

        if (session_status() === PHP_SESSION_ACTIVE || is_cli()) {
            try {
                if (auth('session')->loggedIn()) {
                    return max(0, (int) (auth('session')->id() ?? 0));
                }
            } catch (\Throwable $e) {
                return 0;
            }
        }

        if ($isScopedRoute && $request->hasHeader('Authorization')) {
            try {
                if (auth('tokens')->loggedIn()) {
                    return max(0, (int) (auth('tokens')->id() ?? 0));
                }
            } catch (\Throwable $e) {
                return 0;
            }
        }

        return 0;
    }

    /**
     * Checks whether a global POST request belongs to a verified authenticated session (for NAT tolerance)
     * without starting a PHP session or trusting forged session cookies.
     *
     * @param RequestInterface $request Current HTTP request
     * @param int              $actorId Resolved active session actor ID (`> 0` when already logged in)
     *
     * @return bool
     */
    private function hasVerifiedAuthenticatedSession(RequestInterface $request, int $actorId): bool
    {
        if ($actorId > 0) {
            return true;
        }

        if (session_status() === PHP_SESSION_ACTIVE || ! ($request instanceof IncomingRequest)) {
            return false;
        }

        try {
            $sessionCfg = config('Session');
            $cookieName = (string) ($sessionCfg->cookieName ?: 'ci_session');
            $cookieVal  = $cookieName !== '' ? (string) ($request->getCookie($cookieName) ?? '') : '';
            if (preg_match('/\A[0-9a-f]{32}\z/', $cookieVal) !== 1) {
                return false;
            }

            if (($sessionCfg->driver ?? '') === FileHandler::class) {
                $rawSavePath = trim((string) ($sessionCfg->savePath ?? ''));
                if ($rawSavePath === '') {
                    $rawSavePath = trim((string) ini_get('session.save_path'));
                }
                $savePath    = rtrim($rawSavePath !== '' ? $rawSavePath : (WRITEPATH . 'session'), '/\\');
                $ipPrefix    = ! empty($sessionCfg->matchIP) ? md5((string) $request->getIPAddress()) : '';
                $sessionFile = $savePath . DIRECTORY_SEPARATOR . $cookieName . $ipPrefix . $cookieVal;

                return is_file($sessionFile);
            }

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
