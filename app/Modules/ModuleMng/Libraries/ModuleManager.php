<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * Central Plug-and-Play Module Discovery, Lifecycle & Manifest Manager.
 *
 * Scans `app/Modules/{ModuleName}/Config/Module.php` to dynamically provide:
 * - Discovered & Enabled modules metadata (with Enable/Disable lifecycle without deleting folders)
 * - Available Landing Page themes for Site Settings & Home routing (`ModuleAddTabsLibrary`)
 * - Module-contributed Auth Groups, Permissions, and Matrix for Shield (`ModuleRbacStatusLibrary`)
 * - Route availability checks for dynamic Sidebar Menu filtering
 * - Dynamic User/Profile tabs (`profileTabs`), Dashboard tabs (`dashboardTabs`), and Site Settings tabs (`settingsTabs`) (`ModuleAddTabsLibrary`, `ModuleUserTabsLibrary`)
 * - Module installation, updates, metadata editing, and SQL/Menu/RBAC sync (`ModuleLifecycleLibrary`, `ModuleSyncSetupLibrary`)
 */
final class ModuleManager
{

    /**
     * Mandatory core module folders required for the platform to boot.
     * If any of these folders or their `Config/Module.php` manifest is missing on disk,
     * `verifyCoreModulesOrFail()` halts execution immediately.
     *
     * @var list<string>
     */
    public const REQUIRED_CORE_MODULES = [
        'ModuleMng',
        'ThemeMng',
        'SettingsMng',
        'UserMng',
        'RoleMng',
        'MenuMng',
        'Profile',
        'LegalMng',
    ];

    /**
     * Verify that all mandatory core modules (`REQUIRED_CORE_MODULES`) exist on disk.
     * Throws a descriptive RuntimeException if any core module has been deleted.
     *
     * @return void
     */
    public static function verifyCoreModulesOrFail(): void
    {
        $missing = [];
        foreach (self::REQUIRED_CORE_MODULES as $coreFolder) {
            $manifestPath = APPPATH . 'Modules/' . $coreFolder . '/Config/Module.php';
            if (! is_file($manifestPath)) {
                $missing[] = $coreFolder;
            }
        }

        if ($missing !== []) {
            throw new \RuntimeException(
                lang('ModuleMng.manager.core_integrity_err', [implode(', ', $missing)])
            );
        }
    }

    /** @var array<string, array<string, array<string, mixed>>> Discovered manifests keyed by locale and module key */
    protected static array $allModulesCache = [];

    /** @var array<string, array<string, mixed>>|null Cached `systemmodules` rows keyed by lowercase `module_key` */
    protected static ?array $dbModuleStatesCache = null;

    /** @var array<string, bool>|null Lightweight lookup map of enabled module keys/folders */
    protected static ?array $enabledLookupCache = null;

    /** @var list<array<string, mixed>>|null Per-request raw `systemmodules` table rows cache */
    protected static ?array $rawSystemModulesRows = null;

    /** @var bool Static re-entrancy guard preventing recursive discovery loops */
    private static bool $isResolvingEnabled = false;

    /**
     * Resets only in-memory per-request static caches (safe for FrankenPHP Worker Mode between requests).
     *
     * @return void
     */
    public static function resetRequestState(): void
    {
        self::$allModulesCache      = [];
        self::$dbModuleStatesCache  = null;
        self::$enabledLookupCache   = null;
        self::$rawSystemModulesRows = null;
        self::$isResolvingEnabled   = false;
        ModuleDiscoveryLibrary::resetRequestState();
        ModuleAddTabsLibrary::clearShieldUsersCache();
    }

    /**
     * Clear in-memory, file-backed, and cross-module static caches when module state changes,
     * and immediately re-warm the bootstrap enabled-modules JSON map so subsequent requests never boot cold.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::resetRequestState();
        ModuleDiscoveryLibrary::clearManifestCache();
        if (class_exists(\Modules\MenuMng\Models\MenuModel::class)) {
            \Modules\MenuMng\Models\MenuModel::clearCache();
        }
        if (class_exists(\Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::class)) {
            \Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::clearCache();
        }
        if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)) {
            \Modules\SettingsMng\Libraries\HostProfileLibrary::clearCache();
        }
        self::$enabledLookupCache = ModuleDiscoveryLibrary::warmEnabledLookupCache(self::REQUIRED_CORE_MODULES);
    }

    /**
     * Fetch all rows from `systemmodules` once per request.
     *
     * @param \CodeIgniter\Database\BaseConnection $db
     *
     * @return list<array<string, mixed>>
     */
    protected static function getRawSystemModulesRows(\CodeIgniter\Database\BaseConnection $db): array
    {
        if (self::$rawSystemModulesRows !== null) {
            return self::$rawSystemModulesRows;
        }

        if (! $db->tableExists('systemmodules')) {
            self::$rawSystemModulesRows = [];

            return [];
        }

        self::$rawSystemModulesRows = class_exists(\Modules\ModuleMng\Models\SystemModuleModel::class)
            ? (new \Modules\ModuleMng\Models\SystemModuleModel())->getAllRows()
            : $db->table('systemmodules')->get()->getResultArray();

        return self::$rawSystemModulesRows;
    }

    /**
     * Normalize any short/legacy icon name into a full PrimeIcons class string ('pi pi-*').
     *
     * @param string $icon
     *
     * @return string
     */
    public static function normalizeIconClass(string $icon): string
    {
        return ModuleDiscoveryLibrary::normalizeIconClass($icon);
    }

    /**
     * Load installed module records from `systemmodules` SQL table.
     *
     * @param array<string, array<string, mixed>> $discoveredModules
     *
     * @return array<string, array<string, mixed>>
     */
    protected static function syncAndGetDbModuleStates(array $discoveredModules): array
    {
        if (self::$dbModuleStatesCache !== null) {
            return self::$dbModuleStatesCache;
        }

        $states         = [];
        $pendingSeeders = [];

        try {
            $db = \Config\Database::connect();
            if (! $db->tableExists('systemmodules')) {
                self::$dbModuleStatesCache = [];

                return [];
            }

            $rows           = self::getRawSystemModulesRows($db);
            $hydrated       = ModuleSyncSetupLibrary::hydrateDbModuleStates($discoveredModules, $rows, $db);
            $states         = $hydrated['states'];
            $pendingSeeders = $hydrated['pendingSeeders'];
        } catch (\Throwable $e) {
            $states = [];
        }

        self::$dbModuleStatesCache = $states;
        ModuleSyncSetupLibrary::runPendingSeeders($pendingSeeders);

        return self::$dbModuleStatesCache;
    }

    /**
     * Scan `app/Modules/{ModuleName}/Config/Module.php` and return ALL discovered modules on disk
     * (installed, active, passive, and uninstalled), reading metadata from `systemmodules` DB once installed.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getAllDiscoveredModules(): array
    {
        $locale = ModuleDiscoveryLibrary::resolveActiveLocale();
        if (! isset(self::$allModulesCache[$locale])) {
            self::$allModulesCache[$locale] = ModuleDiscoveryLibrary::scanManifestsOnDisk($locale);
        }

        $dbStates = self::syncAndGetDbModuleStates(self::$allModulesCache[$locale]);

        return ModuleSyncSetupLibrary::mergeDbStatesIntoDiscoveredModules(self::$allModulesCache[$locale], $dbStates);
    }

    /**
     * Discover and return all ACTIVE (installed & enabled) modules keyed by their module `key`.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getInstalledModules(): array
    {
        return array_filter(
            self::getAllDiscoveredModules(),
            static fn (array $mod): bool => ! empty($mod['installed']) && ! empty($mod['enabled'])
        );
    }

    /**
     * Check whether a module is currently installed AND enabled.
     *
     * @param string $key Module key
     * @return bool
     */
    public static function isInstalled(string $key): bool
    {
        if (isset(self::$allModulesCache[ModuleDiscoveryLibrary::resolveActiveLocale()])) {
            $modules = self::getInstalledModules();

            return isset($modules[strtolower($key)]);
        }

        return self::isModuleFolderEnabled($key);
    }

    /**
     * Check whether a module folder is installed and enabled (JSON-cached for early boot, fail-closed on cold boot).
     *
     * @param string $folderName PascalCase folder or module key
     * @return bool
     */
    public static function isModuleFolderEnabled(string $folderName): bool
    {
        $folderLower = strtolower(trim($folderName));
        if (ModuleDiscoveryLibrary::isCoreModuleFolder($folderLower)) {
            return true;
        }

        if (self::$isResolvingEnabled) {
            return false;
        }

        if (isset(self::$allModulesCache[ModuleDiscoveryLibrary::resolveActiveLocale()])) {
            foreach (self::getAllDiscoveredModules() as $mod) {
                if (strtolower((string) ($mod['folder'] ?? '')) === $folderLower || $mod['key'] === $folderLower) {
                    return ! empty($mod['installed']) && ! empty($mod['enabled']);
                }
            }

            return false;
        }

        if (self::$enabledLookupCache === null) {
            $cachedEntry = ModuleDiscoveryLibrary::readEnabledLookupCache();
            if ($cachedEntry !== null) {
                self::$enabledLookupCache = $cachedEntry['modules'];

                return isset(self::$enabledLookupCache[$folderLower]);
            }

            try {
                $discoveringProp = new \ReflectionProperty(\CodeIgniter\Config\BaseConfig::class, 'discovering');
                if ($discoveringProp->getValue() === true) {
                    // Fail-closed during Registrar discovery when bootstrap map is absent; CoreRuntimeFilter warms it post-boot.
                    return false;
                }
            } catch (\Throwable $e) {
            }

            if (ModuleDiscoveryLibrary::isDbUnavailableForRequest()) {
                return false;
            }

            self::$isResolvingEnabled = true;

            try {
                $db                       = \Config\Database::connect();
                $rows                     = self::getRawSystemModulesRows($db);
                $lookup                   = ModuleDiscoveryLibrary::buildEnabledLookupFromRows($rows, self::REQUIRED_CORE_MODULES);
                self::$enabledLookupCache = $lookup;
                ModuleDiscoveryLibrary::writeEnabledLookupCacheFile($lookup);
            } catch (\Throwable $e) {
                ModuleDiscoveryLibrary::markDbUnavailableForRequest();

                return false;
            } finally {
                self::$isResolvingEnabled = false;
            }
        }

        return isset(self::$enabledLookupCache[$folderLower]);
    }

    /**
     * Ensures the bootstrap enabled-modules JSON map exists and is within TTL after Config discovery.
     *
     * @return void
     */
    public static function ensureBootstrapEnabledMapReady(): void
    {
        $warmed = ModuleDiscoveryLibrary::ensureBootstrapEnabledMapReady(self::REQUIRED_CORE_MODULES);
        if ($warmed !== null) {
            self::$enabledLookupCache = $warmed;
        }
    }

    /**
     * Return a map of module keys to boolean installation/enabled status.
     *
     * @param list<string> $expectedKeys
     *
     * @return array<string, bool>
     */
    public static function getInstallationMap(array $expectedKeys = []): array
    {
        $installed = self::getInstalledModules();
        $map       = [];

        foreach ($expectedKeys as $k) {
            $map[$k] = isset($installed[$k]);
        }

        foreach (array_keys($installed) as $k) {
            $map[$k] = true;
        }

        return $map;
    }

    /**
     * Determine whether a menu route path is valid for the currently installed & enabled modules.
     * If a route belongs to a removed or disabled module,
     * returns false so `MenuModel` hides it automatically.
     *
     * @param string $routePath
     *
     * @return bool
     */
    public static function isRouteAvailable(string $routePath): bool
    {
        $available = ModuleDiscoveryLibrary::isRouteAvailable(
            $routePath,
            self::getAllDiscoveredModules(),
            self::getInstalledModules()
        );
        if (! $available) {
            return false;
        }

        if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)) {
            return \Modules\SettingsMng\Libraries\HostProfileLibrary::isRoutePathAllowedForHost($routePath);
        }

        return true;
    }

    /**
     * Check whether all required dependencies for the given module are installed and enabled.
     *
     * @param string $moduleKey
     * @return list<string>
     */
    public static function checkMissingDependencies(string $moduleKey): array
    {
        return ModuleLifecycleLibrary::checkMissingDependencies($moduleKey);
    }

    /**
     * Find modules that depend on `$moduleKey` (`requires`).
     *
     * @param string $moduleKey
     * @param bool   $onlyActive
     * @return list<string>
     */
    public static function checkReverseDependents(string $moduleKey, bool $onlyActive = true): array
    {
        return ModuleLifecycleLibrary::checkReverseDependents($moduleKey, $onlyActive);
    }

    /**
     * Install a module for the first time (`Install` step).
     *
     * @param string $moduleKey
     * @return array{success: bool, message: string}
     */
    public static function installModule(string $moduleKey): array
    {
        $res = ModuleLifecycleLibrary::installModule($moduleKey);
        self::$enabledLookupCache = ModuleDiscoveryLibrary::warmEnabledLookupCache(self::REQUIRED_CORE_MODULES);

        return $res;
    }

    /**
     * Update an already-installed module (`Update` step).
     *
     * @param string $moduleKey
     * @return array{success: bool, message: string}
     */
    public static function updateModule(string $moduleKey): array
    {
        $res = ModuleLifecycleLibrary::updateModule($moduleKey);
        self::$enabledLookupCache = ModuleDiscoveryLibrary::warmEnabledLookupCache(self::REQUIRED_CORE_MODULES);

        return $res;
    }

    /**
     * Update module metadata directly in `systemmodules`.
     *
     * @param string               $moduleKey
     * @param array<string, mixed> $input
     * @return array{success: bool, message: string}
     */
    public static function updateModuleInfo(string $moduleKey, array $input): array
    {
        return ModuleLifecycleLibrary::updateModuleInfo($moduleKey, $input);
    }

    /**
     * Enable or disable an installed non-core module in `systemmodules`.
     *
     * @param string $moduleKey
     * @param bool   $enabled
     * @return array{success: bool, enabled?: bool, message: string}
     */
    public static function setModuleEnabled(string $moduleKey, bool $enabled): array
    {
        $res = ModuleLifecycleLibrary::setModuleEnabled($moduleKey, $enabled);
        self::$enabledLookupCache = ModuleDiscoveryLibrary::warmEnabledLookupCache(self::REQUIRED_CORE_MODULES);

        return $res;
    }

    /**
     * Uninstall a passive non-core module (`Uninstall` step).
     *
     * @param string $moduleKey Target module identifier
     * @param bool   $purgeData When true, drops module tables by regressing module migrations to batch 0
     * @return array{success: bool, message: string}
     */
    public static function uninstallModule(string $moduleKey, bool $purgeData = false): array
    {
        $res = ModuleLifecycleLibrary::uninstallModule($moduleKey, $purgeData);
        self::$enabledLookupCache = ModuleDiscoveryLibrary::warmEnabledLookupCache(self::REQUIRED_CORE_MODULES);

        return $res;
    }

    /**
     * Toggle a specific sub-feature (`landing`, `profile`, `settings`, `menu`) of a module.
     *
     * @param string    $moduleKey
     * @param string    $feature
     * @param bool|null $targetState
     * @return array{success: bool, feature?: string, active?: bool, message: string}
     */
    public static function toggleModuleFeature(string $moduleKey, string $feature, ?bool $targetState = null): array
    {
        return ModuleLifecycleLibrary::toggleModuleFeature($moduleKey, $feature, $targetState);
    }

    /**
     * Synchronize or reset a module's SQL tables, sidebar menu items, or RBAC permissions.
     *
     * @param string $moduleKey
     * @param string $scope
     * @param bool   $runMigrations
     * @return array{success: bool, message: string}
     */
    public static function syncModuleSetup(string $moduleKey, string $scope = 'all', bool $runMigrations = true): array
    {
        $res = ModuleSyncSetupLibrary::syncModuleSetup($moduleKey, $scope, $runMigrations);
        self::$enabledLookupCache = ModuleDiscoveryLibrary::warmEnabledLookupCache(self::REQUIRED_CORE_MODULES);

        return $res;
    }

    /**
     * Dynamically build the list of available Landing Page options from enabled modules.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getLandingOptions(): array
    {
        return ModuleAddTabsLibrary::getLandingOptions();
    }

    /**
     * Resolve the active Landing Page & Brand configuration.
     *
     * @param string|null $host
     * @param string|null $configuredTheme
     * @return array<string, mixed>
     */
    public static function resolveActiveLanding(?string $host = null, ?string $configuredTheme = null): array
    {
        return ModuleAddTabsLibrary::resolveActiveLanding($host, $configuredTheme);
    }

    /**
     * Lazy-load `AddTabs/ModuleMngTab/Config.php` for a module.
     *
     * @param array<string, mixed> $mod
     * @return list<array<string, mixed>>
     */
    public static function loadModuleSettingsTabs(array $mod): array
    {
        return ModuleAddTabsLibrary::loadModuleSettingsTabs($mod);
    }

    /**
     * Lazy-load `AddTabs/ProfileTab/Config.php` for a module.
     *
     * @param array<string, mixed> $mod
     * @return list<array<string, mixed>>
     */
    public static function loadModuleProfileTabs(array $mod): array
    {
        return ModuleAddTabsLibrary::loadModuleProfileTabs($mod);
    }

    /**
     * Lazy-load `AddTabs/UserMngTab/Config.php` for a module.
     *
     * @param array<string, mixed> $mod
     * @return list<array<string, mixed>>
     */
    public static function loadModuleUserMngTabs(array $mod): array
    {
        return ModuleAddTabsLibrary::loadModuleUserMngTabs($mod);
    }

    /**
     * Lazy-load `AddTabs/DashboardTab/Config.php` for a module.
     *
     * @param array<string, mixed> $mod
     * @return list<array<string, mixed>>
     */
    public static function loadModuleDashboardTabs(array $mod): array
    {
        return ModuleAddTabsLibrary::loadModuleDashboardTabs($mod);
    }

    /**
     * Gather all dynamic Dashboard tabs declared by active modules.
     *
     * @return list<array<string, mixed>>
     */
    public static function getDashboardTabs(): array
    {
        return ModuleAddTabsLibrary::getDashboardTabs();
    }

    /**
     * Gather all dynamic Site Settings tabs declared by modules.
     *
     * @return list<array<string, mixed>>
     */
    public static function getSettingsTabs(): array
    {
        return ModuleAddTabsLibrary::getSettingsTabs();
    }

    /**
     * Save values for a module-contributed Site Settings tab.
     *
     * @param string               $tabKey
     * @param array<string, mixed> $inputData
     * @return array{success: bool, message: string, values?: array<string, mixed>}
     */
    public static function saveSettingsTab(string $tabKey, array $inputData): array
    {
        return ModuleAddTabsLibrary::saveSettingsTab($tabKey, $inputData);
    }

    /**
     * Gather all dynamic User/Profile tabs declared by enabled modules for a given scope.
     *
     * @param int    $userId
     * @param string $scope
     * @return list<array<string, mixed>>
     */
    public static function getProfileTabsForUser(int $userId, string $scope = 'profile'): array
    {
        return ModuleUserTabsLibrary::getProfileTabsForUser($userId, $scope);
    }

    /**
     * Persist form values for a specific module profile/usermng tab.
     *
     * @param string               $tabKey
     * @param int                  $userId
     * @param array<string, mixed> $inputData
     * @param string               $scope
     * @return array{success: bool, message: string, values?: array<string, string>}
     */
    public static function saveProfileTabForUser(string $tabKey, int $userId, array $inputData, string $scope = 'profile'): array
    {
        return ModuleUserTabsLibrary::saveProfileTabForUser($tabKey, $userId, $inputData, $scope);
    }

    /**
     * Lazy-load `AddTabs/UserMenuTab/Config.php` for a module.
     *
     * @param array<string, mixed> $mod
     * @return list<array<string, mixed>>
     */
    public static function loadModuleUserMenuTabs(array $mod): array
    {
        return ModuleUserTabsLibrary::loadModuleUserMenuTabs($mod);
    }

    /**
     * Gather all active top-right `UserMenu` notification tabs for the current user.
     *
     * @param int|null $userId
     * @return list<array<string, mixed>>
     */
    public static function getUserMenuTabs(?int $userId = null): array
    {
        return ModuleUserTabsLibrary::getUserMenuTabs($userId);
    }

    /**
     * Return ALL discovered modules on disk enriched with RBAC/SQL/Menu status.
     *
     * @param bool $includeSystemDetails When false, omits direct-permission user PII and detailed system topology
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getInstalledModulesWithStatus(bool $includeSystemDetails = true): array
    {
        return ModuleRbacStatusLibrary::getInstalledModulesWithStatus($includeSystemDetails);
    }

    /**
     * Return merged permission category labels and icons (Core + Enabled Modules).
     *
     * @return array<string, array{label: string, icon: string}>
     */
    public static function getPermissionCategoryMeta(): array
    {
        return ModuleRbacStatusLibrary::getPermissionCategoryMeta();
    }

    /**
     * Resolve localized title and description for a permission key.
     *
     * @param string $permName
     * @param string $registrarDesc
     * @return array{name: string, title: string, description: string}
     */
    public static function resolvePermissionMeta(string $permName, string $registrarDesc = ''): array
    {
        return ModuleRbacStatusLibrary::resolvePermissionMeta($permName, $registrarDesc);
    }

    /**
     * Return paginated users directly assigned to a specific RBAC permission.
     *
     * @param string $permission
     * @param string $search
     * @param int    $page
     * @param int    $perPage
     * @return array{permission: string, overallTotal: int, total: int, page: int, perPage: int, totalPages: int, users: list<array<string, mixed>>}
     */
    public static function getPermissionDirectUsersPaginated(string $permission, string $search = '', int $page = 1, int $perPage = 10): array
    {
        return ModuleRbacStatusLibrary::getPermissionDirectUsersPaginated($permission, $search, $page, $perPage);
    }

    /**
     * Revoke a directly assigned permission from a user.
     *
     * @param string $permission
     * @param int    $userId
     * @return array{success: bool, message: string, remainingCount?: int}
     */
    public static function revokeDirectPermissionFromUser(string $permission, int $userId): array
    {
        return ModuleRbacStatusLibrary::revokeDirectPermissionFromUser($permission, $userId);
    }
}
