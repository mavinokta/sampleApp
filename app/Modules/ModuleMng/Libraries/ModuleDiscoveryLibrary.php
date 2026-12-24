<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * Disk Manifest Scanner, Icon Normalizer & Route Prefix Matcher for ModuleManager.
 *
 * Keeps `ModuleManager` focused on orchestration and caching by encapsulating
 * disk discovery, legacy icon normalization, and route availability matching.
 */
final class ModuleDiscoveryLibrary
{
    /**
     * Dedicated directory under `WRITEPATH` for the bootstrap enabled-modules JSON map.
     * Kept outside `writable/cache/` so `cache()->clean()` never deletes it during runtime.
     *
     * @var string
     */
    public const ENABLED_MAP_DIR = 'modules';

    /**
     * Bootstrap enabled-modules JSON filename (`WRITEPATH/modules/enabled_modules_map.json`).
     *
     * @var string
     */
    public const ENABLED_MAP_FILE = 'enabled_modules_map.json';

    /**
     * Soft TTL in seconds before a node refreshes its local bootstrap enabled-modules snapshot.
     *
     * @var int
     */
    public const BOOTSTRAP_MAP_TTL = 300;

    /**
     * CI4 Cache TTL in seconds for locale-scoped module manifest snapshots.
     *
     * @var int
     */
    private const MANIFEST_CACHE_TTL = 3600;

    /**
     * Cached raw contents of Vite manifest (`public/dist/.vite/manifest.json`).
     *
     * @var string|null
     */
    private static ?string $viteManifestRaw = null;

    /**
     * Per-request DB-outage negative cache flag preventing repeated reconnect timeouts.
     *
     * @var bool
     */
    private static bool $dbUnavailableForRequest = false;

    /**
     * Per-request cache of normalized manifest prefix lists keyed by manifest field name.
     *
     * @var array<string, list<string>>
     */
    private static array $manifestPrefixesCache = [];

    /**
     * Per-request memoized snapshot of `writable/modules/enabled_modules_map.json` avoiding duplicate file reads.
     *
     * @var array{loaded: bool, entry: array{modules: array<string, bool>, stale: bool}|null}|null
     */
    private static ?array $enabledFileSnapshot = null;

    /**
     * Returns whether database connectivity already failed during the current request.
     *
     * @return bool
     */
    public static function isDbUnavailableForRequest(): bool
    {
        return self::$dbUnavailableForRequest;
    }

    /**
     * Marks database connectivity as unavailable for the remainder of the current request.
     *
     * @return void
     */
    public static function markDbUnavailableForRequest(): void
    {
        self::$dbUnavailableForRequest = true;
    }

    /**
     * Resets per-request static caches (safe for FrankenPHP Worker Mode between requests).
     *
     * @return void
     */
    public static function resetRequestState(): void
    {
        self::$dbUnavailableForRequest = false;
        self::$manifestPrefixesCache   = [];
        self::$enabledFileSnapshot     = null;
        ModuleTopologyLibrary::resetRequestState();
    }

    /**
     * Collects normalized route prefixes declared under `$manifestKey` (`banRecoveryPrefixes`,
     * `publicBypassPrefixes`, etc.) across all currently installed and enabled modules without DB queries.
     *
     * @param string $manifestKey Manifest array key holding lowercase route prefixes
     *
     * @return list<string>
     */
    public static function getActiveManifestPrefixes(string $manifestKey): array
    {
        if (isset(self::$manifestPrefixesCache[$manifestKey])) {
            return self::$manifestPrefixesCache[$manifestKey];
        }

        try {
            $unique = ModuleTopologyLibrary::getActiveManifestPrefixes($manifestKey);
        } catch (\Throwable $e) {
            return [];
        }

        self::$manifestPrefixesCache[$manifestKey] = $unique;

        return $unique;
    }

    /**
     * Checks whether a discovered module declares `protectedLifecycle => true` in its manifest,
     * requiring `superadmin` and Sudo Mode confirmation before disabling or uninstalling.
     *
     * @param string $moduleKey Lowercase module key
     *
     * @return bool
     */
    public static function isProtectedLifecycleModule(string $moduleKey): bool
    {
        try {
            return ModuleTopologyLibrary::isProtectedLifecycleModule($moduleKey);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Checks whether a folder name or module key belongs to the mandatory core module set.
     * Acts as the single canonical source of truth preventing drop-in manifest `isCore` self-elevation.
     *
     * @param string $folderOrKey PascalCase folder name or lowercase module key
     *
     * @return bool
     */
    public static function isCoreModuleFolder(string $folderOrKey): bool
    {
        $norm = strtolower(trim($folderOrKey));
        if ($norm === '' || $norm === 'core') {
            return true;
        }

        foreach (ModuleManager::REQUIRED_CORE_MODULES as $coreFolder) {
            if (strtolower($coreFolder) === $norm) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks whether a Vue 3 component (`{ComponentName}.vue`) is present in the compiled Vite manifest.
     *
     * @param string $componentName Vue component basename without `.vue`
     *
     * @return bool
     */
    public static function isVueComponentBuilt(string $componentName): bool
    {
        if ($componentName === '') {
            return false;
        }

        if (self::$viteManifestRaw === null) {
            $manifestPath          = FCPATH . 'dist/.vite/manifest.json';
            self::$viteManifestRaw = is_file($manifestPath) ? (string) file_get_contents($manifestPath) : '';
        }

        return self::$viteManifestRaw !== '' && str_contains(self::$viteManifestRaw, '/' . $componentName . '.vue');
    }

    /**
     * Normalize any short or legacy icon name into a full PrimeIcons class string (`pi pi-*`).
     *
     * @param string $icon Raw icon name or class string
     *
     * @return string
     */
    public static function normalizeIconClass(string $icon): string
    {
        $raw = trim($icon);
        if ($raw === '') {
            return 'pi pi-box';
        }
        if (str_starts_with($raw, 'pi ')) {
            return $raw;
        }
        if (str_starts_with($raw, 'pi-')) {
            return 'pi ' . $raw;
        }

        $legacyMap = [
            'layout-dashboard' => 'pi pi-th-large', 'grid' => 'pi pi-th-large', 'gridicon' => 'pi pi-th-large', 'layoutdashboardicon' => 'pi pi-th-large', 'home' => 'pi pi-home', 'homeicon' => 'pi pi-home',
            'foldericon' => 'pi pi-folder', 'folder-tree' => 'pi pi-folder', 'package' => 'pi pi-box', 'box' => 'pi pi-box', 'boxcubeicon' => 'pi pi-box', 'boxicon' => 'pi pi-box',
            'docsicon' => 'pi pi-file', 'pageicon' => 'pi pi-file', 'tableicon' => 'pi pi-table', 'credit-card' => 'pi pi-id-card', 'monitor' => 'pi pi-desktop', 'monitor-smartphone' => 'pi pi-desktop', 'desktop' => 'pi pi-desktop',
            'settings' => 'pi pi-cog', 'cog' => 'pi pi-cog', 'settingsicon' => 'pi pi-cog', 'settings-2' => 'pi pi-sliders-h', 'sliders' => 'pi pi-sliders-h', 'sliders-h' => 'pi pi-sliders-h',
            'percent' => 'pi pi-percentage', 'tag' => 'pi pi-tag', 'tags' => 'pi pi-tags', 'bookmark' => 'pi pi-bookmark', 'users-round' => 'pi pi-users', 'users' => 'pi pi-users', 'usergroupicon' => 'pi pi-users',
            'user-plus' => 'pi pi-user-plus', 'usercircleicon' => 'pi pi-user', 'user' => 'pi pi-user', 'pluginicon' => 'pi pi-shield', 'shield' => 'pi pi-shield', 'shield-check' => 'pi pi-shield',
            'palette' => 'pi pi-palette', 'award' => 'pi pi-star', 'star' => 'pi pi-star', 'sparkles' => 'pi pi-sparkles', 'staredicon' => 'pi pi-star', 'radio' => 'pi pi-wifi', 'wifi' => 'pi pi-wifi',
            'menu-square' => 'pi pi-bars', 'bars' => 'pi pi-bars', 'menuicon' => 'pi pi-bars', 'building-2' => 'pi pi-building', 'store' => 'pi pi-building', 'layers' => 'pi pi-list', 'list' => 'pi pi-list', 'listicon' => 'pi pi-list',
            'file-up' => 'pi pi-upload', 'database' => 'pi pi-database', 'file-question' => 'pi pi-question-circle', 'book-open' => 'pi pi-book', 'book' => 'pi pi-book', 'pen-tool' => 'pi pi-user-edit', 'history' => 'pi pi-history',
            'trash-2' => 'pi pi-trash', 'trashicon' => 'pi pi-trash', 'trashiconlg' => 'pi pi-trash', 'globe' => 'pi pi-globe', 'calendericon' => 'pi pi-calendar', 'calendar2line' => 'pi pi-calendar',
            'piecharticon' => 'pi pi-chart-pie', 'barcharticon' => 'pi pi-chart-bar', 'archiveicon' => 'pi pi-inbox', 'mailbox' => 'pi pi-inbox', 'mailicon' => 'pi pi-envelope', 'chaticon' => 'pi pi-comments',
            'message2line' => 'pi pi-comments', 'drafticon' => 'pi pi-file-edit', 'flagicon' => 'pi pi-flag', 'infoicon' => 'pi pi-info-circle', 'infocircleicon' => 'pi pi-info-circle', 'paperclipicon' => 'pi pi-paperclip',
            'supporticon' => 'pi pi-headphones', 'taskicon' => 'pi pi-check-square', 'bellicon' => 'pi pi-bell', 'refreshicon' => 'pi pi-refresh', 'sendicon' => 'pi pi-send', 'checkicon' => 'pi pi-check', 'plusicon' => 'pi pi-plus', 'logouticon' => 'pi pi-sign-out',
        ];

        return $legacyMap[strtolower($raw)] ?? 'pi pi-box';
    }

    /**
     * Removes all locale-scoped module manifest cache entries, legacy PHP cache files,
     * and `FileLocatorCache` from the active cache store.
     *
     * @return void
     */
    public static function clearManifestCache(): void
    {
        self::$manifestPrefixesCache = [];
        self::$enabledFileSnapshot   = null;
        ModuleTopologyLibrary::clearCache();

        try {
            $cache = cache();
            $cache->deleteMatching('module_manifests_*');
            $cache->delete(\Modules\ModuleMng\Models\SystemModuleModel::CACHE_KEY);
            foreach (array_unique(['tr', 'en', 'de', self::resolveActiveLocale()]) as $loc) {
                $cache->delete('module_manifests_v1_' . $loc);
            }
        } catch (\Throwable $e) {
            // Non-fatal if cache driver does not support pattern deletion or is temporarily unavailable
        }

        foreach (glob(WRITEPATH . 'cache' . DIRECTORY_SEPARATOR . 'module_manifests_*.php') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        try {
            $activeLocator = \Config\Services::locator();
            if ($activeLocator instanceof \CodeIgniter\Autoloader\FileLocatorCached) {
                $activeLocator->deleteCache();
            }
        } catch (\Throwable $e) {
            // Fall back to direct file deletion below
        }

        $locatorCacheFile = WRITEPATH . 'cache' . DIRECTORY_SEPARATOR . 'FileLocatorCache';
        if (is_file($locatorCacheFile)) {
            @unlink($locatorCacheFile);
        }
    }

    /**
     * Returns the absolute file path of the atomic enabled-modules JSON lookup cache
     * stored outside `writable/cache/` so `cache()->clean()` never deletes it.
     *
     * @return string
     */
    public static function enabledCacheFilePath(): string
    {
        return rtrim(WRITEPATH, '\\/') . DIRECTORY_SEPARATOR . self::ENABLED_MAP_DIR . DIRECTORY_SEPARATOR . self::ENABLED_MAP_FILE;
    }

    /**
     * Reads the bootstrap enabled-modules JSON map without invoking database or CI4 services.
     * Returns `null` when missing or unreadable, or `['modules' => map, 'stale' => bool]` when present.
     *
     * @return array{modules: array<string, bool>, stale: bool}|null
     */
    public static function readEnabledLookupCache(): ?array
    {
        if (self::$enabledFileSnapshot !== null) {
            return self::$enabledFileSnapshot['entry'];
        }

        $path = self::enabledCacheFilePath();
        if (! is_file($path)) {
            self::$enabledFileSnapshot = ['loaded' => true, 'entry' => null];

            return null;
        }

        $decoded = json_decode((string) @file_get_contents($path), true);
        if (! is_array($decoded) || ! is_array($decoded['modules'] ?? null)) {
            self::$enabledFileSnapshot = ['loaded' => true, 'entry' => null];

            return null;
        }

        $generatedAt = (int) ($decoded['generated_at'] ?? 0);
        $modules     = [];
        foreach ($decoded['modules'] as $k => $v) {
            if (is_string($k) && $k !== '' && $v) {
                $modules[strtolower($k)] = true;
            }
        }

        $entry = [
            'modules' => $modules,
            'stale'   => $generatedAt <= 0 || (time() - $generatedAt) > self::BOOTSTRAP_MAP_TTL,
        ];
        self::$enabledFileSnapshot = ['loaded' => true, 'entry' => $entry];

        return $entry;
    }

    /**
     * Persists the enabled module lookup map atomically into `writable/modules/enabled_modules_map.json`
     * with a `generated_at` timestamp (immune to `opcache.validate_timestamps=0` staleness).
     *
     * @param array<string, bool> $lookup Lowercase module key/folder lookup map
     *
     * @return void
     */
    public static function writeEnabledLookupCacheFile(array $lookup): void
    {
        $target   = self::enabledCacheFilePath();
        $cacheDir = dirname($target);
        if (! is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }

        $tmpFile = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $payload = json_encode([
            'generated_at' => time(),
            'modules'      => $lookup,
        ], JSON_UNESCAPED_SLASHES);

        if (is_string($payload) && @file_put_contents($tmpFile, $payload, LOCK_EX) !== false) {
            if (! @rename($tmpFile, $target)) {
                @unlink($tmpFile);
            }
        }

        self::$enabledFileSnapshot = [
            'loaded' => true,
            'entry'  => [
                'modules' => $lookup,
                'stale'   => false,
            ],
        ];

        $legacyPhp = WRITEPATH . 'cache' . DIRECTORY_SEPARATOR . 'enabled_modules_map.php';
        if (is_file($legacyPhp)) {
            @unlink($legacyPhp);
        }
    }

    /**
     * Builds the lowercase enabled-module lookup map from core module list and `systemmodules` rows.
     *
     * @param list<array<string, mixed>> $rows        Raw `systemmodules` table rows
     * @param list<string>               $coreModules Mandatory core module folder names
     *
     * @return array<string, bool>
     */
    public static function buildEnabledLookupFromRows(array $rows, array $coreModules): array
    {
        $lookup = [];
        foreach ($coreModules as $coreMod) {
            $lookup[strtolower($coreMod)] = true;
        }

        foreach ($rows as $row) {
            if ((int) ($row['is_active'] ?? 0) !== 1) {
                continue;
            }
            if (array_key_exists('is_installed', $row) && (int) ($row['is_installed'] ?? 1) !== 1) {
                continue;
            }

            $rawFolder = trim((string) ($row['folder'] ?? ''));
            if ($rawFolder !== '' && ! is_dir(APPPATH . 'Modules/' . $rawFolder)) {
                continue;
            }

            $mKey = strtolower(trim((string) ($row['module_key'] ?? '')));
            $fKey = strtolower($rawFolder);
            if ($mKey !== '') {
                $lookup[$mKey] = true;
            }
            if ($fKey !== '') {
                $lookup[$fKey] = true;
            }
        }

        return $lookup;
    }

    /**
     * Rebuilds and atomically persists `writable/cache/enabled_modules_map.php` from `systemmodules`.
     *
     * @param list<string> $coreModules Mandatory core module folder names
     *
     * @return array<string, bool>|null Rebuilt lookup map, or null if database is unavailable
     */
    public static function warmEnabledLookupCache(array $coreModules): ?array
    {
        if (self::$dbUnavailableForRequest) {
            return null;
        }

        try {
            $db = \Config\Database::connect();
            if (! $db->tableExists('systemmodules')) {
                return null;
            }
            $rows   = $db->table('systemmodules')->get()->getResultArray();
            $lookup = self::buildEnabledLookupFromRows($rows, $coreModules);
            self::writeEnabledLookupCacheFile($lookup);

            return $lookup;
        } catch (\Throwable $e) {
            self::$dbUnavailableForRequest = true;

            return null;
        }
    }

    /**
     * Ensures the bootstrap enabled-modules JSON map exists and is within TTL after Config discovery.
     * On cold boot where optional modules were skipped fail-closed, warms the map from DB and resets
     * Config factories once so active optional Registrars apply to the current request.
     *
     * @param list<string> $coreModules Mandatory core module folder names
     *
     * @return array<string, bool>|null Rebuilt lookup map when refreshed, or null when already fresh/unavailable
     */
    public static function ensureBootstrapEnabledMapReady(array $coreModules): ?array
    {
        $cachedEntry = self::readEnabledLookupCache();
        if ($cachedEntry !== null && ! $cachedEntry['stale']) {
            return null;
        }

        $wasMissing = ($cachedEntry === null);
        $warmed     = self::warmEnabledLookupCache($coreModules);
        if ($warmed === null) {
            return null;
        }

        if ($wasMissing) {
            foreach (array_keys($warmed) as $enabledKey) {
                if (! self::isCoreModuleFolder($enabledKey)) {
                    \CodeIgniter\Config\BaseConfig::reset();
                    \CodeIgniter\Config\Factories::reset('config');
                    break;
                }
            }
        }

        return $warmed;
    }

    /**
     * Resolves the currently active, sanitized language locale code from the Language service.
     *
     * @return string Normalized active locale code (for example `tr`, `en`, or `de`)
     */
    public static function resolveActiveLocale(): string
    {
        $locale = '';
        if (function_exists('service')) {
            try {
                $locale = strtolower((string) service('language')->getLocale());
            } catch (\Throwable $e) {
                $locale = '';
            }
        }

        return preg_replace('/[^a-z0-9_-]/', '', $locale) ?: 'tr';
    }

    /**
     * Scan `app/Modules/{ModuleName}/Config/Module.php` manifests on disk and merge Registrar auth definitions.
     * Uses an atomic filemtime-fingerprinted PHP cache per locale so warm requests skip 17-module disk scans.
     *
     * @param string|null $explicitLocale Optional explicit locale override; defaults to `resolveActiveLocale()`
     *
     * @return array<string, array<string, mixed>>
     */
    public static function scanManifestsOnDisk(?string $explicitLocale = null): array
    {
        $rawLocale    = $explicitLocale !== null && $explicitLocale !== '' ? strtolower($explicitLocale) : self::resolveActiveLocale();
        $safeLocale   = preg_replace('/[^a-z0-9_-]/', '', $rawLocale) ?: 'tr';
        $cacheKey     = 'module_manifests_v1_' . $safeLocale;
        $isProduction = defined('ENVIRONMENT') && ENVIRONMENT === 'production';

        if ($isProduction) {
            try {
                $cached = cache()->get($cacheKey);
                if (is_array($cached) && is_array($cached['modules'] ?? null)) {
                    return $cached['modules'];
                }
            } catch (\Throwable $e) {
                // Proceed to disk scan when cache driver is unavailable
            }
        }

        $modulesPath = APPPATH . 'Modules';
        $dirs        = is_dir($modulesPath) ? (scandir($modulesPath) ?: []) : [];
        sort($dirs, SORT_STRING);

        $sigParts = [];
        foreach ($dirs as $dir) {
            if ($dir === '.' || $dir === '..') {
                continue;
            }
            $modBase = $modulesPath . DIRECTORY_SEPARATOR . $dir . DIRECTORY_SEPARATOR;
            $cfgBase = $modBase . 'Config' . DIRECTORY_SEPARATOR;
            if (is_file($cfgBase . 'Module.php')) {
                $langDir      = $modBase . 'Language' . DIRECTORY_SEPARATOR . $safeLocale;
                $langMaxMtime = 0;
                if (is_dir($langDir)) {
                    foreach (glob($langDir . DIRECTORY_SEPARATOR . '*.php') ?: [] as $langFile) {
                        $mtime = @filemtime($langFile) ?: 0;
                        if ($mtime > $langMaxMtime) {
                            $langMaxMtime = $mtime;
                        }
                    }
                }
                $sigParts[] = $dir . ':M' . (@filemtime($cfgBase . 'Module.php') ?: 0)
                    . ':R' . (is_file($cfgBase . 'Registrar.php') ? (@filemtime($cfgBase . 'Registrar.php') ?: 0) : 0)
                    . ':L' . $langMaxMtime;
            }
        }
        $fingerprint = md5($safeLocale . '|' . implode('|', $sigParts));

        if (! $isProduction) {
            try {
                $cached = cache()->get($cacheKey);
                if (is_array($cached) && ($cached['fingerprint'] ?? '') === $fingerprint && is_array($cached['modules'] ?? null)) {
                    return $cached['modules'];
                }
            } catch (\Throwable $e) {
                // Proceed to disk scan when cache driver is unavailable
            }
        }

        $modules     = [];
        $langService = function_exists('service') ? service('language') : null;
        $prevLocale  = $langService !== null ? (string) $langService->getLocale() : '';
        $swapped     = $langService !== null && strtolower($prevLocale) !== $safeLocale;
        if ($swapped) {
            $langService->setLocale($safeLocale);
        }

        try {
            foreach ($dirs as $dir) {
                if ($dir === '.' || $dir === '..') {
                    continue;
                }

                $manifestFile = $modulesPath . DIRECTORY_SEPARATOR . $dir . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR . 'Module.php';
                if (is_file($manifestFile)) {
                    $config = require $manifestFile;
                    if (is_array($config) && ! empty($config['key'])) {
                        $key                       = strtolower((string) $config['key']);
                        $modDir                    = $modulesPath . DIRECTORY_SEPARATOR . $dir;
                        $config['key']             = $key;
                        $config['folder']          = $dir;
                        $config['dir']             = $modDir;
                        $config['isCore']               = ! empty($config['isCore']) && self::isCoreModuleFolder($dir);
                        $config['hostAdminScoped']      = ! empty($config['hostAdminScoped']);
                        $config['protectedLifecycle']   = ! empty($config['protectedLifecycle']);
                        $config['banRecoveryPrefixes']  = array_values(array_unique(array_filter(array_map(
                            static fn (mixed $p): string => trim(strtolower((string) $p), '/'),
                            (array) ($config['banRecoveryPrefixes'] ?? [])
                        ))));
                        $config['publicBypassPrefixes'] = array_values(array_unique(array_filter(array_map(
                            static fn (mixed $p): string => trim(strtolower((string) $p), '/'),
                            (array) ($config['publicBypassPrefixes'] ?? [])
                        ))));
                        $config['hasDashboardTab']      = ! empty($config['dashboardTabs']);
                        $config['hasProfileTab']   = ! empty($config['profileTabs']);
                        $config['hasUsermngTab']   = ! empty($config['usermngTabs']) || $config['hasProfileTab'];
                        $config['hasUsermenuTab']  = ! empty($config['usermenuTabs']);
                        $config['hasSettingsTab']  = ! empty($config['settingsTabs']);

                        $config['icon']             = self::normalizeIconClass((string) ($config['icon'] ?? 'pi pi-box'));
                        $config['requires']         = array_values(array_unique(array_filter(array_map('strtolower', (array) ($config['requires'] ?? $config['dependencies'] ?? [])))));
                        $config['manifestDefaults'] = [
                            'title'          => (string) ($config['title'] ?? $config['name'] ?? ucfirst($key)),
                            'description'    => (string) ($config['description'] ?? ''),
                            'icon'           => $config['icon'],
                            'color'          => (string) ($config['color'] ?? 'brand'),
                            'version'        => (string) ($config['version'] ?? '1.0.0'),
                            'installVersion' => (string) ($config['installVersion'] ?? $config['version'] ?? '1.0.0'),
                            'siteTitle'      => (string) ($config['landing']['siteTitle'] ?? ($config['title'] ?? $config['name'] ?? ucfirst($key))),
                            'siteSlogan'     => (string) ($config['landing']['siteSlogan'] ?? ''),
                        ];
                        $config['fileDefaults'] = $config['manifestDefaults'];

                        // Merge standard CI4 Config/Registrar::AuthGroups() into $config['auth']
                        $registrarClass = "Modules\\{$dir}\\Config\\Registrar";
                        if (class_exists($registrarClass) && method_exists($registrarClass, 'AuthGroups')) {
                            $regAuth        = (array) $registrarClass::AuthGroups();
                            $config['auth'] = array_merge((array) ($config['auth'] ?? []), $regAuth);
                        }

                        $modules[$key] = $config;
                    }
                }
            }
        } finally {
            if ($swapped && $prevLocale !== '') {
                $langService->setLocale($prevLocale);
            }
        }

        // Sort so core modules appear first, then alphabetically by title/name
        uasort($modules, static function (array $a, array $b): int {
            if (($a['isCore'] ?? false) !== ($b['isCore'] ?? false)) {
                return ($a['isCore'] ?? false) ? -1 : 1;
            }

            return strcmp((string) ($a['title'] ?? $a['name'] ?? ''), (string) ($b['title'] ?? $b['name'] ?? ''));
        });

        try {
            cache()->save($cacheKey, [
                'fingerprint' => $fingerprint,
                'modules'     => $modules,
            ], self::MANIFEST_CACHE_TTL);
        } catch (\Throwable $e) {
            // Non-fatal if cache driver is temporarily unavailable
        }

        return $modules;
    }

    /**
     * Determine whether a menu route path matches an installed and menu-active module.
     *
     * @param string                              $routePath     Target menu URL path
     * @param array<string, array<string, mixed>> $allDiscovered All discovered module manifests
     * @param array<string, array<string, mixed>> $installed     Currently installed & enabled modules
     *
     * @return bool
     */
    public static function isRouteAvailable(string $routePath, array $allDiscovered, array $installed): bool
    {
        $clean = strtolower(trim($routePath, '/'));
        if ($clean === '' || $clean === 'dashboard' || $clean === 'home') {
            return true;
        }

        $knownModulePatterns = [];
        foreach ($allDiscovered as $modKey => $mod) {
            if (! empty($mod['routePrefixes']) && is_array($mod['routePrefixes'])) {
                $knownModulePatterns[$modKey] = array_unique(array_merge(
                    $knownModulePatterns[$modKey] ?? [],
                    array_map('strtolower', $mod['routePrefixes'])
                ));
            }
        }

        foreach ($knownModulePatterns as $modKey => $prefixes) {
            foreach ($prefixes as $rawPrefix) {
                $prefix = trim(strtolower((string) $rawPrefix), '/');
                if ($prefix === '') {
                    continue;
                }
                if ($clean === $prefix || str_starts_with($clean, $prefix . '/')) {
                    return isset($installed[$modKey]) && ! empty($installed[$modKey]['features']['menuActive']);
                }
            }
        }

        return true;
    }
}
