<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\App;
use Modules\SettingsMng\Libraries\CspPolicyLibrary;
use Modules\SettingsMng\Libraries\HostProfileLibrary;

/**
 * CspFilter — Global Security Header (`CSP`, `HSTS`, `Permissions-Policy`, `COOP`, `CORP`) Injector and `/csp-report` Collector.
 *
 * Emits `Content-Security-Policy` or `Content-Security-Policy-Report-Only` based on
 * `CspPolicyLibrary::resolveMode()`, attaches `Strict-Transport-Security` over active HTTPS
 * when `Config\App::$forceGlobalSecureRequests` is enabled, sets `Permissions-Policy`,
 * `Cross-Origin-Opener-Policy`, and `Cross-Origin-Resource-Policy`, and ingests rate-limited reports.
 */
final class CspFilter implements FilterInterface
{
    /**
     * Intercepts `POST /csp-report` browser violation beacons before routing.
     *
     * @param RequestInterface         $request   Incoming HTTP request
     * @param array<int, string>|null  $arguments Optional filter arguments
     *
     * @return ResponseInterface|null
     */
    public function before(RequestInterface $request, $arguments = null): ?ResponseInterface
    {
        if (strtoupper($request->getMethod()) !== 'POST') {
            return null;
        }

        $path = HostProfileLibrary::normalizeRoutePath($request->getUri()->getPath());
        if ($path !== 'csp-report') {
            return null;
        }

        $ip = (string) ($request->getIPAddress() ?: '127.0.0.1');
        if (! service('throttler')->check('csp_report_' . md5($ip), 30, MINUTE)) {
            return service('response')->noCache()->setStatusCode(429);
        }

        CspPolicyLibrary::recordViolationReport((string) $request->getBody(), $ip);

        return service('response')->noCache()->setStatusCode(204);
    }

    /**
     * Attaches configured `Content-Security-Policy` (or `-Report-Only`), conditional HTTPS `HSTS`,
     * `Permissions-Policy`, `Cross-Origin-Opener-Policy`, and `Cross-Origin-Resource-Policy` headers.
     *
     * @param RequestInterface         $request   Incoming HTTP request
     * @param ResponseInterface        $response  Outgoing HTTP response
     * @param array<int, string>|null  $arguments Optional filter arguments
     *
     * @return ResponseInterface
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): ResponseInterface
    {
        $headerName = CspPolicyLibrary::resolveHeaderName();
        if (
            $headerName !== ''
            && ! $response->hasHeader('Content-Security-Policy')
            && ! $response->hasHeader('Content-Security-Policy-Report-Only')
        ) {
            $response->setHeader($headerName, CspPolicyLibrary::buildPolicyValue());
        }

        if (! $response->hasHeader('Permissions-Policy')) {
            $response->setHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=(), usb=()');
        }

        if (! $response->hasHeader('Cross-Origin-Opener-Policy')) {
            $response->setHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
        }

        if (! $response->hasHeader('Cross-Origin-Resource-Policy')) {
            $response->setHeader('Cross-Origin-Resource-Policy', 'same-origin');
        }

        $appConfig = config(App::class);
        if (
            $appConfig->forceGlobalSecureRequests === true
            && $request instanceof IncomingRequest
            && $request->isSecure()
            && ! $response->hasHeader('Strict-Transport-Security')
        ) {
            $response->setHeader('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
