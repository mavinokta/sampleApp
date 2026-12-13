<?php

declare(strict_types=1);

namespace Modules\LegalMng\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\LegalMng\Libraries\LegalRenderer;
use Modules\LegalMng\Models\LegalPageModel;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\SettingsMng\Libraries\HostProfileLibrary;

/**
 * LegalConsentFilter (`app/Modules/LegalMng/Filters/LegalConsentFilter.php`)
 *
 * Enforces server-side GDPR/KVKK terms acceptance (`accept_legal_terms === '1'`)
 * on `POST /register` (and `register/*`) whenever LegalMng is installed, enabled,
 * `requireRegisterConsent` policy is enabled, and active `show_in_register = 1`
 * legal pages exist — matching `LegalRenderer::injectIntoRegisterForm()`.
 */
final class LegalConsentFilter implements FilterInterface
{
    /**
     * Validates registration legal consent before Shield's RegisterController processes POST requests.
     *
     * @param RequestInterface $request   Current incoming HTTP request
     * @param array|null       $arguments Optional filter arguments
     *
     * @return ResponseInterface|null Redirect/JSON error when consent is missing, or null to proceed
     */
    public function before(RequestInterface $request, $arguments = null): ?ResponseInterface
    {
        if (strtolower($request->getMethod()) !== 'post') {
            return null;
        }

        if (! class_exists(ModuleManager::class)
            || ! ModuleManager::isInstalled('legalmng')
            || ! LegalRenderer::isEnabled()) {
            return null;
        }

        $locale = LegalRenderer::resolveLocale();

        try {
            $model    = new LegalPageModel();
            $policies = $model->getPolicySettings();
            if (empty($policies['requireRegisterConsent'])) {
                return null;
            }

            $registerPages = $model->getRegisterConsentPages($locale);
            if ($registerPages === []) {
                return null;
            }
        } catch (\Throwable $e) {
            log_message('error', '[LegalConsentFilter] Pre-check failed: ' . $e->getMessage());

            return null;
        }

        $accepted = $request instanceof IncomingRequest
            ? (string) ($request->getPost('accept_legal_terms') ?? '')
            : '';

        if ($accepted === '1') {
            return null;
        }

        if (function_exists('service')) {
            service('language')->setLocale($locale);
        }
        $message = lang('LegalMng.register_consent_required');

        $isAjaxOrJson = ($request instanceof IncomingRequest && $request->isAJAX())
            || str_contains(strtolower($request->getHeaderLine('Accept')), 'application/json');

        if ($isAjaxOrJson) {
            return service('response')
                ->noCache()
                ->setStatusCode(422)
                ->setJSON([
                    'success' => false,
                    'message' => $message,
                ]);
        }

        $rawPath  = (string) $request->getUri()->getPath();
        $cleanUri = class_exists(HostProfileLibrary::class)
            ? HostProfileLibrary::normalizeRoutePath($rawPath)
            : trim($rawPath, '/');
        $targetRoute = str_starts_with($cleanUri, 'auth/google/complete') ? 'auth/google/complete' : 'register';

        return redirect()->to(site_url($targetRoute))->withInput()->with('error', $message);
    }

    /**
     * Post-controller hook (unused by this filter).
     *
     * @param RequestInterface  $request   Current incoming HTTP request
     * @param ResponseInterface $response  Outgoing HTTP response
     * @param array|null        $arguments Optional filter arguments
     *
     * @return void
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): void
    {
    }
}
