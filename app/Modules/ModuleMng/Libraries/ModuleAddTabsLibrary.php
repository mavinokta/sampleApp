<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * Module Landing Options & Dynamic AddTabs Library for ModuleManager.
 *
 * Handles:
 * - Dynamic Landing Page options & active landing resolution (`getLandingOptions`, `resolveActiveLanding`)
 * - Lazy-loading module `AddTabs/*` definitions (`loadModuleSettingsTabs`, `loadModuleProfileTabs`, `loadModuleUserMngTabs`, `loadModuleDashboardTabs`)
 * - Dynamic Dashboard, Site Settings, Profile & UserMng tab data hydration and persistence
 */
final class ModuleAddTabsLibrary
{

    /**
     * Per-request cache of resolved Shield User entities keyed by user ID.
     *
     * @var array<int, \CodeIgniter\Shield\Entities\User|null>
     */
    protected static array $shieldUsersCache = [];

    /**
     * Clear the per-request Shield users cache.
     *
     * @return void
     */
    public static function clearShieldUsersCache(): void
    {
        self::$shieldUsersCache = [];
    }

    /**
     * Resolve a CodeIgniter Shield User entity by ID (using `auth()->user()` for the active session
     * or `auth()->getProvider()->findById()` for a target user).
     *
     * @param int $userId
     *
     * @return \CodeIgniter\Shield\Entities\User|null
     */
    public static function resolveShieldUserById(int $userId): ?\CodeIgniter\Shield\Entities\User
    {
        if ($userId <= 0 || ! function_exists('auth')) {
            return null;
        }

        try {
            if (auth()->loggedIn() && (int) (auth()->id() ?? 0) === $userId) {
                $activeUser = auth()->user();
                if ($activeUser instanceof \CodeIgniter\Shield\Entities\User) {
                    self::$shieldUsersCache[$userId] = $activeUser;

                    return $activeUser;
                }
            }

            if (array_key_exists($userId, self::$shieldUsersCache)) {
                return self::$shieldUsersCache[$userId];
            }

            $provider = auth()->getProvider();
            $resolved = ($provider !== null && method_exists($provider, 'findById'))
                ? $provider->findById($userId)
                : null;

            self::$shieldUsersCache[$userId] = ($resolved instanceof \CodeIgniter\Shield\Entities\User) ? $resolved : null;

            return self::$shieldUsersCache[$userId];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Verify whether the given Shield User has permission for a module-contributed tab.
     *
     * @param \CodeIgniter\Shield\Entities\User|null $user
     * @param array<string, mixed>                   $mod
     * @param array<string, mixed>                   $tabDef
     * @param string                                 $mode
     *
     * @return bool
     */
    public static function checkUserModuleTabPermission(
        ?\CodeIgniter\Shield\Entities\User $user,
        array $mod,
        array $tabDef,
        string $mode = 'access'
    ): bool {
        return ModuleUserTabsLibrary::checkUserModuleTabPermission($user, $mod, $tabDef, $mode);
    }

    /**
     * Dynamically build the list of available Landing Page options from enabled modules
     * plus the standard "login_only" option.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getLandingOptions(): array
    {
        $options = [];
        $modules = ModuleManager::getInstalledModules();

        foreach ($modules as $modKey => $mod) {
            if (! empty($mod['landing']) && is_array($mod['landing']) && ! empty($mod['features']['landingActive'])) {
                $landingKey           = (string) ($mod['landing']['key'] ?? $modKey);
                $options[$landingKey] = self::buildLandingOptionEntry($landingKey, (string) $modKey, $mod);
            }
        }

        // Ensure core neutral fallback landing is available if all landing modules were removed or disabled
        $customSiteTitle  = (function_exists('setting') ? setting('Site.siteTitle') : null) ?: lang('App.fallback_brand.title');
        $customSiteSlogan = (function_exists('setting') ? setting('Site.siteSlogan') : null) ?: lang('App.fallback_brand.slogan');
        $customSiteEmail  = (function_exists('setting') ? setting('Site.siteEmail') : null) ?: lang('App.fallback_brand.email');

        if ($options === []) {
            $options['default'] = [
                'key' => 'default', 'moduleKey' => 'core',
                'moduleTitle' => lang('ModuleMng.manager.core_platform_title'),
                'label' => lang('ModuleMng.manager.core_landing_label'),
                'shortTitle' => lang('ModuleMng.manager.core_landing_short'),
                'badge' => lang('ModuleMng.manager.core_landing_badge'),
                'description' => lang('ModuleMng.manager.core_landing_desc'),
                'siteTitle' => $customSiteTitle, 'siteSlogan' => $customSiteSlogan, 'siteEmail' => $customSiteEmail,
                'view' => 'landing/fallback', 'logoView' => '', 'domainKeywords' => [], 'color' => 'brand', 'icon' => 'grid',
            ];
        }

        // Always append Login-Only mode
        $options['login_only'] = [
            'key' => 'login_only', 'moduleKey' => 'core',
            'moduleTitle' => lang('ModuleMng.manager.login_only_mod_title'),
            'label' => lang('ModuleMng.manager.login_only_label'),
            'shortTitle' => lang('ModuleMng.manager.login_only_short'),
            'badge' => lang('ModuleMng.manager.login_only_badge'),
            'description' => lang('ModuleMng.manager.login_only_desc'),
            'siteTitle' => $customSiteTitle, 'siteSlogan' => lang('ModuleMng.manager.login_only_slogan'), 'siteEmail' => $customSiteEmail,
            'view' => 'login_only', 'logoView' => '', 'domainKeywords' => [], 'color' => 'slate', 'icon' => 'lock',
        ];

        return $options;
    }

    /**
     * Resolve the active Landing Page & Brand configuration with precedence:
     * Host Profile -> explicit `Site.defaultLandingTheme` / `?theme=` -> `domainKeywords` fallback.
     *
     * @param string|null $host
     * @param string|null $configuredTheme
     *
     * @return array<string, mixed>
     */
    public static function resolveActiveLanding(?string $host = null, ?string $configuredTheme = null): array
    {
        $req     = function_exists('service') ? service('request') : null;
        $reqHost = ($req !== null && method_exists($req, 'getServer')) ? (string) $req->getServer('HTTP_HOST') : '';
        $host    = strtolower($host ?? $reqHost);
        $options = self::getLandingOptions();

        $explicitPreviewTheme = $configuredTheme;
        $queryTheme           = ($req !== null && method_exists($req, 'getGet')) ? $req->getGet('theme') : null;
        $rawUriPath           = function_exists('uri_string') ? strtolower(trim((string) uri_string(), '/')) : '';
        $isAllowedThemeRoute  = $rawUriPath === 'landing'
            || str_starts_with($rawUriPath, 'landing/')
            || str_starts_with($rawUriPath, 'preview-page');
        if ($explicitPreviewTheme === null && $isAllowedThemeRoute && is_string($queryTheme) && trim($queryTheme) !== '') {
            $candKey         = strtolower(trim($queryTheme));
            $allowQueryTheme = true;

            if ($host !== '' && class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)) {
                $hostProfile = \Modules\SettingsMng\Libraries\HostProfileLibrary::resolveProfileForHost($host);
                if ($hostProfile !== null) {
                    $candOpt         = $options[$candKey] ?? [];
                    $pinnedLanding   = strtolower(trim((string) ($hostProfile['landingTheme'] ?? '')));
                    $candModKey      = strtolower(trim((string) ($candOpt['moduleKey'] ?? $candKey)));
                    $allowQueryTheme = ($pinnedLanding === '' || $pinnedLanding === $candKey)
                        && ($candModKey === '' || $candModKey === 'login_only' || \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost($candModKey, $host));
                }
            }

            if ($allowQueryTheme) {
                $explicitPreviewTheme = $candKey;
                $configuredTheme      = $explicitPreviewTheme;
                $host                 = '';
            }
        }

        if ($configuredTheme === null) {
            try {
                $configuredTheme = function_exists('setting') ? (string) (setting('Site.defaultLandingTheme') ?? '') : '';
            } catch (\Throwable $e) {
                $configuredTheme = '';
            }
        }

        // 0. Check Multi-Host / Subdomain Profile override (when no explicit preview ?theme= is active)
        if ($explicitPreviewTheme === null && $host !== '' && class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)) {
            $hostProfile  = \Modules\SettingsMng\Libraries\HostProfileLibrary::resolveProfileForHost($host);
            $hostLanding  = (string) ($hostProfile['landingTheme'] ?? '');
            if ($hostLanding !== '' && isset($options[$hostLanding])) {
                return $options[$hostLanding];
            }
        }

        // 1. Respect explicit admin-configured landing theme (`Site.defaultLandingTheme` or preview `?theme=`)
        if ($configuredTheme !== null && $configuredTheme !== '' && isset($options[$configuredTheme])) {
            return $options[$configuredTheme];
        }

        // 2. Fallback: match current domain against installed modules' domainKeywords when no explicit theme is set
        if ($host !== '') {
            foreach ($options as $opt) {
                foreach ($opt['domainKeywords'] as $kw) {
                    if ($kw !== '' && str_contains($host, strtolower((string) $kw))) {
                        return $opt;
                    }
                }
            }
        }

        // 2b. If an explicit preview theme was requested (?theme=...), allow previewing disabled/uninstalled modules ONLY for authenticated admins
        if ($host === '' && $configuredTheme !== null && $configuredTheme !== '') {
            $actor      = (function_exists('auth') && auth()->loggedIn()) ? auth()->user() : null;
            $canPreview = ($actor instanceof \CodeIgniter\Shield\Entities\User)
                && ($actor->can('theme.access')
                    || $actor->can('theme.view')
                    || $actor->can('modulemng.access')
                    || $actor->can('settings.access')
                    || $actor->can('legalmng.access'));

            if ($canPreview) {
                foreach (ModuleManager::getAllDiscoveredModules() as $modKey => $mod) {
                    if (! empty($mod['landing']) && is_array($mod['landing'])) {
                        $landingKey = (string) ($mod['landing']['key'] ?? $modKey);
                        if ($landingKey === $configuredTheme) {
                            return self::buildLandingOptionEntry($landingKey, (string) $modKey, $mod);
                        }
                    }
                }
            }
        }

        // 3. Fallback to first available option
        return reset($options) ?: $options['login_only'];
    }

    /**
     * Build a normalized landing option dictionary from a module definition.
     *
     * @param string               $landingKey
     * @param string               $modKey
     * @param array<string, mixed> $mod
     *
     * @return array<string, mixed>
     */
    private static function buildLandingOptionEntry(string $landingKey, string $modKey, array $mod): array
    {
        return [
            'key'            => $landingKey,
            'moduleKey'      => $modKey,
            'moduleTitle'    => $mod['title'] ?? $mod['name'] ?? ucfirst($modKey),
            'label'          => $mod['landing']['label'] ?? ($mod['title'] ?? ucfirst($landingKey)),
            'shortTitle'     => $mod['landing']['shortTitle'] ?? ($mod['title'] ?? ucfirst($landingKey)),
            'badge'          => $mod['landing']['badge'] ?? lang('ModuleMng.manager.default_landing_badge'),
            'description'    => $mod['landing']['description'] ?? ($mod['description'] ?? ''),
            'siteTitle'      => $mod['landing']['siteTitle'] ?? ($mod['name'] ?? lang('App.fallback_brand.title')),
            'siteSlogan'     => $mod['landing']['siteSlogan'] ?? '',
            'siteEmail'      => $mod['landing']['siteEmail'] ?? '',
            'view'           => $mod['landing']['view'] ?? ($modKey . '/landing/index'),
            'logoView'       => $mod['landing']['logoView'] ?? ($modKey . '/landing/logo'),
            'domainKeywords' => (array) ($mod['landing']['domainKeywords'] ?? []),
            'color'          => $mod['landing']['color'] ?? ($mod['color'] ?? 'brand'),
            'icon'           => $mod['landing']['icon'] ?? ($mod['icon'] ?? 'grid'),
            'faviconSvg'     => (string) ($mod['landing']['faviconSvg'] ?? ''),
        ];
    }

    /**
     * Load module settings tab definitions declared in `Config/Module.php` (`settingsTabs`).
     * Rendered inside `/modulemng` (`ModuleMng`).
     *
     * @param array<string, mixed> $mod
     *
     * @return list<array<string, mixed>>
     */
    public static function loadModuleSettingsTabs(array $mod): array
    {
        return ! empty($mod['settingsTabs']) && is_array($mod['settingsTabs'])
            ? array_values($mod['settingsTabs'])
            : [];
    }

    /**
     * Load profile tab definitions declared in `Config/Module.php` (`profileTabs`).
     *
     * @param array<string, mixed> $mod
     * @return list<array<string, mixed>>
     */
    public static function loadModuleProfileTabs(array $mod): array
    {
        return ! empty($mod['profileTabs']) && is_array($mod['profileTabs'])
            ? array_values($mod['profileTabs'])
            : [];
    }

    /**
     * Load user-management tab definitions declared in `Config/Module.php` (`usermngTabs`),
     * plus any `profileTabs` definitions whose `scopes` array includes `'usermng'`.
     *
     * @param array<string, mixed> $mod
     * @return list<array<string, mixed>>
     */
    public static function loadModuleUserMngTabs(array $mod): array
    {
        $tabs = ! empty($mod['usermngTabs']) && is_array($mod['usermngTabs'])
            ? array_values($mod['usermngTabs'])
            : [];

        $existingKeys = array_column($tabs, 'key');
        foreach (self::loadModuleProfileTabs($mod) as $pTab) {
            $scopes = (array) ($pTab['scopes'] ?? ['profile', 'usermng']);
            $pKey   = (string) ($pTab['key'] ?? '');
            if (in_array('usermng', $scopes, true) && ! in_array($pKey, $existingKeys, true)) {
                $tabs[] = $pTab;
            }
        }

        return $tabs;
    }

    /**
     * Load dashboard tab definitions declared in `Config/Module.php` (`dashboardTabs`).
     *
     * @param array<string, mixed> $mod
     * @return list<array<string, mixed>>
     */
    public static function loadModuleDashboardTabs(array $mod): array
    {
        return ! empty($mod['dashboardTabs']) && is_array($mod['dashboardTabs'])
            ? array_values($mod['dashboardTabs'])
            : [];
    }

    /**
     * Gather all dynamic Dashboard tabs (`AddTabs/DashboardTab/`) declared by active modules,
     * enriched with live KPI/summary data from each module's `AddTabs/DashboardTab/Handler.php`.
     *
     * @return list<array<string, mixed>>
     */
    public static function getDashboardTabs(): array
    {
        $tabs               = [];
        $modules            = ModuleManager::getAllDiscoveredModules();
        $req                = function_exists('service') ? service('request') : null;
        $rawTab             = ($req !== null && method_exists($req, 'getGet')) ? $req->getGet('tab') : null;
        $requestedTab       = is_string($rawTab) ? trim($rawTab) : '';
        $actor              = (function_exists('auth') && auth()->loggedIn()) ? auth()->user() : null;
        $canPreviewDisabled = ($actor instanceof \CodeIgniter\Shield\Entities\User) && $actor->can('modulemng.access');

        foreach ($modules as $modKey => $mod) {
            if (empty($mod['hasDashboardTab'])) {
                continue;
            }
            if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)
                && ! \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost((string) $modKey)
            ) {
                continue;
            }

            $isDashboardActive = ! empty($mod['enabled']) && ! empty($mod['features']['dashboardActive']);
            if (! $isDashboardActive && (! $canPreviewDisabled || $requestedTab === '')) {
                continue;
            }

            $dashboardTabs = self::loadModuleDashboardTabs($mod);
            foreach ($dashboardTabs as $tabDef) {
                $tabKey = (string) ($tabDef['key'] ?? $modKey);
                if (! $isDashboardActive && $requestedTab !== $tabKey) {
                    continue;
                }

                if (! ($actor instanceof \CodeIgniter\Shield\Entities\User)
                    || ! self::checkUserModuleTabPermission($actor, $mod, $tabDef, 'access')) {
                    continue;
                }

                $handlerClass = (string) ($tabDef['handler'] ?? '');
                $tabData      = [];
                if ($handlerClass !== '' && class_exists($handlerClass) && method_exists($handlerClass, 'getData')) {
                    try {
                        $tabData = (array) $handlerClass::getData();
                    } catch (\Throwable $e) {
                        $tabData = [];
                    }
                }

                $resolvedModTitle = (string) ($mod['title'] ?? $mod['name'] ?? ucfirst($modKey));
                $resolvedSubtitle = (string) ($tabDef['subtitle'] ?? ($mod['description'] ?? ''));
                $vueComp          = (string) ($tabDef['vueComponent'] ?? '');
                $tabView          = (string) ($tabDef['view'] ?? '');
                $fallbackHtml     = '';

                if ($tabView !== '' && ($vueComp === '' || ! ModuleDiscoveryLibrary::isVueComponentBuilt($vueComp))) {
                    try {
                        $fallbackHtml = view($tabView, ['dTab' => ['key' => $tabKey, 'moduleKey' => $modKey, 'data' => $tabData], 'tabData' => $tabData], ['saveData' => false]);
                    } catch (\Throwable $e) {
                        $fallbackHtml = '';
                    }
                }

                $tabs[] = [
                    'key' => $tabKey, 'moduleKey' => $modKey, 'module' => $resolvedModTitle, 'moduleTitle' => $resolvedModTitle,
                    'moduleEnabled' => ! empty($mod['enabled']), 'dashboardActive' => ! empty($mod['features']['dashboardActive']),
                    'title' => (string) ($tabDef['title'] ?? ($mod['name'] ?? ucfirst($modKey))),
                    'subtitle' => $resolvedSubtitle, 'description' => $resolvedSubtitle,
                    'icon' => (string) ($tabDef['icon'] ?? 'pi pi-chart-bar'),
                    'badge' => (string) ($tabDef['badge'] ?? ($mod['name'] ?? ucfirst($modKey))),
                    'color' => (string) ($mod['color'] ?? 'brand'), 'view' => $tabView,
                    'vueComponent' => $vueComp, 'data' => $tabData, 'fallbackHtml' => $fallbackHtml,
                ];
            }
        }

        return $tabs;
    }

    /**
     * Compute a deterministic SHA-256 hash over a module settings tab's scalar/boolean values map.
     *
     * @param array<string, mixed> $valuesMap Normalized tab field values keyed by field name
     *
     * @return string 64-character hex digest
     */
    public static function computeSettingsTabHash(array $valuesMap): string
    {
        $normalized = [];
        foreach ($valuesMap as $k => $v) {
            if (is_bool($v)) {
                $normalized[(string) $k] = $v;
            } elseif (is_scalar($v)) {
                $normalized[(string) $k] = trim((string) $v);
            } else {
                $normalized[(string) $k] = '';
            }
        }
        ksort($normalized);
        $json = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash('sha256', $json !== false ? $json : '{}');
    }

    /**
     * Gather all dynamic Site Settings tabs (`AddTabs/SettingsTab/Config.php`) declared by modules,
     * enriched with current values from `setting()`.
     *
     * @return list<array<string, mixed>>
     */
    public static function getSettingsTabs(): array
    {
        $tabs    = [];
        $modules = ModuleManager::getAllDiscoveredModules();
        $actor   = (function_exists('auth') && auth()->loggedIn()) ? auth()->user() : null;

        if (! is_cli()) {
            if (! ($actor instanceof \CodeIgniter\Shield\Entities\User)) {
                return [];
            }
            if (! $actor->can('modulemng.access')) {
                return [];
            }
        }

        foreach ($modules as $modKey => $mod) {
            if (empty($mod['hasSettingsTab'])) {
                continue;
            }
            if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)
                && ! \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost((string) $modKey)
            ) {
                continue;
            }
            $settingsTabs = self::loadModuleSettingsTabs($mod);
            if ($settingsTabs === []) {
                continue;
            }
            $isModEnabled     = ! empty($mod['enabled']);
            $isSettingsActive = ! empty($mod['features']['settingsActive']);

            foreach ($settingsTabs as $tabDef) {
                $canTabAccess = is_cli()
                    || ($actor instanceof \CodeIgniter\Shield\Entities\User && self::checkUserModuleTabPermission($actor, $mod, $tabDef, 'access'));
                if (! $canTabAccess) {
                    continue;
                }

                $tabKey         = (string) ($tabDef['key'] ?? $modKey);
                $resolvedFields = [];
                $valuesMap      = [];

                foreach ((array) ($tabDef['fields'] ?? []) as $field) {
                    $fName      = (string) ($field['name'] ?? '');
                    $fType      = (string) ($field['type'] ?? 'text');
                    $settingKey = (string) ($field['settingKey'] ?? (ucfirst($modKey) . '.' . $fName));
                    $defaultVal = $field['default'] ?? '';

                    try {
                        $currentVal = function_exists('setting') ? setting($settingKey) : null;
                    } catch (\Throwable $e) {
                        $currentVal = null;
                    }
                    if ($currentVal === null) {
                        $currentVal = $defaultVal;
                    }
                    $currentVal = ($fType === 'boolean' || $fType === 'switch') ? (bool) $currentVal : (string) $currentVal;

                    $resolvedFields[] = [
                        'name' => $fName, 'settingKey' => $settingKey, 'label' => (string) ($field['label'] ?? $fName),
                        'description' => (string) ($field['description'] ?? ''), 'type' => $fType,
                        'placeholder' => (string) ($field['placeholder'] ?? ''), 'colSpan' => (int) ($field['colSpan'] ?? 1),
                        'options' => (array) ($field['options'] ?? []), 'value' => $currentVal,
                    ];
                    $valuesMap[$fName] = $currentVal;
                }

                $canTabSave = is_cli()
                    || ($actor instanceof \CodeIgniter\Shield\Entities\User
                        && $actor->can('modulemng.action')
                        && self::checkUserModuleTabPermission($actor, $mod, $tabDef, 'action'));

                $tabs[] = [
                    'key' => $tabKey, 'moduleKey' => $modKey,
                    'moduleTitle' => (string) ($mod['title'] ?? $mod['name'] ?? ucfirst($modKey)),
                    'moduleEnabled' => $isModEnabled, 'settingsActive' => $isSettingsActive,
                    'canSave' => $canTabSave,
                    'valuesHash' => self::computeSettingsTabHash($valuesMap),
                    'title' => (string) ($tabDef['title'] ?? ($mod['name'] ?? ucfirst($modKey))),
                    'subtitle' => (string) ($tabDef['subtitle'] ?? ($mod['description'] ?? '')),
                    'icon' => (string) ($tabDef['icon'] ?? 'pi pi-cog'),
                    'badge' => (string) ($tabDef['badge'] ?? ($mod['name'] ?? ucfirst($modKey))),
                    'color' => (string) ($mod['color'] ?? 'brand'), 'fields' => $resolvedFields, 'values' => $valuesMap,
                ];
            }
        }

        return $tabs;
    }

    /**
     * Save values for a module-contributed Site Settings tab (`AddTabs/SettingsTab/Config.php`) into `codeigniter4/settings`.
     * Supports optimistic concurrency locking via optional `expectedTabHash`.
     *
     * @param string               $tabKey
     * @param array<string, mixed> $inputData
     *
     * @return array{success: bool, conflict?: bool, message: string, values?: array<string, mixed>, valuesHash?: string}
     */
    public static function saveSettingsTab(string $tabKey, array $inputData): array
    {
        $modules  = ModuleManager::getInstalledModules();
        $foundTab = null;
        $foundMod = null;

        foreach ($modules as $modKey => $mod) {
            if (empty($mod['hasSettingsTab'])) {
                continue;
            }
            if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)
                && ! \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost((string) $modKey)
            ) {
                continue;
            }
            foreach (self::loadModuleSettingsTabs($mod) as $tabDef) {
                $k = (string) ($tabDef['key'] ?? $modKey);
                if ($k === $tabKey) {
                    $foundTab = $tabDef;
                    $foundMod = $mod;
                    break 2;
                }
            }
        }

        if (! $foundTab || ! $foundMod || empty($foundMod['features']['settingsActive'])) {
            return ['success' => false, 'message' => lang('ModuleMng.settings_tab_missing')];
        }

        $actor = (function_exists('auth') && auth()->loggedIn()) ? auth()->user() : null;
        if (! ($actor instanceof \CodeIgniter\Shield\Entities\User)
            || ! $actor->can('modulemng.action')
            || ! self::checkUserModuleTabPermission($actor, $foundMod, $foundTab, 'action')
        ) {
            return ['success' => false, 'forbidden' => true, 'message' => lang('ModuleMng.unauthorized')];
        }

        $modKey          = (string) $foundMod['key'];
        $settingsService = service('settings');
        $inputData       = \Modules\ModuleMng\Validation\ModuleMngValidation::normalizeInput($inputData);
        $currentMap      = [];

        foreach ((array) ($foundTab['fields'] ?? []) as $field) {
            $fName      = (string) ($field['name'] ?? '');
            $fType      = (string) ($field['type'] ?? 'text');
            $settingKey = (string) ($field['settingKey'] ?? (ucfirst($modKey) . '.' . $fName));
            if ($fName === '') {
                continue;
            }
            $curVal = $settingsService->get($settingKey);
            if ($curVal === null) {
                $curVal = $field['default'] ?? '';
            }
            $currentMap[$fName] = ($fType === 'boolean' || $fType === 'switch') ? (bool) $curVal : (string) $curVal;
        }

        $expectedHash = trim((string) ($inputData['expectedTabHash'] ?? ''));
        $currentHash  = self::computeSettingsTabHash($currentMap);
        if ($expectedHash === '' || ! hash_equals($currentHash, $expectedHash)) {
            return ['success' => false, 'conflict' => true, 'message' => lang('ModuleMng.stale_conflict_err')];
        }

        $tabRules = \Modules\ModuleMng\Validation\ModuleMngValidation::buildSettingsTabRules($foundTab);
        if ($tabRules !== []) {
            $validation = service('validation');
            $validation->reset();
            $validation->setRules($tabRules);
            if (! $validation->run($inputData)) {
                return [
                    'success' => false,
                    'message' => implode(' ', $validation->getErrors()),
                ];
            }
        }

        $finalValues = $currentMap;
        $changes     = [];
        try {
            foreach ((array) ($foundTab['fields'] ?? []) as $field) {
                $fName      = (string) ($field['name'] ?? '');
                $fType      = (string) ($field['type'] ?? 'text');
                $settingKey = (string) ($field['settingKey'] ?? (ucfirst($modKey) . '.' . $fName));
                if ($fName === '') {
                    continue;
                }

                $oldVal = $currentMap[$fName] ?? (($fType === 'boolean' || $fType === 'switch') ? false : '');
                if ($fType === 'boolean' || $fType === 'switch') {
                    $raw = $inputData[$fName] ?? false;
                    $val = ! empty($raw) && ($raw === '1' || $raw === 1 || $raw === true || $raw === 'true' || $raw === 'on');
                    $settingsService->set($settingKey, (bool) $val);
                    $finalValues[$fName] = (bool) $val;
                    if ((bool) $oldVal !== (bool) $val) {
                        $changes[$fName] = ['old' => (bool) $oldVal, 'new' => (bool) $val];
                    }
                } elseif (array_key_exists($fName, $inputData)) {
                    $val = is_scalar($inputData[$fName]) ? trim((string) $inputData[$fName]) : '';
                    $settingsService->set($settingKey, $val);
                    $finalValues[$fName] = $val;
                    if ((string) $oldVal !== $val) {
                        $changes[$fName] = ['old' => (string) $oldVal, 'new' => $val];
                    }
                }
            }

            return [
                'success'    => true,
                'message'    => ($foundTab['title'] ?? lang('ModuleMng.module_default_label')) . lang('ModuleMng.settings_saved_sfx'),
                'values'     => $finalValues,
                'changes'    => $changes,
                'valuesHash' => self::computeSettingsTabHash($finalValues),
            ];
        } catch (\Throwable $e) {
            log_message('error', '[ModuleAddTabsLibrary] saveSettingsTab failed: {msg}', ['msg' => $e->getMessage()]);

            return [
                'success' => false,
                'message' => rtrim((string) lang('ModuleMng.settings_save_err'), ': '),
            ];
        }
    }
}
