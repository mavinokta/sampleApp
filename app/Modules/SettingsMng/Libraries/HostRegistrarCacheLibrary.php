<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

/**
 * HostRegistrarCacheLibrary — Bootstrap-Safe Wildcard & Registrar Allowed-Host Helper.
 *
 * Isolates lightweight JSON cache synchronization (`writable/cache/host_profiles_allowed.json`)
 * and pure static `env()` / wildcard resolution for `SettingsMng\Config\Registrar::App()`
 * without invoking database services during Config bootstrap.
 */
final class HostRegistrarCacheLibrary
{
    /**
     * Lightweight JSON cache filename under `WRITEPATH/cache/` used by `Registrar::App()`.
     *
     * @var string
     */
    public const ALLOWED_HOSTS_CACHE_FILE = 'host_profiles_allowed.json';

    /**
     * Dedicated directory under `WRITEPATH` for the allowed-host JSON file.
     * Kept outside `writable/cache/` so `cache()->clean()` (Settings "Clear Cache")
     * never deletes it and subdomain-only hosts never drop out of `allowedHostnames`.
     *
     * @var string
     */
    public const ALLOWED_HOSTS_DIR = 'hostprofiles';

    /**
     * Returns the absolute path of the allowed-host JSON file (empty string when `WRITEPATH` is undefined).
     *
     * @return string
     */
    public static function cacheFilePath(): string
    {
        if (! defined('WRITEPATH')) {
            return '';
        }

        return rtrim(WRITEPATH, '\\/') . DIRECTORY_SEPARATOR . self::ALLOWED_HOSTS_DIR . DIRECTORY_SEPARATOR . self::ALLOWED_HOSTS_CACHE_FILE;
    }

    /**
     * Checks RFC 6125 single-label wildcard matching (`*.domain.tld` matches `sub.domain.tld`
     * only, rejecting multi-level subdomains such as `a.b.domain.tld` or broad `*.tld`).
     *
     * @param string $host    Normalized concrete lowercase hostname
     * @param string $pattern Normalized wildcard pattern starting with `*.`
     * @return bool
     */
    public static function matchesSingleLabelWildcard(string $host, string $pattern): bool
    {
        if ($host === '' || ! str_starts_with($pattern, '*.') || substr_count($pattern, '.') < 2) {
            return false;
        }

        $suffix = substr($pattern, 1);
        if (strlen($host) <= strlen($suffix) || ! str_ends_with($host, $suffix)) {
            return false;
        }

        $label = substr($host, 0, strlen($host) - strlen($suffix));

        return $label !== ''
            && ! str_contains($label, '.')
            && preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $label) === 1;
    }

    /**
     * Writes all normalized host patterns from saved profiles into a JSON cache file
     * so `Registrar::App()` can register them without hitting the database during boot.
     *
     * @param list<array<string, mixed>> $profiles Sanitized host profiles
     * @return void
     */
    public static function syncAllowedHostsCache(array $profiles): void
    {
        if (! defined('WRITEPATH')) {
            return;
        }

        $patterns = [];
        foreach ($profiles as $profile) {
            if (! is_array($profile)) {
                continue;
            }
            foreach ((array) ($profile['hosts'] ?? []) as $hostPattern) {
                $norm = HostProfileLibrary::normalizeHost((string) $hostPattern);
                if ($norm !== '') {
                    $patterns[] = $norm;
                }
            }
        }

        $cacheFile = self::cacheFilePath();
        $cacheDir  = dirname($cacheFile);

        try {
            if (! is_dir($cacheDir)) {
                @mkdir($cacheDir, 0775, true);
            }
            $encoded = json_encode(['patterns' => array_values(array_unique($patterns))], JSON_UNESCAPED_SLASHES);
            if (is_string($encoded)) {
                @file_put_contents($cacheFile, $encoded, LOCK_EX);
            }
        } catch (\Throwable $e) {
            // Non-fatal: .env app.allowedHostnames fallback still remains active
        }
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
        $hosts      = [];
        $candidates = [];

        if (function_exists('env')) {
            foreach (['app.allowedHostnames', 'app_allowedHostnames'] as $rootKey) {
                $val = env($rootKey);
                if (is_string($val) && $val !== '') {
                    $candidates[] = $val;
                }
            }
            for ($i = 0; $i <= 50; $i++) {
                $val = env("app.allowedHostnames.{$i}") ?? env("app_allowedHostnames_{$i}");
                if (is_string($val) && $val !== '') {
                    $candidates[] = $val;
                }
            }
        }

        foreach ($candidates as $rawVal) {
            foreach (explode(',', trim($rawVal, " \t\n\r\0\x0B'\"")) as $item) {
                $norm = HostProfileLibrary::normalizeHost(trim($item, " \t\n\r\0\x0B'\""));
                if ($norm !== '' && ! str_starts_with($norm, '*.')) {
                    $hosts[] = $norm;
                }
            }
        }

        $cacheFile = self::cacheFilePath();
        $decoded = ($cacheFile !== '' && is_file($cacheFile))
            ? json_decode((string) @file_get_contents($cacheFile), true)
            : null;

        if (is_array($decoded) && is_array($decoded['patterns'] ?? null)) {
            $currentHttpHost = self::extractStrictCurrentHost($httpHostOverride);

            foreach ($decoded['patterns'] as $rawPattern) {
                $pattern = HostProfileLibrary::normalizeHost((string) $rawPattern);
                if ($pattern === '') {
                    continue;
                }
                if (! str_starts_with($pattern, '*.')) {
                    $hosts[] = $pattern;
                } elseif ($currentHttpHost !== '' && self::matchesSingleLabelWildcard($currentHttpHost, $pattern)) {
                    $hosts[] = $currentHttpHost;
                }
            }
        }

        return array_values(array_unique(array_filter(
            $hosts,
            static fn (string $h): bool => $h !== 'localhost' && $h !== '127.0.0.1'
        )));
    }

    /**
     * Parses and strictly validates the current HTTP_HOST for wildcard cache expansion.
     *
     * @param string|null $httpHostOverride Optional override for testing
     * @return string Normalized host or empty string when malformed
     */
    private static function extractStrictCurrentHost(?string $httpHostOverride): string
    {
        $rawHttpHost = trim($httpHostOverride ?? (function_exists('env') ? (string) env('HTTP_HOST', '') : ''));
        if ($rawHttpHost === '' || preg_match('/^([a-z0-9.-]+)(?::(\d{1,5}))?$/i', $rawHttpHost, $matches) !== 1) {
            return '';
        }

        if (isset($matches[2]) && $matches[2] !== '') {
            $port = (int) $matches[2];
            if ($port < 1 || $port > 65535) {
                return '';
            }
        }

        $norm = HostProfileLibrary::normalizeHost($matches[1]);

        return ($norm !== '' && ! str_starts_with($norm, '*.')) ? $norm : '';
    }
}
