<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\SettingsMng\Libraries\CspPolicyLibrary;

/**
 * CspFilter — Global Content-Security-Policy Header Injector & `/csp-report` Collector.
 *
 * Emits `Content-Security-Policy` or `Content-Security-Policy-Report-Only` based on
 * `CspPolicyLibrary::resolveMode()` and ingests rate-limited browser violation reports.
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

        $path = trim((string) preg_replace('#^/?index\.php/?#i', '', $request->getUri()->getPath()), '/');
        if ($path !== 'csp-report') {
            return null;
        }

        $ip = (string) ($request->getIPAddress() ?: '127.0.0.1');
        if (! service('throttler')->check('csp_report_' . md5($ip), 30, MINUTE)) {
            return service('response')->setStatusCode(429);
        }

        CspPolicyLibrary::recordViolationReport((string) $request->getBody(), $ip);

        return service('response')->setStatusCode(204);
    }

    /**
     * Attaches the configured `Content-Security-Policy` (or `-Report-Only`) header to responses.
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

        return $response;
    }
}
