<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Filters;

use CodeIgniter\Events\Events;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\SettingsMng\Libraries\SettingsStateLibrary;

/**
 * Official CodeIgniter 4 Throttler Rate-Limiting Filter (`libraries/throttler.html`).
 *
 * Protects POST endpoints and public API routes against brute-force, flood, and DDoS bursts
 * using CodeIgniter 4's token-bucket `service('throttler')`.
 *
 * Usage in routes or `Config\Filters`:
 * - `'throttle'`           -> Default: 60 requests per 60 seconds (`MINUTE`) per client IP
 * - `'throttle:20,60'`     -> Custom: 20 requests per 60 seconds per client IP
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
     * Checks the client IP's token bucket before executing the controller action.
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

        $ipAddress = (string) ($request->getIPAddress() ?: '127.0.0.1');
        $bucketKey = 'throttle_' . $scope . '_' . md5($ipAddress);

        $throttler = service('throttler');

        if ($throttler->check($bucketKey, $capacity, $seconds) === false) {
            SettingsStateLibrary::syncRuntimeLocale($request);

            $retryAfter = max(1, (int) $throttler->getTokentime());
            $message    = lang('Settings.throttle.too_many_requests');
            $normPath   = HostProfileLibrary::normalizeRoutePath($request->getUri()->getPath());

            try {
                Events::trigger('security.throttle_exceeded', [
                    'ip'          => $ipAddress,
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

            $wantsJson = ($request instanceof IncomingRequest) && (
                $request->isAJAX()
                || str_contains(strtolower($request->getHeaderLine('Accept')), 'application/json')
                || str_starts_with($normPath, 'api/')
                || str_contains('/' . $normPath . '/', '/api/')
            );

            if ($wantsJson) {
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
}
