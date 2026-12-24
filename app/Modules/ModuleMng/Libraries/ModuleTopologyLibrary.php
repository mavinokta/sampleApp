<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * ModuleTopologyLibrary — Locale-Independent, Zero-DB Static Module Route & Manifest Topology Cache.
 *
 * Caches pure structural metadata declared in `app/Modules/{Folder}/Config/Module.php`
 * (`routePrefixes`, `folder -> key`, `hostAdminScoped`, `protectedLifecycle`,
 * `banRecoveryPrefixes`, `publicBypassPrefixes`) in CI4 Cache (`module_manifests_topology_v1`)
 * and per-request static memory so hot-path filters (`HostScopeFilter`, `IpGuardFilter`,
 * `MaintenanceFilter`) resolve module ownership without querying `systemmodules`, loading
 * 18-module `Registrar::AuthGroups()` translations, or scanning `Language/` directories.
 */
final class ModuleTopologyLibrary
{
    /**
     * CI4 Cache key storing the pre-sorted static module topology snapshot.
     * Uses the `module_manifests_` prefix so targeted cache flushes clear it automatically.
     *
     * @var string
     */
    public const CACHE_KEY = 'module_manifests_topology_v1';

    /**
     * Cache TTL in seconds (1 hour).
     *
     * @var int
     */
    private const CACHE_TTL = 3600;

    /**
     * Per-request in-memory cache of the resolved module topology map.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $topologyCache = null;

    /**
     * Resets the per-request in-memory topology cache (safe for FrankenPHP Worker Mode).
     *
     * @return void
     */
    public static function resetRequestState(): void
    {
        self::$topologyCache = null;
    }

    /**
     * Clears both in-memory and CI4 Cache topology snapshots.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::$topologyCache = null;

        try {
            cache()->delete(self::CACHE_KEY);
        } catch (\Throwable $e) {
            // Non-fatal when cache driver is temporarily unavailable
        }
    }

    /**
     * Returns the cached static module topology map.
     * In `production`, serves directly from CI4 Cache with zero filesystem syscalls on cache hit.
     * Outside `production`, validates only `Config/Module.php` mtimes once per request.
     *
     * @return array{
     *   prefixPairs: list<array{prefix: string, modKey: string}>,
     *   modKeysDesc: list<string>,
     *   folderToKey: array<string, string>,
     *   hostAdminScoped: array<string, true>,
     *   protectedLifecycle: array<string, true>,
     *   banRecoveryPrefixes: array<string, list<string>>,
     *   publicBypassPrefixes: array<string, list<string>>
     * }
     */
    public static function getTopology(): array
    {
        if (self::$topologyCache !== null) {
            return self::$topologyCache;
        }

        $isProduction = defined('ENVIRONMENT') && ENVIRONMENT === 'production';

        if ($isProduction) {
            try {
                $cached = cache()->get(self::CACHE_KEY);
                if (is_array($cached) && is_array($cached['data'] ?? null)) {
                    self::$topologyCache = $cached['data'];

                    return self::$topologyCache;
                }
            } catch (\Throwable $e) {
                // Proceed to disk scan when cache driver is unavailable
            }
        }

        $modulesPath = APPPATH . 'Modules';
        $dirs        = is_dir($modulesPath) ? (scandir($modulesPath) ?: []) : [];
        sort($dirs, SORT_STRING);

        $sigParts      = [];
        $manifestFiles = [];
        foreach ($dirs as $dir) {
            if ($dir === '.' || $dir === '..') {
                continue;
            }
            $manifestFile = $modulesPath . DIRECTORY_SEPARATOR . $dir . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR . 'Module.php';
            if (is_file($manifestFile)) {
                $manifestFiles[$dir] = $manifestFile;
                $sigParts[]          = $dir . ':' . (@filemtime($manifestFile) ?: 0);
            }
        }

        $fingerprint = md5(implode('|', $sigParts));

        if (! $isProduction) {
            try {
                $cached = cache()->get(self::CACHE_KEY);
                if (is_array($cached) && ($cached['fingerprint'] ?? '') === $fingerprint && is_array($cached['data'] ?? null)) {
                    self::$topologyCache = $cached['data'];

                    return self::$topologyCache;
                }
            } catch (\Throwable $e) {
                // Proceed to build topology when cache driver is unavailable
            }
        }

        $prefixPairs          = [];
        $folderToKey          = [];
        $hostAdminScoped      = [];
        $protectedLifecycle   = [];
        $banRecoveryPrefixes  = [];
        $publicBypassPrefixes = [];
        $allModKeys           = [];

        foreach ($manifestFiles as $dir => $manifestFile) {
            $config = require $manifestFile;
            if (! is_array($config) || empty($config['key'])) {
                continue;
            }

            $modKey                       = strtolower(trim((string) $config['key']));
            $allModKeys[$modKey]          = true;
            $folderToKey[strtolower($dir)] = $modKey;

            if (! empty($config['hostAdminScoped'])) {
                $hostAdminScoped[$modKey] = true;
            }
            if (! empty($config['protectedLifecycle'])) {
                $protectedLifecycle[$modKey] = true;
            }

            foreach ((array) ($config['routePrefixes'] ?? []) as $rawPrefix) {
                $p = self::normalizePrefix((string) $rawPrefix);
                if ($p !== '') {
                    $prefixPairs[] = ['prefix' => $p, 'modKey' => $modKey];
                }
            }

            foreach (['banRecoveryPrefixes', 'publicBypassPrefixes'] as $listKey) {
                $cleanList = [];
                foreach ((array) ($config[$listKey] ?? []) as $rawPrefix) {
                    $p = self::normalizePrefix((string) $rawPrefix);
                    if ($p !== '') {
                        $cleanList[] = $p;
                    }
                }
                if ($cleanList !== []) {
                    if ($listKey === 'banRecoveryPrefixes') {
                        $banRecoveryPrefixes[$modKey] = array_values(array_unique($cleanList));
                    } else {
                        $publicBypassPrefixes[$modKey] = array_values(array_unique($cleanList));
                    }
                }
            }
        }

        usort($prefixPairs, static fn (array $a, array $b): int => strlen($b['prefix']) <=> strlen($a['prefix']));

        $modKeysDesc = array_map('strval', array_keys($allModKeys));
        usort($modKeysDesc, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        $data = [
            'prefixPairs'          => $prefixPairs,
            'modKeysDesc'          => $modKeysDesc,
            'folderToKey'          => $folderToKey,
            'hostAdminScoped'      => $hostAdminScoped,
            'protectedLifecycle'   => $protectedLifecycle,
            'banRecoveryPrefixes'  => $banRecoveryPrefixes,
            'publicBypassPrefixes' => $publicBypassPrefixes,
        ];

        self::$topologyCache = $data;

        try {
            cache()->save(self::CACHE_KEY, [
                'fingerprint' => $fingerprint,
                'data'        => $data,
            ], self::CACHE_TTL);
        } catch (\Throwable $e) {
            // Non-fatal when cache driver is unavailable
        }

        return $data;
    }

    /**
     * Resolves the owning module key for a normalized lowercase URL path using pre-sorted manifest
     * `routePrefixes` and dynamic `/api/v1/{segment}` matching without hitting the database.
     *
     * @param string $normalizedPath Clean lowercase route path without leading/trailing slashes
     *
     * @return string|null Lowercase module key or null when unmatched
     */
    public static function resolveModuleKeyForRoute(string $normalizedPath): ?string
    {
        if ($normalizedPath === '') {
            return null;
        }

        $topology = self::getTopology();

        foreach ($topology['prefixPairs'] as $pair) {
            $p = $pair['prefix'];
            if ($normalizedPath === $p || str_starts_with($normalizedPath, $p . '/')) {
                return $pair['modKey'];
            }
        }

        if (str_starts_with($normalizedPath, 'api/v1/')) {
            $rest = substr($normalizedPath, strlen('api/v1/'));
            $seg  = (string) explode('/', $rest, 2)[0];
            if ($seg !== '') {
                if (in_array($seg, $topology['modKeysDesc'], true)) {
                    return $seg;
                }
                foreach ($topology['modKeysDesc'] as $modKey) {
                    if ($modKey !== '' && str_starts_with($seg, $modKey)) {
                        return $modKey;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Resolves the lowercase module key that owns a given PascalCase/lowercase module folder name.
     *
     * @param string $folder Module directory name (e.g. `Biblio`, `SettingsMng`)
     *
     * @return string|null Lowercase module key or null when unknown
     */
    public static function resolveModuleKeyForFolder(string $folder): ?string
    {
        $norm = strtolower(trim($folder));
        if ($norm === '') {
            return null;
        }

        $topology = self::getTopology();

        return $topology['folderToKey'][$norm] ?? null;
    }

    /**
     * Checks whether a module declares `hostAdminScoped => true` in `Config/Module.php`.
     *
     * @param string $moduleKey Lowercase module key
     *
     * @return bool
     */
    public static function isAdminScopedModule(string $moduleKey): bool
    {
        $key = strtolower(trim($moduleKey));
        if ($key === '') {
            return false;
        }

        $topology = self::getTopology();

        return ! empty($topology['hostAdminScoped'][$key]);
    }

    /**
     * Checks whether a module declares `protectedLifecycle => true` in `Config/Module.php`.
     *
     * @param string $moduleKey Lowercase module key
     *
     * @return bool
     */
    public static function isProtectedLifecycleModule(string $moduleKey): bool
    {
        $key = strtolower(trim($moduleKey));
        if ($key === '') {
            return false;
        }

        $topology = self::getTopology();

        return ! empty($topology['protectedLifecycle'][$key]);
    }

    /**
     * Collects normalized prefixes for `$manifestKey` (`banRecoveryPrefixes` | `publicBypassPrefixes`)
     * across currently enabled modules using the lightweight bootstrap enabled-modules lookup (0 SQL).
     *
     * @param string $manifestKey Topology prefix bucket key
     *
     * @return list<string>
     */
    public static function getActiveManifestPrefixes(string $manifestKey): array
    {
        $topology = self::getTopology();
        $buckets  = $topology[$manifestKey] ?? null;
        if (! is_array($buckets) || $buckets === []) {
            return [];
        }

        $prefixes = [];
        foreach ($buckets as $modKey => $list) {
            if (! ModuleManager::isModuleFolderEnabled((string) $modKey)) {
                continue;
            }
            foreach ((array) $list as $prefix) {
                $prefixes[] = (string) $prefix;
            }
        }

        return array_values(array_unique($prefixes));
    }

    /**
     * Normalizes a manifest route prefix into lowercase without leading/trailing slashes.
     *
     * @param string $raw Raw manifest prefix string
     *
     * @return string
     */
    private static function normalizePrefix(string $raw): string
    {
        $clean = str_replace('\\', '/', trim($raw));
        $clean = (string) preg_replace('#/+#', '/', $clean);

        return strtolower(trim($clean, '/'));
    }
}
