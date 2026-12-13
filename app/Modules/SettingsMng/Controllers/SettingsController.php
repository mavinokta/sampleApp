<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\MenuMng\Models\MenuModel;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\SettingsMng\Libraries\SecurityPolicyLibrary;
use Modules\SettingsMng\Libraries\SettingsHealthService;
use Modules\SettingsMng\Libraries\SettingsStateLibrary;
use Modules\SettingsMng\Libraries\TelegramAlertLibrary;
use Modules\SettingsMng\Libraries\SudoModeLibrary;
use Modules\SettingsMng\Validation\SettingsValidation;
use Modules\ThemeMng\Libraries\PublicLayoutContextLibrary;
use Psr\Log\LoggerInterface;

/**
 * SettingsController (Central Site Settings Controller)
 *
 * -----------------------------------------------------------------------------
 * ARCHITECTURAL CONNECTIONS:
 * - Routes: `app/Modules/SettingsMng/Config/Routes.php` (`/settings/*`)
 * - Libraries: `SettingsStateLibrary`, `SettingsHealthService`, `HostProfileLibrary`,
 *              `SecurityPolicyLibrary`, `SudoModeLibrary`
 * - Validation: `Modules\SettingsMng\Validation\SettingsValidation`
 * - Views (HTML + Alpine.js): `app/Modules/SettingsMng/Views/settings/index.php`
 * - Views (Vue 3 MPA): `app/Modules/SettingsMng/Frontend/views/SiteSettings.vue`
 * -----------------------------------------------------------------------------
 */
final class SettingsController extends BaseController
{
    /**
     * View root folder name.
     *
     * @var string
     */
    protected string $viewFolder = 'settings';

    /**
     * Settings database health diagnostics service instance.
     *
     * @var SettingsHealthService
     */
    protected SettingsHealthService $healthService;

    /**
     * Initializes controller dependencies.
     *
     * @param RequestInterface  $request  Incoming HTTP request
     * @param ResponseInterface $response Active HTTP response
     * @param LoggerInterface   $logger   PSR-3 logger instance
     *
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);
        $this->healthService = new SettingsHealthService();
    }

    /**
     * Returns the current CSRF token details as JSON (`GET /settings/csrf`).
     *
     * @return ResponseInterface
     */
    public function csrf(): ResponseInterface
    {
        $name = csrf_token();
        $hash = csrf_hash();

        return $this->response->noCache()->setJSON([
            'success'    => true,
            'tokenName'  => $name,
            'headerName' => csrf_header(),
            'hash'       => $hash,
            'csrfName'   => $name,
            'csrfHash'   => $hash,
        ]);
    }

    /**
     * Renders the Central Site Settings main screen (Dual-Engine: HTML + Vue 3 MPA).
     *
     * @return ResponseInterface|string
     */
    public function index(): ResponseInterface|string
    {
        $user = auth()->user();
        if (! $user?->can('settings.access')) {
            return redirect()->to(site_url('/dashboard'))->with('error', lang('Settings.no_access'));
        }

        $this->response->noCache();
        $payload  = $this->buildViewPayload($user);
        $pageData = array_merge($payload, [
            'title'         => lang('Settings.title'),
            'viewFolder'    => $this->viewFolder,
            'subViewFolder' => 'main',
        ]);

        return $this->render("Modules\\SettingsMng\\Views\\{$this->viewFolder}\\index", $pageData);
    }

    /**
     * Validates and saves standard POST form submissions from the HTML + Alpine.js engine.
     *
     * @return ResponseInterface
     */
    public function save(): ResponseInterface
    {
        if (! auth()->user()?->can('settings.action')) {
            return redirect()->to(site_url('/dashboard'))->with('error', lang('Settings.no_save_access'));
        }

        $rawPost          = $this->request->getPost() ?: [];
        $expectedHash     = trim((string) ($rawPost['expected_snapshot_hash'] ?? ''));
        $currentSettings  = SettingsStateLibrary::getSiteSettings();
        $currentHash      = SettingsStateLibrary::computeSettingsHash($currentSettings);
        if ($expectedHash !== '' && ! hash_equals($currentHash, $expectedHash)) {
            return redirect()->back()->with('error', lang('Settings.conflict_err'));
        }

        $normalized       = SettingsValidation::normalizeInput($rawPost);
        $allowedLanding   = array_keys(ModuleManager::getLandingOptions());
        $allowedLanguages = array_column(SettingsStateLibrary::getAvailableLanguages(), 'code') ?: ['tr', 'en'];

        if (! $this->validateData($normalized, SettingsValidation::rules($allowedLanding, $allowedLanguages))) {
            $errors = $this->validator->getErrors();

            return redirect()->back()
                ->withInput()
                ->with('errors', $errors)
                ->with('error', implode(' ', $errors));
        }

        SettingsStateLibrary::persistSettings($normalized);

        $activeTab  = trim((string) $this->request->getPost('active_tab'));
        $validTabs  = ['general', 'appearance', 'security', 'telegram', 'health', 'hosts', 'audit'];
        $redirectTo = site_url('/settings') . (in_array($activeTab, $validTabs, true) ? ('?tab=' . $activeTab) : '');

        return redirect()->to($redirectTo)->with('message', lang('Settings.saved_success'));
    }

    /**
     * Returns current site settings, landing options, and role-gated diagnostics as JSON (`GET /settings/api`).
     *
     * @return ResponseInterface
     */
    public function apiGet(): ResponseInterface
    {
        $user = auth()->user();
        if (! $user?->can('settings.access')) {
            return $this->forbiddenJson(lang('Settings.unauthorized'));
        }

        return $this->response->noCache()->setJSON(array_merge(
            ['success' => true],
            $this->buildViewPayload($user)
        ));
    }

    /**
     * Clears CI4, module, host, security, menu caches, and PHP OPcache (`POST /settings/clear-cache`).
     *
     * @return ResponseInterface
     */
    public function clearCache(): ResponseInterface
    {
        if (! auth()->user()?->can('settings.action')) {
            if ($this->wantsJsonResponse()) {
                return $this->forbiddenJson(lang('Settings.no_save_access'));
            }

            return redirect()->to(site_url('/settings'))->with('error', lang('Settings.no_save_access'));
        }

        SettingsStateLibrary::flushAllSystemCaches();
        SettingsStateLibrary::logSettingsDiff(['cache' => 'cached'], ['cache' => 'cleared']);

        if ($this->wantsJsonResponse()) {
            $healthService = $this->healthService ?? new SettingsHealthService();
            $hash          = csrf_hash();

            return $this->response
                ->noCache()
                ->setHeader('X-CSRF-TOKEN', $hash)
                ->setJSON([
                    'success'      => true,
                    'message'      => lang('Settings.cache_cleared_msg'),
                    'healthData'   => $healthService->getSystemHealthData(),
                    'auditHistory' => SettingsStateLibrary::getActivityHistory(15),
                    'csrfToken'    => $hash,
                    'csrfHash'     => $hash,
                ]);
        }

        return redirect()->to(site_url('/settings?tab=health'))->with('message', lang('Settings.cache_cleared_msg'));
    }

    /**
     * Instantly validates and saves the selected Landing Page theme when changed (`POST /settings/set-landing`).
     *
     * @return ResponseInterface
     */
    public function setLandingTheme(): ResponseInterface
    {
        if (! auth()->user()?->can('settings.action')) {
            return $this->forbiddenJson(lang('Settings.unauthorized'));
        }

        $payload    = $this->readRequestPayload();
        $normalized = SettingsValidation::normalizeInput($payload);
        $options    = ModuleManager::getLandingOptions();
        $allowed    = array_keys($options);

        if (! $this->validateData($normalized, SettingsValidation::landingThemeRules($allowed))) {
            $hash = csrf_hash();

            return $this->response
                ->noCache()
                ->setStatusCode(422)
                ->setHeader('X-CSRF-TOKEN', $hash)
                ->setJSON([
                    'success'   => false,
                    'message'   => lang('Settings.invalid_landing'),
                    'errors'    => $this->validator->getErrors(),
                    'csrfToken' => $hash,
                    'csrfHash'  => $hash,
                ]);
        }

        $theme    = (string) ($normalized['theme'] ?? '');
        $oldTheme = (string) (setting('Site.defaultLandingTheme') ?? SettingsStateLibrary::resolveValidLandingTheme(''));
        service('settings')->set('Site.defaultLandingTheme', $theme);
        if (class_exists(PublicLayoutContextLibrary::class)) {
            PublicLayoutContextLibrary::clearCache();
        }

        if ($oldTheme !== $theme) {
            SettingsStateLibrary::logSettingsDiff(
                ['defaultLandingTheme' => $oldTheme],
                ['defaultLandingTheme' => $theme]
            );
        }

        $freshSettings = SettingsStateLibrary::getSiteSettings();
        $hash          = csrf_hash();

        return $this->response
            ->noCache()
            ->setHeader('X-CSRF-TOKEN', $hash)
            ->setJSON([
                'success'      => true,
                'theme'        => $theme,
                'message'      => lang('Settings.landing_updated') . ($options[$theme]['shortTitle'] ?? $theme),
                'settingsHash' => SettingsStateLibrary::computeSettingsHash($freshSettings),
                'auditHistory' => SettingsStateLibrary::getActivityHistory(15),
                'csrfToken'    => $hash,
                'csrfHash'     => $hash,
            ]);
    }

    /**
     * Validates and saves site settings submitted via the Vue 3 SPA engine as JSON (`POST /settings/api/save`).
     *
     * @return ResponseInterface
     */
    public function apiSave(): ResponseInterface
    {
        if (! auth()->user()?->can('settings.action')) {
            return $this->forbiddenJson(lang('Settings.no_save_access'));
        }

        $rawPayload      = $this->readRequestPayload();
        $expectedHash    = trim((string) ($rawPayload['expected_snapshot_hash'] ?? ''));
        $currentSettings = SettingsStateLibrary::getSiteSettings();
        $currentHash     = SettingsStateLibrary::computeSettingsHash($currentSettings);

        if ($expectedHash !== '' && ! hash_equals($currentHash, $expectedHash)) {
            $hash = csrf_hash();

            return $this->response
                ->noCache()
                ->setStatusCode(409)
                ->setHeader('X-CSRF-TOKEN', $hash)
                ->setJSON([
                    'success'      => false,
                    'error_code'   => 'CONFLICT',
                    'message'      => lang('Settings.conflict_err'),
                    'settings'     => $currentSettings,
                    'settingsHash' => $currentHash,
                    'csrfToken'    => $hash,
                    'csrfHash'     => $hash,
                ]);
        }

        $normalized       = SettingsValidation::normalizeInput($rawPayload);
        $allowedLanding   = array_keys(ModuleManager::getLandingOptions());
        $allowedLanguages = array_column(SettingsStateLibrary::getAvailableLanguages(), 'code') ?: ['tr', 'en'];

        if (! $this->validateData($normalized, SettingsValidation::rules($allowedLanding, $allowedLanguages))) {
            $errors = $this->validator->getErrors();
            $hash   = csrf_hash();

            return $this->response
                ->noCache()
                ->setStatusCode(422)
                ->setHeader('X-CSRF-TOKEN', $hash)
                ->setJSON([
                    'success'   => false,
                    'message'   => implode(' ', $errors),
                    'errors'    => $errors,
                    'csrfToken' => $hash,
                    'csrfHash'  => $hash,
                ]);
        }

        $oldEngine = session()->get('frontend_engine') ?? (setting('Site.defaultEngine') ?? 'html');
        $oldLang   = session()->get('lang') ?? session()->get('language') ?? (setting('Site.defaultLanguage') ?? 'tr');

        $savedPair   = SettingsStateLibrary::persistSettings($normalized);
        $newSettings = $savedPair['new'];
        $newEngine   = session()->get('frontend_engine') ?? $newSettings['defaultEngine'];
        $newLang     = session()->get('lang') ?? session()->get('language') ?? $newSettings['defaultLanguage'];
        $hash        = csrf_hash();

        return $this->response
            ->noCache()
            ->setHeader('X-CSRF-TOKEN', $hash)
            ->setJSON([
                'success'            => true,
                'message'            => lang('Settings.updated_success'),
                'settings'           => $newSettings,
                'settingsHash'       => SettingsStateLibrary::computeSettingsHash($newSettings),
                'availableLanguages' => SettingsStateLibrary::getAvailableLanguages(),
                'auditHistory'       => SettingsStateLibrary::getActivityHistory(15),
                'requireReload'      => ($oldEngine !== $newEngine || $oldLang !== $newLang),
                'csrfToken'          => $hash,
                'csrfHash'           => $hash,
            ]);
    }

    /**
     * Validates and persists subdomain / multi-host profiles (`POST /settings/host-profiles`, superadmin + Sudo Mode).
     *
     * @return ResponseInterface
     */
    public function saveHostProfiles(): ResponseInterface
    {
        $user = auth()->user();
        if ($user === null || ! $user->inGroup('superadmin') || ! $user->can('settings.action')) {
            return $this->forbiddenJson(lang('Settings.hosts_superadmin_only_err'));
        }

        $rawPayload = $this->readRequestPayload();
        $inlinePwd  = (string) ($rawPayload['sudo_password'] ?? '');
        if (! SudoModeLibrary::ensureConfirmedOrVerify($inlinePwd)) {
            $hash = csrf_hash();

            return $this->response
                ->noCache()
                ->setStatusCode(428)
                ->setHeader('X-CSRF-TOKEN', $hash)
                ->setJSON([
                    'success'      => false,
                    'sudoRequired' => true,
                    'message'      => lang('Settings.sec_policy.sudo_required'),
                    'csrfToken'    => $hash,
                    'csrfHash'     => $hash,
                ]);
        }

        $oldProfiles  = HostProfileLibrary::getProfiles();
        $expectedHash = trim((string) ($rawPayload['expected_host_hash'] ?? ''));
        $currentHash  = SettingsStateLibrary::computeHostProfilesHash($oldProfiles);
        if ($expectedHash !== '' && ! hash_equals($currentHash, $expectedHash)) {
            $hash = csrf_hash();

            return $this->response
                ->noCache()
                ->setStatusCode(409)
                ->setHeader('X-CSRF-TOKEN', $hash)
                ->setJSON([
                    'success'          => false,
                    'error_code'       => 'CONFLICT',
                    'message'          => lang('Settings.hosts_conflict_err'),
                    'hostProfiles'     => $oldProfiles,
                    'hostProfilesHash' => $currentHash,
                    'csrfToken'        => $hash,
                    'csrfHash'         => $hash,
                ]);
        }

        $rawProfiles = is_array($rawPayload['profiles'] ?? null) ? $rawPayload['profiles'] : [];
        $currentHost = HostProfileLibrary::getCurrentHost();
        $result      = HostProfileLibrary::sanitizeAndValidateProfiles($rawProfiles, $currentHost);

        if (! $result['ok']) {
            $hash = csrf_hash();

            return $this->response
                ->noCache()
                ->setStatusCode(422)
                ->setHeader('X-CSRF-TOKEN', $hash)
                ->setJSON([
                    'success'   => false,
                    'message'   => $result['error'],
                    'csrfToken' => $hash,
                    'csrfHash'  => $hash,
                ]);
        }

        HostProfileLibrary::saveProfiles($result['profiles']);
        if (class_exists(MenuModel::class)) {
            MenuModel::clearCache();
        }
        if (class_exists(PublicLayoutContextLibrary::class)) {
            PublicLayoutContextLibrary::clearCache();
        }

        $savedProfiles = HostProfileLibrary::getProfiles();
        SettingsStateLibrary::logHostProfilesDiff($oldProfiles, $savedProfiles);
        $hash = csrf_hash();

        return $this->response
            ->noCache()
            ->setHeader('X-CSRF-TOKEN', $hash)
            ->setJSON([
                'success'          => true,
                'message'          => lang('Settings.hosts_saved_msg'),
                'hostProfiles'     => $savedProfiles,
                'hostProfilesHash' => SettingsStateLibrary::computeHostProfilesHash($savedProfiles),
                'currentHost'      => $currentHost,
                'auditHistory'     => SettingsStateLibrary::getActivityHistory(15),
                'csrfToken'        => $hash,
                'csrfHash'         => $hash,
            ]);
    }

    /**
     * Validates and saves Security Shield thresholds (`POST /settings/security-policy`, superadmin + Sudo Mode).
     *
     * @return ResponseInterface
     */
    public function saveSecurityPolicy(): ResponseInterface
    {
        $user = auth()->user();
        if (! $user || ! $user->can('settings.action') || ! $user->inGroup('superadmin')) {
            return $this->forbiddenJson(lang('Settings.sec_policy.superadmin_only'));
        }

        $raw       = $this->readRequestPayload();
        $inlinePwd = (string) ($raw['sudo_password'] ?? '');
        if (! SudoModeLibrary::ensureConfirmedOrVerify($inlinePwd)) {
            $hash = csrf_hash();

            return $this->response
                ->noCache()
                ->setStatusCode(428)
                ->setHeader('X-CSRF-TOKEN', $hash)
                ->setJSON([
                    'success'      => false,
                    'sudoRequired' => true,
                    'message'      => lang('Settings.sec_policy.sudo_required'),
                    'csrfToken'    => $hash,
                    'csrfHash'     => $hash,
                ]);
        }

        unset($raw['sudo_password']);
        $normalized = SettingsValidation::normalizeInput($raw);
        if (! $this->validateData($normalized, SettingsValidation::securityPolicyRules())) {
            $errors = $this->validator->getErrors();
            $hash   = csrf_hash();

            return $this->response
                ->noCache()
                ->setStatusCode(422)
                ->setHeader('X-CSRF-TOKEN', $hash)
                ->setJSON([
                    'success'   => false,
                    'message'   => implode(' ', $errors),
                    'errors'    => $errors,
                    'csrfToken' => $hash,
                    'csrfHash'  => $hash,
                ]);
        }

        $oldPolicy = SecurityPolicyLibrary::getPolicy();
        $saved     = SecurityPolicyLibrary::savePolicy($normalized);
        SettingsStateLibrary::logSettingsDiff($oldPolicy, $saved);
        $hash = csrf_hash();

        return $this->response
            ->noCache()
            ->setHeader('X-CSRF-TOKEN', $hash)
            ->setJSON([
                'success'        => true,
                'message'        => lang('Settings.sec_policy.saved_msg'),
                'securityPolicy' => $saved,
                'auditHistory'   => SettingsStateLibrary::getActivityHistory(15),
                'csrfToken'      => $hash,
                'csrfHash'       => $hash,
            ]);
    }

    /**
     * Builds the shared initial view and JSON payload with strict `settings.view` telemetry gating.
     *
     * @param object|null $user Active Shield user entity
     *
     * @return array<string, mixed>
     */
    private function buildViewPayload(?object $user): array
    {
        $isSuperadmin   = $user !== null && method_exists($user, 'inGroup') && $user->inGroup('superadmin');
        $canAction      = $isSuperadmin || ($user !== null && method_exists($user, 'can') && $user->can('settings.action'));
        $canViewDetails = $canAction || ($user !== null && method_exists($user, 'can') && $user->can('settings.view'));

        $settings     = SettingsStateLibrary::getSiteSettings();
        $hostProfiles = $canViewDetails ? HostProfileLibrary::getProfiles() : [];
        $healthSvc    = $this->healthService ?? new SettingsHealthService();
        $tgConfig     = $canViewDetails ? TelegramAlertLibrary::getConfig() : [];
        if ($tgConfig !== [] && ! $canAction && ! empty($tgConfig['chatId'])) {
            $tgConfig['chatId'] = TelegramAlertLibrary::maskIdentifier((string) $tgConfig['chatId']);
        }

        return [
            'settings'            => $settings,
            'settingsHash'        => SettingsStateLibrary::computeSettingsHash($settings),
            'landingOptions'      => array_values(ModuleManager::getLandingOptions()),
            'availableLanguages'  => SettingsStateLibrary::getAvailableLanguages(),
            'securityPolicy'      => $canViewDetails ? SecurityPolicyLibrary::getPolicy() : [],
            'coreSecuritySummary' => $canViewDetails ? SecurityPolicyLibrary::getCoreLockedSummary() : [],
            'tgConfig'            => $tgConfig,
            'tgEventGroups'       => $canViewDetails ? TelegramAlertLibrary::getExtraEventGroups() : [],
            'integrationStatus'   => $canViewDetails ? SettingsStateLibrary::getIntegrationStatus() : [],
            'isSuperadmin'        => $isSuperadmin,
            'canAction'           => $canAction,
            'canViewDetails'      => $canViewDetails,
            'canAccessAuditMng'   => $canViewDetails && SettingsStateLibrary::canAccessAuditMng($user),
            'auditHistory'        => $canViewDetails ? SettingsStateLibrary::getActivityHistory(15) : [],
            'healthData'          => $canViewDetails ? $healthSvc->getSystemHealthData() : [],
            'hostProfiles'        => $hostProfiles,
            'hostProfilesHash'    => $canViewDetails ? SettingsStateLibrary::computeHostProfilesHash($hostProfiles) : '',
            'currentHost'         => $canViewDetails ? HostProfileLibrary::getCurrentHost() : '',
            'optionalModules'     => $canViewDetails ? HostProfileLibrary::getOptionalModuleOptions() : [],
        ];
    }

    /**
     * Reads JSON or POST payload uniformly from the active HTTP request.
     *
     * @return array<string, mixed>
     */
    private function readRequestPayload(): array
    {
        $contentType = $this->request->getHeaderLine('Content-Type');
        if (str_contains($contentType, 'application/json')) {
            $json = $this->request->getJSON(true);

            return is_array($json) ? $json : [];
        }

        $post = $this->request->getPost();

        return is_array($post) ? $post : [];
    }

    /**
     * Determines whether the incoming request expects a JSON response.
     *
     * @return bool
     */
    private function wantsJsonResponse(): bool
    {
        return $this->request->isAJAX()
            || str_contains(strtolower($this->request->getHeaderLine('Accept')), 'application/json');
    }

    /**
     * Returns a standardized non-retryable RBAC HTTP 403 JSON response with `error_code: FORBIDDEN`.
     *
     * @param string $message Localized permission error message
     *
     * @return ResponseInterface
     */
    private function forbiddenJson(string $message): ResponseInterface
    {
        $hash = csrf_hash();

        return $this->response
            ->noCache()
            ->setStatusCode(403)
            ->setHeader('X-CSRF-TOKEN', $hash)
            ->setJSON([
                'success'    => false,
                'error_code' => 'FORBIDDEN',
                'message'    => $message,
                'csrfToken'  => $hash,
                'csrfHash'   => $hash,
            ]);
    }
}
