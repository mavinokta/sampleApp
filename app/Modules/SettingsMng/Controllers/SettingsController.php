<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Controllers;

use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Entities\User;
use Modules\MenuMng\Models\MenuModel;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\SettingsMng\Libraries\SecurityPolicyLibrary;
use Modules\SettingsMng\Libraries\SettingsHealthService;
use Modules\SettingsMng\Libraries\SettingsStateLibrary;
use Modules\SettingsMng\Libraries\SudoModeLibrary;
use Modules\SettingsMng\Libraries\TelegramAlertLibrary;
use Modules\SettingsMng\Validation\SettingsValidation;
use Modules\ThemeMng\Controllers\WebBaseController;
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
final class SettingsController extends WebBaseController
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
        if (! $user || (! $user->inGroup('superadmin') && ! $user->can('settings.access'))) {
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
        $user = auth()->user();
        if (! $user || (! $user->inGroup('superadmin') && ! $user->can('settings.action'))) {
            return redirect()->to(site_url('/dashboard'))->with('error', lang('Settings.no_save_access'));
        }

        $rawPost         = $this->request->getPost() ?: [];
        $tabUrl          = $this->resolveTabRedirectUrl((string) ($rawPost['active_tab'] ?? ''));
        $expectedHash    = trim((string) ($rawPost['expected_snapshot_hash'] ?? ''));
        $currentSettings = SettingsStateLibrary::getSiteSettings();
        $currentHash     = SettingsStateLibrary::computeSettingsHash($currentSettings);
        if ($expectedHash !== '' && ! hash_equals($currentHash, $expectedHash)) {
            return redirect()->to($tabUrl)->with('error', lang('Settings.conflict_err'));
        }

        $normalized       = SettingsValidation::normalizeInput($rawPost);
        $allowedLanding   = array_keys(ModuleManager::getLandingOptions());
        $allowedLanguages = array_column(SettingsStateLibrary::getAvailableLanguages(), 'code') ?: ['tr', 'en'];

        if (! $this->validateData($normalized, SettingsValidation::rules($allowedLanding, $allowedLanguages))) {
            $errors = $this->validator->getErrors();

            return redirect()->to($tabUrl)
                ->withInput()
                ->with('errors', $errors)
                ->with('error', implode(' ', $errors));
        }

        $authGuard = $this->guardAuthSecurityChanges($user, $normalized, $currentSettings, $rawPost, $tabUrl);
        if ($authGuard !== null) {
            return $authGuard;
        }

        SettingsStateLibrary::persistSettings($normalized);

        return redirect()->to($tabUrl)->with('message', lang('Settings.saved_success'));
    }

    /**
     * Restricts authentication-weakening toggles (`force2FA`, `allowRegistration`, `allowGoogleLogin`)
     * to `superadmin` with a fresh Sudo Mode confirmation (`SEC-05`, `[A6]`).
     *
     * @param User                 $user      Authenticated actor
     * @param array<string, mixed> $submitted Normalized settings payload
     * @param array<string, mixed> $current   Current site settings snapshot
     * @param array<string, mixed> $raw       Raw request payload carrying optional `sudo_password`
     * @param string|null          $htmlUrl   Redirect target for HTML form posts, or null for JSON responses
     *
     * @return ResponseInterface|null Null when the save may proceed
     */
    private function guardAuthSecurityChanges(User $user, array $submitted, array $current, array $raw, ?string $htmlUrl): ?ResponseInterface
    {
        if (SudoModeLibrary::changedAuthSecurityFlags($submitted, $current) === []) {
            return null;
        }

        if (! $user->inGroup('superadmin')) {
            $msg = lang('Settings.auth_security_superadmin_only');
            if ($htmlUrl !== null) {
                return redirect()->to($htmlUrl)->withInput()->with('error', $msg);
            }

            return $this->forbiddenJson($msg);
        }

        if (SudoModeLibrary::ensureConfirmedOrVerify(SudoModeLibrary::resolveInlinePassword($raw))) {
            return null;
        }

        if ($htmlUrl !== null) {
            return redirect()->to($htmlUrl)->withInput()->with('error', lang('Settings.sec_policy.sudo_required'));
        }

        return $this->csrfJsonResponse(SudoModeLibrary::requiredPayload(), 428);
    }

    /**
     * Returns current site settings, landing options, and role-gated diagnostics as JSON (`GET /settings/api`).
     *
     * @return ResponseInterface
     */
    public function apiGet(): ResponseInterface
    {
        $user = auth()->user();
        if (! $user || (! $user->inGroup('superadmin') && ! $user->can('settings.access'))) {
            return $this->forbiddenJson(lang('Settings.unauthorized'));
        }

        return $this->response->noCache()->setJSON(array_merge(
            ['success' => true],
            $this->buildViewPayload($user)
        ));
    }

    /**
     * Clears application module, host, security policy, menu, and public layout caches (`POST /settings/clear-cache`).
     * Resets PHP OPcache only when a `superadmin` explicitly passes `reset_opcache=1`.
     *
     * @return ResponseInterface
     */
    public function clearCache(): ResponseInterface
    {
        $user = auth()->user();
        if (! $user || (! $user->inGroup('superadmin') && ! $user->can('settings.action'))) {
            if ($this->wantsJsonResponse()) {
                return $this->forbiddenJson(lang('Settings.no_save_access'));
            }

            return redirect()->to(site_url('/settings'))->with('error', lang('Settings.no_save_access'));
        }

        $payload      = $this->readRequestPayload();
        $rawOpcache   = $payload['reset_opcache'] ?? false;
        $resetOpcache = $user->inGroup('superadmin')
            && (is_bool($rawOpcache) ? $rawOpcache : in_array(strtolower(trim((string) $rawOpcache)), ['1', 'true', 'yes', 'on'], true));

        SettingsStateLibrary::flushAllSystemCaches($resetOpcache);
        SettingsStateLibrary::logSettingsDiff(['cache' => 'cached'], ['cache' => $resetOpcache ? 'cleared_with_opcache' : 'cleared']);

        if ($this->wantsJsonResponse()) {
            $healthService = $this->healthService ?? new SettingsHealthService();

            return $this->csrfJsonResponse([
                'success'      => true,
                'message'      => lang('Settings.cache_cleared_msg'),
                'healthData'   => $healthService->getSystemHealthData(),
                'auditHistory' => SettingsStateLibrary::getActivityHistory(15),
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
        $user = auth()->user();
        if (! $user || (! $user->inGroup('superadmin') && ! $user->can('settings.action'))) {
            return $this->forbiddenJson(lang('Settings.unauthorized'));
        }

        $payload    = $this->readRequestPayload();
        $normalized = SettingsValidation::normalizeInput($payload);
        $options    = ModuleManager::getLandingOptions();
        $allowed    = array_keys($options);

        if (! $this->validateData($normalized, SettingsValidation::landingThemeRules($allowed))) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => lang('Settings.invalid_landing'),
                'errors'  => $this->validator->getErrors(),
            ], 422);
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

        return $this->csrfJsonResponse([
            'success'      => true,
            'theme'        => $theme,
            'message'      => lang('Settings.landing_updated') . ($options[$theme]['shortTitle'] ?? $theme),
            'settingsHash' => SettingsStateLibrary::computeSettingsHash($freshSettings),
            'auditHistory' => SettingsStateLibrary::getActivityHistory(15),
        ]);
    }

    /**
     * Validates and saves site settings submitted via the Vue 3 SPA engine as JSON (`POST /settings/api/save`).
     *
     * @return ResponseInterface
     */
    public function apiSave(): ResponseInterface
    {
        $user = auth()->user();
        if (! $user || (! $user->inGroup('superadmin') && ! $user->can('settings.action'))) {
            return $this->forbiddenJson(lang('Settings.no_save_access'));
        }

        $rawPayload      = $this->readRequestPayload();
        $expectedHash    = trim((string) ($rawPayload['expected_snapshot_hash'] ?? ''));
        $currentSettings = SettingsStateLibrary::getSiteSettings();
        $currentHash     = SettingsStateLibrary::computeSettingsHash($currentSettings);

        if ($expectedHash !== '' && ! hash_equals($currentHash, $expectedHash)) {
            return $this->csrfJsonResponse([
                'success'      => false,
                'conflict'     => true,
                'error_code'   => 'CONFLICT',
                'message'      => lang('Settings.conflict_err'),
                'settings'     => $currentSettings,
                'settingsHash' => $currentHash,
            ], 409);
        }

        $normalized       = SettingsValidation::normalizeInput($rawPayload);
        $allowedLanding   = array_keys(ModuleManager::getLandingOptions());
        $allowedLanguages = array_column(SettingsStateLibrary::getAvailableLanguages(), 'code') ?: ['tr', 'en'];

        if (! $this->validateData($normalized, SettingsValidation::rules($allowedLanding, $allowedLanguages))) {
            $errors = $this->validator->getErrors();

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => implode(' ', $errors),
                'errors'  => $errors,
            ], 422);
        }

        $authGuard = $this->guardAuthSecurityChanges($user, $normalized, $currentSettings, $rawPayload, null);
        if ($authGuard !== null) {
            return $authGuard;
        }

        $oldEngine = session()->get('frontend_engine') ?? (setting('Site.defaultEngine') ?? 'html');
        $oldLang   = session()->get('lang') ?? session()->get('language') ?? (setting('Site.defaultLanguage') ?? 'tr');

        $savedPair   = SettingsStateLibrary::persistSettings($normalized);
        $newSettings = $savedPair['new'];
        $newEngine   = session()->get('frontend_engine') ?? $newSettings['defaultEngine'];
        $newLang     = session()->get('lang') ?? session()->get('language') ?? $newSettings['defaultLanguage'];

        return $this->csrfJsonResponse([
            'success'            => true,
            'message'            => lang('Settings.updated_success'),
            'settings'           => $newSettings,
            'settingsHash'       => SettingsStateLibrary::computeSettingsHash($newSettings),
            'availableLanguages' => SettingsStateLibrary::getAvailableLanguages(),
            'auditHistory'       => SettingsStateLibrary::getActivityHistory(15),
            'requireReload'      => ($oldEngine !== $newEngine || $oldLang !== $newLang),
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
        if (! $user || ! $user->inGroup('superadmin')) {
            return $this->forbiddenJson(lang('Settings.hosts_superadmin_only_err'));
        }

        $rawPayload = $this->readRequestPayload();
        $rawPwd     = $rawPayload['sudo_password'] ?? $rawPayload['sudoPassword'] ?? null;
        $inlinePwd  = is_scalar($rawPwd) ? (string) $rawPwd : null;
        if (! SudoModeLibrary::ensureConfirmedOrVerify($inlinePwd)) {
            return $this->csrfJsonResponse([
                'success'      => false,
                'error_code'   => 'SUDO_REQUIRED',
                'sudoRequired' => true,
                'message'      => lang('Settings.sec_policy.sudo_required'),
            ], 428);
        }

        $oldProfiles  = HostProfileLibrary::getProfiles();
        $rawExpected  = $rawPayload['expected_host_hash'] ?? '';
        $expectedHash = trim(is_scalar($rawExpected) ? (string) $rawExpected : '');
        $currentHash  = SettingsStateLibrary::computeHostProfilesHash($oldProfiles);
        if ($expectedHash !== '' && ! hash_equals($currentHash, $expectedHash)) {
            return $this->csrfJsonResponse([
                'success'          => false,
                'conflict'         => true,
                'error_code'       => 'CONFLICT',
                'message'          => lang('Settings.hosts_conflict_err'),
                'hostProfiles'     => $oldProfiles,
                'hostProfilesHash' => $currentHash,
            ], 409);
        }

        $rawProfiles = is_array($rawPayload['profiles'] ?? null) ? $rawPayload['profiles'] : [];
        $currentHost = HostProfileLibrary::getCurrentHost();
        $result      = HostProfileLibrary::sanitizeAndValidateProfiles($rawProfiles, $currentHost);

        if (! $result['ok']) {
            return $this->csrfJsonResponse([
                'success' => false,
                'message' => $result['error'],
            ], 422);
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

        return $this->csrfJsonResponse([
            'success'          => true,
            'message'          => lang('Settings.hosts_saved_msg'),
            'hostProfiles'     => $savedProfiles,
            'hostProfilesHash' => SettingsStateLibrary::computeHostProfilesHash($savedProfiles),
            'currentHost'      => $currentHost,
            'auditHistory'     => SettingsStateLibrary::getActivityHistory(15),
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
        if (! $user || ! $user->inGroup('superadmin')) {
            return $this->forbiddenJson(lang('Settings.sec_policy.superadmin_only'));
        }

        $raw       = $this->readRequestPayload();
        $rawPwd    = $raw['sudo_password'] ?? $raw['sudoPassword'] ?? null;
        $inlinePwd = is_scalar($rawPwd) ? (string) $rawPwd : null;
        if (! SudoModeLibrary::ensureConfirmedOrVerify($inlinePwd)) {
            return $this->csrfJsonResponse([
                'success'      => false,
                'error_code'   => 'SUDO_REQUIRED',
                'sudoRequired' => true,
                'message'      => lang('Settings.sec_policy.sudo_required'),
            ], 428);
        }

        $oldPolicy         = SecurityPolicyLibrary::getPolicy();
        $rawExpectedPolicy = $raw['expected_policy_hash'] ?? '';
        $expectedPolicy    = trim(is_scalar($rawExpectedPolicy) ? (string) $rawExpectedPolicy : '');
        $currentPolicyHash = SettingsStateLibrary::computeSecurityPolicyHash($oldPolicy);
        if ($expectedPolicy !== '' && ! hash_equals($currentPolicyHash, $expectedPolicy)) {
            return $this->csrfJsonResponse([
                'success'            => false,
                'conflict'           => true,
                'error_code'         => 'CONFLICT',
                'message'            => lang('Settings.conflict_err'),
                'securityPolicy'     => $oldPolicy,
                'securityPolicyHash' => $currentPolicyHash,
            ], 409);
        }

        unset($raw['sudo_password'], $raw['sudoPassword'], $raw['expected_policy_hash']);
        $normalized = SettingsValidation::normalizeInput($raw);
        if (! $this->validateData($normalized, SettingsValidation::securityPolicyRules())) {
            $errors = $this->validator->getErrors();

            return $this->csrfJsonResponse([
                'success' => false,
                'message' => implode(' ', $errors),
                'errors'  => $errors,
            ], 422);
        }

        $saved = SecurityPolicyLibrary::savePolicy($normalized);
        SettingsStateLibrary::logSettingsDiff($oldPolicy, $saved);

        return $this->csrfJsonResponse([
            'success'            => true,
            'message'            => lang('Settings.sec_policy.saved_msg'),
            'securityPolicy'     => $saved,
            'securityPolicyHash' => SettingsStateLibrary::computeSecurityPolicyHash($saved),
            'auditHistory'       => SettingsStateLibrary::getActivityHistory(15),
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
        $canAction      = $user !== null && ($isSuperadmin || (method_exists($user, 'can') && $user->can('settings.action')));
        $canViewDetails = $canAction || ($user !== null && method_exists($user, 'can') && $user->can('settings.view'));

        $settings       = SettingsStateLibrary::getSiteSettings();
        $securityPolicy = $canViewDetails ? SecurityPolicyLibrary::getPolicy() : [];
        $hostProfiles   = $canViewDetails ? HostProfileLibrary::getProfiles() : [];
        $healthSvc      = $this->healthService ?? new SettingsHealthService();
        $tgConfig       = $canViewDetails ? TelegramAlertLibrary::getConfig() : [];
        if ($tgConfig !== [] && ! $canAction && ! empty($tgConfig['chatId'])) {
            $tgConfig['chatId'] = TelegramAlertLibrary::maskIdentifier((string) $tgConfig['chatId']);
        }

        return [
            'settings'            => $settings,
            'settingsHash'        => SettingsStateLibrary::computeSettingsHash($settings),
            'landingOptions'      => array_values(ModuleManager::getLandingOptions()),
            'availableLanguages'  => SettingsStateLibrary::getAvailableLanguages(),
            'securityPolicy'      => $securityPolicy,
            'securityPolicyHash'  => $canViewDetails ? SettingsStateLibrary::computeSecurityPolicyHash($securityPolicy) : '',
            'coreSecuritySummary' => $canViewDetails ? SecurityPolicyLibrary::getCoreLockedSummary() : [],
            'tgConfig'            => $tgConfig,
            'tgEventGroups'       => $canViewDetails ? TelegramAlertLibrary::getExtraEventGroups() : [],
            'integrationStatus'   => $canViewDetails ? SettingsStateLibrary::getIntegrationStatus() : [],
            'isSuperadmin'        => $isSuperadmin,
            'canAction'           => $canAction,
            'canViewDetails'      => $canViewDetails,
            'canAccessAuditMng'   => $canViewDetails
                && SettingsStateLibrary::isAuditMngAvailableForHost()
                && ($isSuperadmin || ($user !== null && $user->can('auditmng.access'))),
            'auditHistory'        => $canViewDetails ? SettingsStateLibrary::getActivityHistory(15) : [],
            'healthData'          => $canViewDetails ? $healthSvc->getSystemHealthData() : [],
            'hostProfiles'        => $hostProfiles,
            'hostProfilesHash'    => $canViewDetails ? SettingsStateLibrary::computeHostProfilesHash($hostProfiles) : '',
            'currentHost'         => $canViewDetails ? HostProfileLibrary::getCurrentHost() : '',
            'optionalModules'     => $canViewDetails ? HostProfileLibrary::getOptionalModuleOptions() : [],
        ];
    }

    /**
     * Builds a validated settings redirect URL preserving an allowed `?tab=` query parameter.
     *
     * @param string|null $rawTab Submitted `active_tab` form value
     *
     * @return string Safe internal settings URL
     */
    private function resolveTabRedirectUrl(?string $rawTab): string
    {
        $tab       = trim((string) $rawTab);
        $validTabs = ['general', 'appearance', 'security', 'telegram', 'health', 'hosts', 'audit'];

        return site_url('/settings') . (in_array($tab, $validTabs, true) ? ('?tab=' . $tab) : '');
    }

    /**
     * Reads JSON or POST payload uniformly from the active HTTP request.
     *
     * @return array<string, mixed>
     */
    private function readRequestPayload(): array
    {
        return $this->readJsonOrPostPayload();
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
        return $this->csrfJsonResponse([
            'success'    => false,
            'error_code' => 'FORBIDDEN',
            'message'    => $message,
        ], 403);
    }
}
