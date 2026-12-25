<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\RoleMng\Libraries\RoleAccessPolicyLibrary;
use Modules\SettingsMng\Libraries\SudoModeLibrary;
use Modules\SettingsMng\Services\RequestContext;

/**
 * SudoFilter — Official CodeIgniter 4 Declarative Sudo Mode Route Filter (`incoming/filters.html`).
 *
 * Placed at the end of destructive route filter chains (`['custom_permission:...', 'session', 'throttle:...', 'sudo']`)
 * so authenticated actors must hold an active short-lived Sudo Mode confirmation window (or supply a valid
 * inline `sudo_password` / `sudoPassword` verified after rate-limiting) before controller execution.
 *
 * Emits the standardized HTTP 428 `SUDO_REQUIRED` JSON envelope with synchronized CSRF headers for
 * AJAX / Vue 3 MPA clients, or redirects HTML form submissions back to a verified same-origin URL
 * with a localized flash error.
 */
final class SudoFilter implements FilterInterface
{
    /**
     * Verifies Sudo Mode confirmation or inline password re-authentication before controller execution.
     *
     * @param RequestInterface  $request   Current HTTP request
     * @param list<string>|null $arguments Optional filter arguments
     *
     * @return ResponseInterface|null Returns HTTP 428 JSON or redirect response when unconfirmed
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        $payload   = $this->extractPayload($request);
        $inlinePwd = SudoModeLibrary::resolveInlinePassword($payload);

        if (SudoModeLibrary::ensureConfirmedOrVerify($inlinePwd)) {
            return null;
        }

        $ctx = RequestContext::current();
        $ctx->syncLocale($request);

        if ($ctx->wantsJson($request)) {
            $hash                 = csrf_hash();
            $body                 = SudoModeLibrary::requiredPayload();
            $body['csrfName']     = csrf_token();
            $body['csrfHash']     = $hash;
            $body['csrfToken']    = $hash;

            return service('response')
                ->noCache()
                ->setStatusCode(428)
                ->setHeader(csrf_header(), $hash)
                ->setJSON($body);
        }

        $normPath     = $ctx->normalizedPath($request);
        $firstSegment = trim((string) explode('/', $normPath, 2)[0]);
        $fallbackUrl  = $firstSegment !== '' ? site_url($firstSegment) : site_url('/');
        $rawPrevUrl   = (string) previous_url();
        $rawPrevHost  = (string) (parse_url($rawPrevUrl, PHP_URL_HOST) ?? '');
        $redirectUrl  = RoleAccessPolicyLibrary::resolveSafeReturnUrl(
            $rawPrevHost !== '' ? $rawPrevUrl : '',
            $fallbackUrl
        );

        return redirect()->to($redirectUrl)->withInput()->with('error', lang('Settings.sec_policy.sudo_required'));
    }

    /**
     * Post-request hook (unused).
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
     * Reads JSON object or form POST parameters without consuming or breaking downstream controller reads.
     *
     * @param RequestInterface $request Current HTTP request
     *
     * @return array<string, mixed>
     */
    private function extractPayload(RequestInterface $request): array
    {
        if (! ($request instanceof IncomingRequest)) {
            return [];
        }

        if ($request->is('json')) {
            try {
                $json = $request->getJSON(true);

                return is_array($json) ? $json : [];
            } catch (HTTPException $e) {
                return [];
            }
        }

        $post = $request->getPost();

        return is_array($post) ? $post : [];
    }
}
