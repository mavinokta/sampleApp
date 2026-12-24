<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\ThemeMng\Libraries\LayoutViewData;

/**
 * HostProfileLibrary — Central Multi-Host / Subdomain Profile Resolver & Validator.
 *
 * Manages host-specific landing themes, TailwindAdmin color palettes, site titles,
 * admin panel access (`allowAdmin`), and optional module whitelists (`allowedModules`)
 * via official `codeigniter4/settings` (`Site.hostProfiles`) without touching locked
 * core config files.
 */
final class HostProfileLibrary
{
    /**
     * Core administrative module keys controlled by the per-host `allowAdmin` flag.
     *
     * @var list<string>
     */
    public const ADMIN_MODULE_KEYS = [
        'usermng',
        'rolemng',
        'modulemng',
        'menumng',
        'settingsmng',
        'legalmng',
        'auditmng',
        'taskqueuemng',
    ];

    /**
     * Maximum number of host profiles permitted per site configuration.
     *
     * @var int
     */
    public const MAX_PROFILES = 50;

    /**
     * Maximum number of host patterns permitted inside a single host profile.
     *
     * @var int
     */
    public const MAX_HOSTS_PER_PROFILE = 25;

    /**
     * Essential core route prefixes that always remain accessible across every host.
     *
     * @var list<string>
     */
    public const ALWAYS_ALLOWED_PREFIXES = [
        '',
        'dashboard',
        'home',
        'login',
        'logout',
        'register',
        'forgot-password',
        'auth',
        'profile',
        'legal',
        'maintenance',
        'switch-engine',
        'switch-language',
    ];

    /**
     * Lightweight JSON cache filename under `WRITEPATH/cache/` used by `Registrar::App()`.
     *
     * @var string
     */
    public const ALLOWED_HOSTS_CACHE_FILE = HostRegistrarCacheLibrary::ALLOWED_HOSTS_CACHE_FILE;

    /**
     * Per-request cache of normalized host profiles.
     *
     * @var list<array<string, mixed>>|null
     */
    private static ?array $profilesCache = null;

    /**
     * Clears the in-memory host profile cache.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::$profilesCache = null;
    }

    /**
     * Re-synchronizes the bootstrap allowed-host JSON snapshot when its TTL has expired.
     *
     * @return void
     */
    public static function refreshAllowedHostsCacheIfStale(): void
    {
        if (! HostRegistrarCacheLibrary::isAllowedHostsCacheStale()) {
            return;
        }

        $profiles = self::getProfiles();
        self::syncAllowedHostsCache($profiles);
    }

    /**
     * Normalizes an HTTP host header or domain pattern into lowercase hostname without port.
     *
     * @param string $rawHost Raw host string (e.g. `Portal.Example.com:8443`)
     * @return string Normalized hostname or empty string when invalid
     */
    public static function normalizeHost(string $rawHost): string
    {
        $trimmed = trim($rawHost);
        if ($trimmed === '' || preg_match('/[\s\x00-\x1f\x7f]/', $trimmed) === 1) {
            return '';
        }

        $host = strtolower($trimmed);

        if (str_contains($host, '://')) {
            $parsed = parse_url($host, PHP_URL_HOST);
            $host   = is_string($parsed) ? strtolower(trim($parsed)) : '';
        } elseif (str_contains($host, ':')) {
            $host = strtolower(trim((string) explode(':', $host, 2)[0]));
        }

        $host = rtrim($host, '.');
        if ($host === '' || strlen($host) > 253 || str_contains($host, '..')) {
            return '';
        }

        if (preg_match('/^(?:\*\.)?[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/', $host) !== 1) {
            return '';
        }

        // Reject overly broad wildcards such as `*.com`, `*.test`, or `*.localhost`
        if (str_starts_with($host, '*.') && substr_count($host, '.') < 2) {
            return '';
        }

        return $host;
    }

    /**
     * Normalizes an incoming URI path by decoding percent-encoded sequences, unifying slashes,
     * stripping subdirectory `baseURL` prefixes, and removing repeated `index.php` segments.
     *
     * @param string $rawPath Raw request path or route path
     * @return string Clean lowercase path without leading/trailing slashes
     */
    public static function normalizeRoutePath(string $rawPath): string
    {
        $decoded = $rawPath;
        for ($i = 0; $i < 3; $i++) {
            $next = rawurldecode($decoded);
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
        }

        $clean = str_replace('\\', '/', $decoded);
        $clean = (string) preg_replace('#/+#', '/', $clean);
        $clean = strtolower(trim($clean, '/'));

        while ($clean === 'index.php' || str_starts_with($clean, 'index.php/')) {
            $clean = $clean === 'index.php' ? '' : ltrim(substr($clean, strlen('index.php/')), '/');
        }

        try {
            $baseUrl  = function_exists('config') ? (string) (config('App')->baseURL ?? '') : '';
            $basePath = strtolower(trim((string) (parse_url($baseUrl, PHP_URL_PATH) ?? ''), '/'));
            if ($basePath !== '' && ($clean === $basePath || str_starts_with($clean, $basePath . '/'))) {
                $clean = $clean === $basePath ? '' : ltrim(substr($clean, strlen($basePath)), '/');
            }
        } catch (\Throwable $e) {
            // Preserve normalized path when App config is unavailable
        }

        while ($clean === 'index.php' || str_starts_with($clean, 'index.php/')) {
            $clean = $clean === 'index.php' ? '' : ltrim(substr($clean, strlen('index.php/')), '/');
        }

        return $clean;
    }

    /**
     * Strictly validates an incoming HTTP Host header against `Config\App::$baseURL`
     * and `Config\App::$allowedHostnames` to block Host Header Spoofing attacks.
     *
     * @param string|null $rawHost          Optional raw Host header (reads active request when null)
     * @param string|null $clientIpOverride Optional client IP override for localhost spoof checks
     * @return bool
     */
    public static function isRequestHostAllowed(?string $rawHost = null, ?string $clientIpOverride = null): bool
    {
        $req = null;
        try {
            $req = function_exists('service') ? service('request') : null;
        } catch (\Throwable $e) {
            $req = null;
        }

        if ($rawHost === null) {
            $rawHost = ($req !== null && method_exists($req, 'getServer')) ? (string) $req->getServer('HTTP_HOST') : '';
        }

        $trimmed = trim((string) $rawHost);
        if ($trimmed === '') {
            return false;
        }

        if (preg_match('/^([a-z0-9.-]+)(?::(\d{1,5}))?$/i', $trimmed, $matches) !== 1) {
            return false;
        }

        if (isset($matches[2]) && $matches[2] !== '') {
            $port = (int) $matches[2];
            if ($port < 1 || $port > 65535) {
                return false;
            }
        }

        $host = self::normalizeHost($matches[1]);
        if ($host === '' || str_starts_with($host, '*.')) {
            return false;
        }

        $baseHost = self::normalizeHost((string) (config('App')->baseURL ?? ''));
        if (($host === 'localhost' || $host === '127.0.0.1') && $baseHost !== 'localhost' && $baseHost !== '127.0.0.1') {
            $ip = $clientIpOverride;
            if ($ip === null && $req !== null && method_exists($req, 'getServer')) {
                $ip = (string) $req->getServer('REMOTE_ADDR');
            }
            $ip = trim((string) ($ip ?? ''));

            if (defined('ENVIRONMENT') && ENVIRONMENT === 'production' && self::resolveProfileForHost($host) === null) {
                return false;
            }
            if ($ip !== '' && ! in_array($ip, ['127.0.0.1', '::1', '0.0.0.0'], true)) {
                return false;
            }
        }

        if (in_array($host, self::getConfiguredAppHosts(), true)) {
            return true;
        }

        // Self-healing fallback: a host explicitly saved by a superadmin in `Site.hostProfiles`
        // stays reachable even if the allowed-host JSON file was removed; rebuild it for next requests.
        if (self::resolveProfileForHost($host) !== null) {
            $cacheFile = HostRegistrarCacheLibrary::cacheFilePath();
            if ($cacheFile !== '' && ! is_file($cacheFile)) {
                HostRegistrarCacheLibrary::syncAllowedHostsCache(self::getProfiles());
            }

            return true;
        }

        return false;
    }

    /**
     * Collects normalized concrete hostnames from `Config\App::$baseURL` and `$allowedHostnames`.
     *
     * @return list<string>
     */
    private static function getConfiguredAppHosts(): array
    {
        $appConfig  = config('App');
        $candidates = [];
        $baseHost   = self::normalizeHost((string) ($appConfig->baseURL ?? ''));
        if ($baseHost !== '' && ! str_starts_with($baseHost, '*.')) {
            $candidates[] = $baseHost;
        }
        foreach ((array) ($appConfig->allowedHostnames ?? []) as $allowed) {
            $h = self::normalizeHost((string) $allowed);
            if ($h !== '' && ! str_starts_with($h, '*.')) {
                $candidates[] = $h;
            }
        }

        return array_values(array_unique($candidates));
    }

    /**
     * Resolves the current normalized hostname from the active HTTP request or `Config\App`.
     *
     * @return string
     */
    public static function getCurrentHost(): string
    {
        try {
            $req     = function_exists('service') ? service('request') : null;
            $rawHost = ($req !== null && method_exists($req, 'getServer')) ? (string) $req->getServer('HTTP_HOST') : '';
            $norm    = self::normalizeHost($rawHost);
            if ($norm !== '') {
                return $norm;
            }
        } catch (\Throwable $e) {
            // Fall back to App baseURL below
        }

        $baseUrl = (string) (config('App')->baseURL ?? '');

        return self::normalizeHost($baseUrl);
    }

    /**
     * Checks whether a given hostname is accepted by `Config\App::$baseURL` / `$allowedHostnames`.
     * When `$allowedHostnames` contains wildcards or is empty, falls back to true after syntax check.
     *
     * @param string $host Normalized hostname
     * @return bool
     */
    public static function isHostnameConfigured(string $host): bool
    {
        $norm = self::normalizeHost($host);
        if ($norm === '' || str_starts_with($norm, '*.')) {
            return false;
        }

        $candidates = self::getConfiguredAppHosts();

        return $candidates === [] || in_array($norm, $candidates, true);
    }

    /**
     * Returns all saved host profiles from `setting('Site.hostProfiles')`.
     *
     * @return list<array<string, mixed>>
     */
    public static function getProfiles(): array
    {
        if (self::$profilesCache !== null) {
            return self::$profilesCache;
        }

        $raw = [];
        try {
            if (function_exists('setting')) {
                $val = setting('Site.hostProfiles');
                if (is_array($val)) {
                    $raw = $val;
                }
            }
        } catch (\Throwable $e) {
            $raw = [];
        }

        $normalized = [];
        foreach ($raw as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $hosts = self::normalizeHostList((array) ($entry['hosts'] ?? []));
            if ($hosts === []) {
                continue;
            }
            $allowedModules = array_values(array_unique(array_filter(array_map(
                static fn (mixed $v): string => strtolower(trim((string) $v)),
                (array) ($entry['allowedModules'] ?? ['*'])
            ))));
            if ($allowedModules === []) {
                $allowedModules = [];
            }

            $normalized[] = [
                'id'             => self::sanitizeProfileId((string) ($entry['id'] ?? '')) ?: ('host_' . substr(md5(implode(',', $hosts)), 0, 8)),
                'label'          => trim((string) ($entry['label'] ?? '')) ?: $hosts[0],
                'hosts'          => $hosts,
                'landingTheme'   => strtolower(trim((string) ($entry['landingTheme'] ?? ''))),
                'colorTheme'     => trim((string) ($entry['colorTheme'] ?? '')),
                'siteTitle'      => trim((string) ($entry['siteTitle'] ?? '')),
                'allowAdmin'     => ! isset($entry['allowAdmin']) || (bool) $entry['allowAdmin'],
                'allowedModules' => $allowedModules,
            ];
        }

        self::$profilesCache = $normalized;

        if ($normalized !== []) {
            $cacheFile = HostRegistrarCacheLibrary::cacheFilePath();
            if ($cacheFile !== '' && ! is_file($cacheFile)) {
                self::syncAllowedHostsCache($normalized);
            }
        }

        return $normalized;
    }

    /**
     * Restricts a profile identifier to a safe `[A-Za-z0-9_-]{1,64}` token.
     *
     * @param string $rawId Raw submitted or stored profile identifier
     * @return string Sanitized identifier (empty string when nothing safe remains)
     */
    public static function sanitizeProfileId(string $rawId): string
    {
        return substr((string) preg_replace('/[^A-Za-z0-9_-]/', '', $rawId), 0, 64);
    }

    /**
     * Resolves the matching host profile for a hostname (exact match first, then `*.domain` wildcard).
     * Returns `null` when no profiles are configured or no host pattern matches.
     *
     * @param string|null $host Optional hostname override (defaults to current request host)
     * @return array<string, mixed>|null
     */
    public static function resolveProfileForHost(?string $host = null): ?array
    {
        $profiles = self::getProfiles();
        if ($profiles === []) {
            return null;
        }

        $targetHost = self::normalizeHost($host ?? self::getCurrentHost());
        if ($targetHost === '') {
            return null;
        }

        return self::matchProfileInList($profiles, $targetHost);
    }

    /**
     * Checks whether a given module key is allowed on the current (or supplied) host.
     *
     * @param string      $moduleKey Lowercase module key
     * @param string|null $host      Optional hostname override
     * @return bool
     */
    public static function isModuleAllowedForHost(string $moduleKey, ?string $host = null): bool
    {
        $key     = strtolower(trim($moduleKey));
        $profile = self::resolveProfileForHost($host);
        if ($profile === null || $key === '') {
            return true;
        }

        if (in_array($key, self::ADMIN_MODULE_KEYS, true)) {
            return ! empty($profile['allowAdmin']);
        }

        if (in_array($key, ['thememng', 'profile'], true)) {
            return true;
        }

        $allowed = (array) ($profile['allowedModules'] ?? ['*']);
        if (in_array('*', $allowed, true)) {
            return true;
        }

        return in_array($key, $allowed, true);
    }

    /**
     * Checks whether a given relative route path is allowed on the current (or supplied) host.
     *
     * @param string      $routePath Relative URL path (e.g. `bibliobook/list` or `/settings`)
     * @param string|null $host      Optional hostname override
     * @return bool
     */
    public static function isRoutePathAllowedForHost(string $routePath, ?string $host = null): bool
    {
        $profile = self::resolveProfileForHost($host);
        if ($profile === null) {
            return true;
        }

        $clean = self::normalizeRoutePath($routePath);
        if ($clean === 'menumng/api') {
            return true;
        }
        $firstSeg = (string) explode('/', $clean, 2)[0];
        if ($firstSeg === 'preview-page') {
            return ! empty($profile['allowAdmin']);
        }
        if (in_array($firstSeg, self::ALWAYS_ALLOWED_PREFIXES, true)) {
            return true;
        }

        $modKey = self::resolveModuleKeyForRoute($clean);
        if ($modKey === null) {
            // Fail-closed for unmatched /api/v1/* endpoints on restricted subdomains
            if (str_starts_with($clean, 'api/v1/')) {
                $allowed = (array) ($profile['allowedModules'] ?? []);

                return in_array('*', $allowed, true);
            }

            return true;
        }

        return self::isModuleAllowedForHost($modKey, $host);
    }

    /**
     * Finds the owning module key for a normalized URL path using manifest `routePrefixes`.
     *
     * @param string $cleanPath Normalized or raw URL path
     * @return string|null
     */
    public static function resolveModuleKeyForRoute(string $cleanPath): ?string
    {
        $normalized = self::normalizeRoutePath($cleanPath);
        if ($normalized === '') {
            return null;
        }

        $prefixPairs = [];
        $allModules  = ModuleManager::getAllDiscoveredModules();
        foreach ($allModules as $modKey => $mod) {
            foreach ((array) ($mod['routePrefixes'] ?? []) as $prefix) {
                $p = self::normalizeRoutePath((string) $prefix);
                if ($p !== '') {
                    $prefixPairs[] = ['prefix' => $p, 'modKey' => (string) $modKey];
                }
            }
        }

        usort($prefixPairs, static fn (array $a, array $b): int => strlen($b['prefix']) <=> strlen($a['prefix']));

        foreach ($prefixPairs as $pair) {
            $p = $pair['prefix'];
            if ($normalized === $p || str_starts_with($normalized, $p . '/')) {
                return $pair['modKey'];
            }
        }

        // Map legacy/shared REST API v1 routes dynamically to their owning module
        if (str_starts_with($normalized, 'api/v1/')) {
            $rest = substr($normalized, strlen('api/v1/'));
            $seg  = (string) explode('/', $rest, 2)[0];
            if ($seg !== '') {
                if (isset($allModules[$seg])) {
                    return $seg;
                }
                $modKeys = array_map('strval', array_keys($allModules));
                usort($modKeys, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
                foreach ($modKeys as $modKey) {
                    if ($modKey !== '' && str_starts_with($seg, $modKey)) {
                        return $modKey;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Validates and sanitizes submitted host profiles, enforcing anti-self-lockout and quota caps.
     *
     * @param list<mixed> $rawProfiles Submitted profile list
     * @param string      $currentHost Normalized active admin hostname
     * @return array{ok: bool, profiles: list<array<string, mixed>>, error: string}
     */
    public static function sanitizeAndValidateProfiles(array $rawProfiles, string $currentHost): array
    {
        return HostProfileValidatorLibrary::sanitizeAndValidateProfiles($rawProfiles, $currentHost);
    }

    /**
     * Matches a normalized hostname against a list of profiles (exact match first, then `*.domain` wildcard).
     *
     * @param list<array<string, mixed>> $profiles   Profile list to search
     * @param string                     $targetHost Normalized lowercase hostname
     * @return array<string, mixed>|null
     */
    public static function matchProfileInList(array $profiles, string $targetHost): ?array
    {
        foreach ($profiles as $profile) {
            if (in_array($targetHost, (array) ($profile['hosts'] ?? []), true)) {
                return $profile;
            }
        }

        foreach ($profiles as $profile) {
            foreach ((array) ($profile['hosts'] ?? []) as $pattern) {
                if (is_string($pattern) && HostRegistrarCacheLibrary::matchesSingleLabelWildcard($targetHost, $pattern)) {
                    return $profile;
                }
            }
        }

        return null;
    }

    /**
     * Persists validated host profiles into `codeigniter4/settings` (`Site.hostProfiles`).
     *
     * @param list<array<string, mixed>> $profiles Sanitized host profiles
     * @return void
     */
    public static function saveProfiles(array $profiles): void
    {
        $cleanProfiles = array_values($profiles);
        service('settings')->set('Site.hostProfiles', $cleanProfiles);
        self::syncAllowedHostsCache($cleanProfiles);
        self::clearCache();
    }

    /**
     * Writes all host patterns from saved profiles into a lightweight JSON cache file
     * so `Registrar::App()` can register them without hitting the database during boot.
     *
     * @param list<array<string, mixed>> $profiles Sanitized host profiles
     * @return void
     */
    public static function syncAllowedHostsCache(array $profiles): void
    {
        HostRegistrarCacheLibrary::syncAllowedHostsCache($profiles);
    }

    /**
     * Collects allowed hostnames for `Registrar::App()` using pure static inputs only
     * (environment `app.allowedHostnames.*` keys and cached Host Profiles JSON).
     * Never calls database or CodeIgniter services during Config bootstrap.
     *
     * @param string|null $httpHostOverride Optional HTTP_HOST override for wildcard resolution/testing
     * @return list<string>
     */
    public static function collectRegistrarAllowedHostnames(?string $httpHostOverride = null): array
    {
        return HostRegistrarCacheLibrary::collectRegistrarAllowedHostnames($httpHostOverride);
    }

    /**
     * Returns installed optional (non-core) modules for UI permission checkboxes.
     *
     * @return list<array{key: string, title: string, icon: string}>
     */
    public static function getOptionalModuleOptions(): array
    {
        return HostProfileValidatorLibrary::getOptionalModuleOptions();
    }

    /**
     * Normalizes and deduplicates an array of raw domain/host strings.
     *
     * @param list<mixed> $rawHosts Raw domain list
     * @return list<string>
     */
    public static function normalizeHostList(array $rawHosts): array
    {
        $clean = [];
        foreach ($rawHosts as $item) {
            $h = self::normalizeHost((string) $item);
            if ($h !== '') {
                $clean[] = $h;
            }
        }

        return array_values(array_unique($clean));
    }
}
