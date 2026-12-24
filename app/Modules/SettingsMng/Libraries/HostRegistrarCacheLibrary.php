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
     * Soft TTL in seconds before a node refreshes its local allowed-host bootstrap snapshot.
     *
     * @var int
     */
    public const BOOTSTRAP_HOSTS_TTL = 300;

    /**
     * Per-request memoized payload of `host_profiles_allowed.json` avoiding duplicate file reads.
     *
     * @var array{loaded: bool, data: array<string, mixed>|null}|null
     */
    private static ?array $cachedFilePayload = null;

    /**
     * Resets the per-request memoized JSON file snapshot (safe for FrankenPHP Worker Mode).
     *
     * @return void
     */
    public static function resetRequestState(): void
    {
        self::$cachedFilePayload = null;
    }

    /**
     * Reads and caches the decoded allowed-host JSON snapshot once per request.
     *
     * @return array<string, mixed>|null
     */
    private static function readCacheFilePayload(): ?array
    {
        if (self::$cachedFilePayload !== null) {
            return self::$cachedFilePayload['data'];
        }

        $cacheFile = self::cacheFilePath();
        $decoded   = ($cacheFile !== '' && is_file($cacheFile))
            ? json_decode((string) @file_get_contents($cacheFile), true)
            : null;
        $data = is_array($decoded) ? $decoded : null;

        self::$cachedFilePayload = ['loaded' => true, 'data' => $data];

        return $data;
    }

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
            $payloadData = [
                'generated_at' => time(),
                'patterns'     => array_values(array_unique($patterns)),
            ];
            $encoded = json_encode($payloadData, JSON_UNESCAPED_SLASHES);
            if (is_string($encoded)) {
                $tmpFile = $cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
                if (@file_put_contents($tmpFile, $encoded, LOCK_EX) !== false) {
                    if (! @rename($tmpFile, $cacheFile)) {
                        @unlink($tmpFile);
                    }
                }
            }
            self::$cachedFilePayload = ['loaded' => true, 'data' => $payloadData];
        } catch (\Throwable $e) {
            // Non-fatal: .env app.allowedHostnames fallback still remains active
        }
    }

    /**
     * Checks whether an existing allowed-host JSON snapshot has exceeded `BOOTSTRAP_HOSTS_TTL`.
     *
     * @return bool
     */
    public static function isAllowedHostsCacheStale(): bool
    {
        $decoded = self::readCacheFilePayload();
        if ($decoded === null) {
            return false;
        }

        $generatedAt = (int) ($decoded['generated_at'] ?? 0);

        return $generatedAt <= 0 || (time() - $generatedAt) > self::BOOTSTRAP_HOSTS_TTL;
    }

    /**
     * Parses a comma-separated trusted proxy list into the official `Config\App::$proxyIPs` map.
     *
     * Stock `.env` dot-notation cannot add dynamic IP keys to the empty `proxyIPs` array, so
     * `Registrar::App()` builds `['10.0.0.0/8' => 'X-Forwarded-For']` entries. Invalid IPs, malformed CIDR
     * masks, catch-all ranges (IPv4 mask below 8, IPv6 mask below 16) and unsafe header names are dropped so
     * a typo can never make every client able to spoof its address. Pure function: no DB or services.
     *
     * @param string $rawList   Comma-separated IP or CIDR entries
     * @param string $rawHeader HTTP header carrying the client IP (default `X-Forwarded-For`)
     *
     * @return array<string, string>
     */
    public static function resolveTrustedProxyIps(string $rawList, string $rawHeader): array
    {
        $header = trim($rawHeader, " \t'\"");
        if (preg_match('/^[A-Za-z][A-Za-z0-9-]{1,63}$/', $header) !== 1) {
            $header = 'X-Forwarded-For';
        }

        $proxies = [];
        foreach (explode(',', trim($rawList, " \t'\"")) as $rawEntry) {
            $entry = trim($rawEntry);
            if ($entry === '') {
                continue;
            }

            $address = $entry;
            $mask    = null;
            if (str_contains($entry, '/')) {
                [$address, $mask] = explode('/', $entry, 2);
            }

            $isIpv4 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
            $isIpv6 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
            if (! $isIpv4 && ! $isIpv6) {
                continue;
            }

            if ($mask !== null) {
                $minMask = $isIpv4 ? 8 : 16;
                $maxMask = $isIpv4 ? 32 : 128;
                if (! ctype_digit($mask) || (int) $mask < $minMask || (int) $mask > $maxMask) {
                    continue;
                }
            }

            $proxies[$entry] = $header;
        }

        return $proxies;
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

        $decoded = self::readCacheFilePayload();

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
        $rawSource = $httpHostOverride;
        if ($rawSource === null) {
            if (class_exists(\Config\Services::class) && \Config\Services::has('superglobals')) {
                $rawSource = (string) (service('superglobals')->server('HTTP_HOST') ?? '');
            } elseif (function_exists('env')) {
                $rawSource = (string) env('HTTP_HOST', '');
            } else {
                $rawSource = '';
            }
        }

        $rawHttpHost = trim($rawSource);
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
