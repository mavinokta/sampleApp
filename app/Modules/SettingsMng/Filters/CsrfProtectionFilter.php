<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Security\Security;
use Modules\SettingsMng\Libraries\IpStrikeBoxLibrary;
use Modules\SettingsMng\Services\RequestContext;

/**
 * CsrfProtectionFilter — Official CI4 CSRF Filter Wrapper with Deterministic AJAX 403 Signal.
 *
 * Delegates verification to CodeIgniter's official `service('security')->verify($request)` and
 * preserves stock `CodeIgniter\Filters\CSRF` redirect/exception semantics for standard HTML forms.
 * For AJAX/JSON requests, returns a structured HTTP 403 JSON envelope with `X-CSRF-Rejected: 1`
 * and `error_code: CSRF_MISMATCH` so client interceptors retry strictly on verified CSRF failures
 * (never on WAF/proxy/RBAC 403s) and `$required['after']` security headers still execute.
 */
final class CsrfProtectionFilter implements FilterInterface
{
    /**
     * Verifies the incoming CSRF token and emits an explicit CSRF-mismatch signal on AJAX/JSON failures.
     *
     * @param RequestInterface  $request   Current HTTP request instance
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return ResponseInterface|null
     *
     * @throws SecurityException
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        /** @var Security $security */
        $security = service('security');

        try {
            $security->verify($request);
        } catch (SecurityException $e) {
            if (IpStrikeBoxLibrary::isCurrentActorAuthenticated()) {
                IpStrikeBoxLibrary::suppressStrikeForRequest();
            }

            if (RequestContext::current()->wantsJson($request)) {
                return service('response')
                    ->noCache()
                    ->setStatusCode(403)
                    ->setHeader('X-CSRF-Rejected', '1')
                    ->setJSON([
                        'status'       => 'error',
                        'success'      => false,
                        'error_code'   => 'CSRF_MISMATCH',
                        'csrfRejected' => true,
                        'message'      => $e->getMessage(),
                    ]);
            }

            if ($security->shouldRedirect()) {
                return redirect()->back()->with('error', $e->getMessage());
            }

            throw $e;
        }

        return null;
    }

    /**
     * Post-request hook (unused).
     *
     * @param RequestInterface  $request   Current HTTP request instance
     * @param ResponseInterface $response  Outgoing HTTP response instance
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return void
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): void
    {
        // No post-response action needed
    }
}
