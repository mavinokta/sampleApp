<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\Shield\Authentication\Actions\Email2FA;
use Modules\MenuMng\Models\MenuModel;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\ModuleMng\Models\SystemActivityLogModel;
use Modules\ThemeMng\Libraries\LangFlagSvgLibrary;
use Modules\ThemeMng\Libraries\LayoutViewData;
use Modules\ThemeMng\Libraries\PublicLayoutContextLibrary;

/**
 * SettingsStateLibrary — Central Settings Snapshot, Persistence, Cache & Audit Helper.
 *
 * Encapsulates reads, invariants, optimistic concurrency hashes, Shield configuration
 * synchronization, runtime cache invalidation, and structured audit logging so
 * `SettingsController` remains concise and strictly under the `< 700`-line threshold.
 */
final class SettingsStateLibrary
{
    /**
     * Resolves the active UI locale honoring `session('lang')`, `session('language')`,
     * the runtime Language service, and the site default language.
     *
     * @return string Normalized lowercase locale code
     */
    public static function resolveActiveLocale(): string
    {
        $sessionLang = '';
        try {
            $hasSession = session_status() === PHP_SESSION_ACTIVE;
            if (! $hasSession && ! is_cli()) {
                $cookieName = (string) (config('Session')->cookieName ?? 'ci_session');
                $req        = service('request');
                $hasSession = $cookieName !== '' && method_exists($req, 'getCookie') && $req->getCookie($cookieName) !== null;
            }
            if ($hasSession) {
                $session     = session();
                $sessionLang = trim((string) ($session->get('lang') ?? $session->get('language') ?? ''));
            }
        } catch (\Throwable $e) {
            $sessionLang = '';
        }

        if ($sessionLang !== '') {
            return strtolower($sessionLang);
        }

        try {
            $svcLocale = trim((string) service('language')->getLocale());
            if ($svcLocale !== '') {
                return strtolower($svcLocale);
            }
        } catch (\Throwable $e) {
            // Fall through to site default
        }

        return strtolower(trim((string) (setting('Site.defaultLanguage') ?? 'tr'))) ?: 'tr';
    }

    /**
     * Synchronizes the CodeIgniter Language service cleanly before rendering localized strings in
     * global filters, CLI tasks, or event listeners that execute prior to `BaseController::initController()`.
     * Never starts a PHP session on cookie-less guest requests.
     *
     * @param RequestInterface|null $request Optional HTTP request instance
     *
     * @return string Active synchronized locale code
     */
    public static function syncRuntimeLocale(?RequestInterface $request = null): string
    {
        $defaultLang = 'tr';
        $allowLangSw = true;
        $supported   = ['tr', 'en', 'de'];

        try {
            if (function_exists('setting')) {
                $rawDefault = strtolower(trim((string) (setting('Site.defaultLanguage') ?? 'tr')));
                if ($rawDefault !== '') {
                    $defaultLang = $rawDefault;
                }
                $allowLangSw = (bool) (setting('Site.allowLanguageSwitch') ?? true);
                $rawSup      = (array) (setting('Site.supportedLanguages') ?? ['tr', 'en', 'de']);
                $cleanSup    = array_values(array_unique(array_filter(array_map(
                    static fn (mixed $v): string => strtolower(trim((string) $v)),
                    $rawSup
                ))));
                if ($cleanSup !== []) {
                    $supported = $cleanSup;
                }
            }
        } catch (\Throwable $e) {
            // Preserve safe defaults during early bootstrap outages
        }

        $resolved = $defaultLang;
        if (! is_cli() && $allowLangSw) {
            $sessionLang   = '';
            $cookieLang    = '';
            $sessionCookie = '';
            try {
                $sessionCookie = (string) (config('Session')->cookieName ?? 'ci_session');
                $hasSession    = session_status() === PHP_SESSION_ACTIVE
                    || ($request instanceof IncomingRequest && $sessionCookie !== '' && $request->getCookie($sessionCookie) !== null);
                if ($hasSession) {
                    $sessionLang = strtolower(trim((string) (session()->get('lang') ?? session()->get('language') ?? '')));
                }
                if ($request instanceof IncomingRequest) {
                    $cookieLang = strtolower(trim((string) ($request->getCookie('language') ?? '')));
                }
            } catch (\Throwable $e) {
                $sessionLang = '';
            }

            $candidate = $sessionLang !== '' ? $sessionLang : $cookieLang;
            if ($candidate !== '' && in_array($candidate, $supported, true)) {
                $resolved = $candidate;
            }
        }

        try {
            if ($request instanceof IncomingRequest) {
                $validLocales = array_values(array_unique(array_merge(['en', 'tr'], $supported)));
                $request->setValidLocales($validLocales)->setLocale($resolved);
            }
            if (function_exists('service')) {
                service('language')->setLocale($resolved);
            }
        } catch (\Throwable $e) {
            // Keep resolved locale string even if language service is unavailable
        }

        return $resolved;
    }

    /**
     * Retrieves all central site settings with safe defaults and active-selection invariants.
     *
     * @return array<string, mixed>
     */
    public static function getSiteSettings(): array
    {
        $defaultEngine   = (string) (setting('Site.defaultEngine') ?? 'html');
        if (! in_array($defaultEngine, ['html', 'vue'], true)) {
            $defaultEngine = 'html';
        }

        $defaultLanguage = strtolower(trim((string) (setting('Site.defaultLanguage') ?? 'tr'))) ?: 'tr';

        $rawLangs = array_values(array_unique(array_filter(array_map(
            static fn (mixed $v): string => strtolower(trim((string) $v)),
            (array) (setting('Site.supportedLanguages') ?? ['tr', 'en'])
        ))));
        if (! in_array($defaultLanguage, $rawLangs, true)) {
            array_unshift($rawLangs, $defaultLanguage);
        }

        $rawEngines = array_values(array_unique(array_filter(array_map(
            static fn (mixed $v): string => strtolower(trim((string) $v)),
            (array) (setting('Site.supportedEngines') ?? ['html', 'vue'])
        ))));
        $rawEngines = array_values(array_intersect($rawEngines, ['html', 'vue']));
        if (! in_array($defaultEngine, $rawEngines, true)) {
            array_unshift($rawEngines, $defaultEngine);
        }

        $siteTitle = (string) (setting('Site.siteTitle') ?? lang('App.fallback_brand.title'));

        return [
            'siteTitle'           => $siteTitle,
            'siteSlogan'          => setting('Site.siteSlogan') ?? lang('App.fallback_brand.slogan'),
            'siteEmail'           => setting('Site.siteEmail') ?? lang('App.fallback_brand.email'),
            'sitePhone'           => setting('Site.sitePhone') ?? '',
            'siteAddress'         => setting('Site.siteAddress') ?? '',
            'siteFooter'          => setting('Site.siteFooter') ?? ('© ' . date('Y') . ' ' . ($siteTitle ?: lang('App.fallback_brand.title'))),
            'defaultEngine'       => $defaultEngine,
            'defaultLanguage'     => $defaultLanguage,
            'defaultTheme'        => setting('Site.defaultTheme') ?? 'light',
            'defaultColorTheme'   => LayoutViewData::resolveValidColorTheme((string) (setting('Site.defaultColorTheme') ?? 'Blue_Theme')),
            'defaultLandingTheme' => self::resolveValidLandingTheme((string) (setting('Site.defaultLandingTheme') ?? '')),
            'allowEngineSwitch'   => (bool) (setting('Site.allowEngineSwitch') ?? true),
            'allowLanguageSwitch' => (bool) (setting('Site.allowLanguageSwitch') ?? true),
            'allowThemeSwitch'    => (bool) (setting('Site.allowThemeSwitch') ?? true),
            'supportedLanguages'  => array_values(array_unique($rawLangs)),
            'supportedEngines'    => array_values(array_unique($rawEngines)),
            'allowRegistration'   => (bool) (setting('Site.allowRegistration') ?? setting('Auth.allowRegistration') ?? true),
            'allowGoogleLogin'    => (bool) (setting('Site.allowGoogleLogin') ?? setting('Auth.allowGoogleLogin') ?? true),
            'force2FA'            => (bool) (setting('Site.force2FA') ?? false),
            'maintenanceMode'     => (bool) (setting('Site.maintenanceMode') ?? false),
        ];
    }

    /**
     * Computes a deterministic SHA-256 snapshot hash for central site settings optimistic locking.
     *
     * @param array<string, mixed> $settings Normalized settings array
     *
     * @return string
     */
    public static function computeSettingsHash(array $settings): string
    {
        $copy = $settings;
        ksort($copy);

        return hash('sha256', (string) json_encode($copy, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Computes a deterministic SHA-256 snapshot hash for host profiles optimistic locking.
     *
     * @param list<array<string, mixed>> $profiles Host profiles array
     *
     * @return string
     */
    public static function computeHostProfilesHash(array $profiles): string
    {
        return hash('sha256', (string) json_encode(array_values($profiles), JSON_UNESCAPED_UNICODE));
    }

    /**
     * Computes a deterministic SHA-256 snapshot hash for operational security policy optimistic locking.
     *
     * @param array<string, mixed> $policy Security policy threshold map
     *
     * @return string
     */
    public static function computeSecurityPolicyHash(array $policy): string
    {
        $copy = $policy;
        ksort($copy);

        return hash('sha256', (string) json_encode($copy, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Resolves active system and menu languages dynamically from MenuMng with safe `tr`/`en` fallback.
     *
     * @return list<array{code: string, label: string, flag: string, flagSvg: string}>
     */
    public static function getAvailableLanguages(): array
    {
        $activeLocale = self::resolveActiveLocale();
        $flags        = [
            'tr' => '🇹🇷', 'en' => '🇬🇧', 'de' => '🇩🇪', 'fr' => '🇫🇷', 'es' => '🇪🇸',
            'it' => '🇮🇹', 'ru' => '🇷🇺', 'ar' => '🇸🇦', 'nl' => '🇳🇱', 'pt' => '🇵🇹',
            'az' => '🇦🇿', 'pl' => '🇵🇱', 'uk' => '🇺🇦',
        ];

        $rawLangs = [];
        try {
            if (class_exists(MenuModel::class)) {
                $rawLangs = (new MenuModel())->getMenuLanguages(true);
            }
        } catch (\Throwable $e) {
            $rawLangs = [];
        }

        if ($rawLangs === []) {
            $rawLangs = [
                ['code' => 'tr', 'name' => ['tr' => 'Türkçe', 'en' => 'Turkish', 'de' => 'Türkisch']],
                ['code' => 'en', 'name' => ['tr' => 'İngilizce', 'en' => 'English', 'de' => 'Englisch']],
                ['code' => 'de', 'name' => ['tr' => 'Almanca', 'en' => 'German', 'de' => 'Deutsch']],
            ];
        }

        $result = [];
        $seen   = [];
        foreach ($rawLangs as $langItem) {
            $code = strtolower(trim((string) ($langItem['code'] ?? '')));
            if ($code === '' || isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;
            $names       = is_array($langItem['name'] ?? null) ? $langItem['name'] : [];
            $label       = trim((string) ($names[$activeLocale] ?? $names[$code] ?? $names['tr'] ?? $names['en'] ?? strtoupper($code)));

            $svg = LangFlagSvgLibrary::getSvg($code);

            $result[] = [
                'code'        => $code,
                'label'       => $label !== '' ? $label : strtoupper($code),
                'flag'        => $flags[$code] ?? '🌐',
                'flagSvg'     => $svg,
                'flagDataUri' => 'data:image/svg+xml;utf8,' . rawurlencode($svg),
            ];
        }

        return $result;
    }

    /**
     * Validates that the configured landing theme belongs to an enabled module;
     * otherwise falls back to the first available landing option.
     *
     * @param string $theme Candidate landing theme key
     *
     * @return string
     */
    public static function resolveValidLandingTheme(string $theme): string
    {
        $options = ModuleManager::getLandingOptions();
        if ($theme !== '' && isset($options[$theme])) {
            return $theme;
        }

        $firstKey = array_key_first($options);

        return $firstKey ? (string) $firstKey : 'login_only';
    }

    /**
     * Enforces active-default invariants (`defaultLanguage` in `supportedLanguages` and
     * `defaultEngine` in `supportedEngines`) on normalized settings input.
     *
     * @param array<string, mixed> $data             Normalized settings payload
     * @param list<string>         $allowedLanguages Valid active language codes
     * @param string               $fallbackLang     Fallback language code
     * @param string               $fallbackEngine   Fallback engine code
     *
     * @return array{supportedLanguages: list<string>, supportedEngines: list<string>, defaultLanguage: string, defaultEngine: string}
     */
    public static function enforceCapabilityInvariants(
        array $data,
        array $allowedLanguages,
        string $fallbackLang = 'tr',
        string $fallbackEngine = 'html'
    ): array {
        $defaultLang = strtolower(trim((string) ($data['defaultLanguage'] ?? $fallbackLang)));
        if ($defaultLang === '' || ! in_array($defaultLang, $allowedLanguages, true)) {
            $defaultLang = in_array($fallbackLang, $allowedLanguages, true) ? $fallbackLang : ($allowedLanguages[0] ?? 'tr');
        }

        $rawLangs = isset($data['supportedLanguages'])
            ? (is_array($data['supportedLanguages']) ? $data['supportedLanguages'] : [$data['supportedLanguages']])
            : [$defaultLang];
        $cleanLangs = array_values(array_intersect(
            array_map(static fn (mixed $c): string => strtolower(trim((string) $c)), $rawLangs),
            $allowedLanguages
        ));
        if (! in_array($defaultLang, $cleanLangs, true)) {
            array_unshift($cleanLangs, $defaultLang);
        }

        $defaultEngine = strtolower(trim((string) ($data['defaultEngine'] ?? $fallbackEngine)));
        if (! in_array($defaultEngine, ['html', 'vue'], true)) {
            $defaultEngine = in_array($fallbackEngine, ['html', 'vue'], true) ? $fallbackEngine : 'html';
        }

        $rawEngines = isset($data['supportedEngines'])
            ? (is_array($data['supportedEngines']) ? $data['supportedEngines'] : [$data['supportedEngines']])
            : [$defaultEngine];
        $cleanEngines = array_values(array_intersect(
            array_map(static fn (mixed $e): string => strtolower(trim((string) $e)), $rawEngines),
            ['html', 'vue']
        ));
        if (! in_array($defaultEngine, $cleanEngines, true)) {
            array_unshift($cleanEngines, $defaultEngine);
        }

        return [
            'defaultLanguage'    => $defaultLang,
            'supportedLanguages' => array_values(array_unique($cleanLangs)),
            'defaultEngine'      => $defaultEngine,
            'supportedEngines'   => array_values(array_unique($cleanEngines)),
        ];
    }

    /**
     * Persists site settings via `codeigniter4/settings`, synchronizes Shield `Config\Auth`,
     * flushes runtime caches, and records structured differences in `activity_logs`.
     *
     * @param array<string, mixed> $data Normalized settings payload
     *
     * @return array{old: array<string, mixed>, new: array<string, mixed>}
     */
    public static function persistSettings(array $data): array
    {
        $oldSettings     = self::getSiteSettings();
        $settingsService = service('settings');

        $stringFields = [
            'siteTitle', 'siteSlogan', 'siteEmail', 'sitePhone', 'siteAddress',
            'siteFooter', 'defaultEngine', 'defaultLanguage', 'defaultTheme',
            'defaultColorTheme', 'defaultLandingTheme',
        ];

        foreach ($stringFields as $field) {
            if (array_key_exists($field, $data)) {
                $settingsService->set('Site.' . $field, trim((string) $data[$field]));
            }
        }

        $allowedLanguages = array_column(self::getAvailableLanguages(), 'code') ?: ['tr', 'en'];
        $invariants       = self::enforceCapabilityInvariants(
            $data,
            $allowedLanguages,
            (string) ($oldSettings['defaultLanguage'] ?? 'tr'),
            (string) ($oldSettings['defaultEngine'] ?? 'html')
        );

        $settingsService->set('Site.defaultLanguage', $invariants['defaultLanguage']);
        $settingsService->set('Site.defaultEngine', $invariants['defaultEngine']);
        $settingsService->set('Site.supportedLanguages', $invariants['supportedLanguages']);
        $settingsService->set('Site.supportedEngines', $invariants['supportedEngines']);

        $allowEngineSw = self::toBoolFlag($data['allowEngineSwitch'] ?? false);
        $allowLangSw   = self::toBoolFlag($data['allowLanguageSwitch'] ?? false);
        $curEngine     = strtolower(trim((string) (session()->get('frontend_engine') ?? '')));
        $curLang       = strtolower(trim((string) (session()->get('lang') ?? session()->get('language') ?? '')));

        if ($curEngine === '' || ! $allowEngineSw || ! in_array($curEngine, $invariants['supportedEngines'], true) || (string) ($oldSettings['defaultEngine'] ?? '') !== $invariants['defaultEngine']) {
            session()->set('frontend_engine', $invariants['defaultEngine']);
        }

        if ($curLang === '' || ! $allowLangSw || ! in_array($curLang, $invariants['supportedLanguages'], true) || (string) ($oldSettings['defaultLanguage'] ?? '') !== $invariants['defaultLanguage']) {
            session()->set('language', $invariants['defaultLanguage']);
            session()->set('lang', $invariants['defaultLanguage']);
            try {
                service('language')->setLocale($invariants['defaultLanguage']);
            } catch (\Throwable $e) {
                // Keep session locale intact even if language service is mocked
            }
        }

        $boolFields = [
            'allowRegistration', 'allowGoogleLogin', 'force2FA', 'maintenanceMode',
            'allowEngineSwitch', 'allowLanguageSwitch', 'allowThemeSwitch',
        ];
        foreach ($boolFields as $field) {
            $val = self::toBoolFlag($data[$field] ?? false);
            $settingsService->set('Site.' . $field, $val);
        }

        $allowReg         = self::toBoolFlag($data['allowRegistration'] ?? false);
        $allowGoogleLogin = self::toBoolFlag($data['allowGoogleLogin'] ?? false);
        $force2FA         = self::toBoolFlag($data['force2FA'] ?? false);
        $settingsService->set('Auth.allowRegistration', $allowReg);
        $settingsService->set('Auth.allowGoogleLogin', $allowGoogleLogin);
        $settingsService->set('Auth.actions', [
            'register' => null,
            'login'    => $force2FA ? Email2FA::class : null,
        ]);

        try {
            $authConfig                    = config('Auth');
            $authConfig->allowRegistration = $allowReg;
            $authConfig->actions['login']  = $force2FA ? Email2FA::class : null;
        } catch (\Throwable $e) {
            // Ignore when running without Auth config
        }

        ModuleManager::clearCache();
        if (class_exists(MenuModel::class)) {
            MenuModel::clearCache();
        }
        if (class_exists(PublicLayoutContextLibrary::class)) {
            PublicLayoutContextLibrary::clearCache();
        }

        $newSettings = self::getSiteSettings();
        self::logSettingsDiff($oldSettings, $newSettings);

        return [
            'old' => $oldSettings,
            'new' => $newSettings,
        ];
    }

    /**
     * Flushes CI4 cache, module/host/security/menu/public caches, notifies listeners, and resets OPcache.
     *
     * @return void
     */
    public static function flushAllSystemCaches(): void
    {
        $preservedBans = IpStrikeBoxLibrary::getBlockedIps();
        $imapUidSnap   = SupportImapReaderLibrary::snapshotLastSeenUid();

        try {
            cache()->clean();
        } catch (\Throwable $e) {
            // Ignore cache driver notice
        }

        IpStrikeBoxLibrary::restorePreservedBans($preservedBans);
        SupportImapReaderLibrary::restoreLastSeenUid($imapUidSnap);

        ModuleManager::clearCache();
        HostProfileLibrary::clearCache();
        SecurityPolicyLibrary::clearCache();
        if (class_exists(MenuModel::class)) {
            MenuModel::clearCache();
        }
        if (class_exists(PublicLayoutContextLibrary::class)) {
            PublicLayoutContextLibrary::clearCache();
        }

        Events::trigger('system.cache_cleared');
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    /**
     * Computes `old -> new` field diffs and logs them in `activity_logs`.
     *
     * @param array<string, mixed> $oldSettings Previous state snapshot
     * @param array<string, mixed> $newSettings Updated state snapshot
     *
     * @return void
     */
    public static function logSettingsDiff(array $oldSettings, array $newSettings): void
    {
        if (! class_exists(SystemActivityLogModel::class)) {
            return;
        }

        $changes = [];
        foreach ($newSettings as $key => $newVal) {
            $oldVal  = $oldSettings[$key] ?? null;
            $normOld = self::formatAuditValue($oldVal);
            $normNew = self::formatAuditValue($newVal);
            if ($normOld !== $normNew) {
                $changes[$key] = [
                    'old' => $normOld,
                    'new' => $normNew,
                ];
            }
        }

        if ($changes === []) {
            return;
        }

        SystemActivityLogModel::recordModuleActivity('settings', 'update', 1, ['changes' => $changes]);
    }

    /**
     * Records a structured diff entry when multi-host domain profiles are updated.
     *
     * @param list<array<string, mixed>> $oldProfiles Previous host profile list
     * @param list<array<string, mixed>> $newProfiles Saved host profile list
     *
     * @return void
     */
    public static function logHostProfilesDiff(array $oldProfiles, array $newProfiles): void
    {
        if (! class_exists(SystemActivityLogModel::class)) {
            return;
        }

        SystemActivityLogModel::recordModuleActivity('settings', 'update', 0, [
            'action_type'   => 'save_host_profiles',
            'profile_count' => count($newProfiles),
            'changes'       => [
                'hostProfiles' => [
                    'old' => self::summarizeHostProfiles($oldProfiles),
                    'new' => self::summarizeHostProfiles($newProfiles),
                ],
            ],
        ]);
    }

    /**
     * Returns the latest change history (audit trail) of the central site settings.
     *
     * @param int $limit Maximum number of history rows to return (1..100)
     *
     * @return list<array<string, mixed>>
     */
    public static function getActivityHistory(int $limit = 15): array
    {
        if (! class_exists(SystemActivityLogModel::class)) {
            return [];
        }

        return SystemActivityLogModel::getModuleActivityHistory('settings', $limit, lang('Settings.audit_system_user'));
    }

    /**
     * Determines whether the optional `auditmng` module is installed and allowed on the active host (MOD-08 guard).
     *
     * @return bool
     */
    public static function isAuditMngAvailableForHost(): bool
    {
        if (! class_exists(ModuleManager::class) || ! ModuleManager::isInstalled('auditmng')) {
            return false;
        }

        return HostProfileLibrary::isModuleAllowedForHost('auditmng');
    }

    /**
     * Collects non-secret runtime integration readiness flags and exact public OAuth callback URLs
     * for display inside the interactive setup guide cards.
     *
     * @return array<string, mixed>
     */
    public static function getIntegrationStatus(): array
    {
        $smtpHost     = '';
        $smtpUser     = '';
        $googleId     = function_exists('env') ? trim((string) env('GOOGLE_CLIENT_ID', '')) : '';
        $googleSecret = function_exists('env') ? trim((string) env('GOOGLE_CLIENT_SECRET', '')) : '';

        try {
            $emailCfg = config('Email');
            $smtpHost = trim((string) ($emailCfg->SMTPHost ?? ''));
            $smtpUser = trim((string) ($emailCfg->SMTPUser ?? ''));
        } catch (\Throwable $e) {
            // Fall through safely when Email config is unavailable
        }

        $rootUrl = rtrim((string) site_url('/'), '/');

        return [
            'smtpConfigured'           => $smtpHost !== '' && $smtpUser !== '',
            'googleConfigured'         => $googleId !== '' && $googleSecret !== '',
            'originUrl'                => $rootUrl !== '' ? $rootUrl : 'https://example.com',
            'googleAuthCallbackUrl'    => site_url('auth/google/callback'),
            'googleProfileCallbackUrl' => site_url('profile/google/callback'),
        ];
    }

    /**
     * Normalizes loose boolean flags received from HTML forms or JSON payloads.
     *
     * @param mixed $raw Raw flag value
     *
     * @return bool
     */
    private static function toBoolFlag(mixed $raw): bool
    {
        if (is_bool($raw)) {
            return $raw;
        }

        return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'on', 'yes'], true);
    }

    /**
     * Formats a setting value into a normalized string for audit comparison.
     *
     * @param mixed $val Raw setting value
     *
     * @return string
     */
    private static function formatAuditValue(mixed $val): string
    {
        if (is_bool($val)) {
            return $val ? 'true' : 'false';
        }
        if (is_array($val)) {
            return implode(', ', array_map('strval', $val));
        }

        return trim((string) $val);
    }

    /**
     * Formats host profile entries into a concise human-readable diff string.
     *
     * @param list<array<string, mixed>> $profiles Host profile list
     *
     * @return string
     */
    private static function summarizeHostProfiles(array $profiles): string
    {
        if ($profiles === []) {
            return '-';
        }

        $parts = [];
        foreach ($profiles as $prof) {
            $label = (string) ($prof['label'] ?? '');
            $hosts = implode(',', (array) ($prof['hosts'] ?? []));
            $parts[] = ($label !== '' ? $label . ': ' : '') . $hosts;
        }

        return implode(' | ', $parts);
    }
}
