<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\IncomingRequest;

/**
 * IpStrikeBoxLibrary — Cache-Backed IP Strike Counter & Temporary Auto-Ban Registry.
 *
 * Tracks repeated security violations (`honeypot`, `host_scope`, `http_403`, `http_404`)
 * within a 60-second window using official CI4 Cache (`cache()`), automatically locking
 * offending IPs for a configurable ban TTL (`DEFAULT_BAN_SECONDS`) and exposing
 * management helpers for the `/auditmng` security console.
 */
final class IpStrikeBoxLibrary
{
    /**
     * Default temporary ban duration in seconds (`15 minutes`).
     *
     * @var int
     */
    public const DEFAULT_BAN_SECONDS = 900;

    /**
     * Rolling strike tracking window duration in seconds.
     *
     * @var int
     */
    public const STRIKE_WINDOW_SECONDS = 60;

    /**
     * Maximum number of active IP ban hashes stored in the lookup index.
     *
     * @var int
     */
    public const MAX_INDEXED_BANS = 200;

    /**
     * Strike count thresholds per reason within `STRIKE_WINDOW_SECONDS`.
     *
     * @var array<string, int>
     */
    public const THRESHOLDS = [
        'honeypot'   => 2,
        'host_scope' => 10,
        'http_403'   => 15,
        'http_404'   => 30,
    ];

    /**
     * Cache key prefix storing individual ban records.
     *
     * @var string
     */
    private const BAN_KEY_PREFIX = 'ip_ban_';

    /**
     * Cache key storing the bounded map of banned IP hashes (`hash => ip`).
     *
     * @var string
     */
    private const BAN_INDEX_KEY = 'ip_ban_index';

    /**
     * Per-request deduplication guard preventing double counting in both `after()` and shutdown.
     *
     * @var bool
     */
    private static bool $strikeRecordedForRequest = false;

    /**
     * Builds the cache subject hash for an IP address.
     *
     * IPv4 (and IPv4-mapped IPv6) addresses are keyed individually, while native IPv6 addresses are
     * keyed by their `/64` prefix so a single subscriber cannot rotate interface IDs to evade bans.
     *
     * @param string $ip Validated client IP address
     *
     * @return string
     */
    public static function subjectKey(string $ip): string
    {
        $binary = @inet_pton($ip);
        if ($binary === false || strlen($binary) !== 16) {
            return md5($ip);
        }

        $mappedPrefix = str_repeat("\x00", 10) . "\xff\xff";
        if (str_starts_with($binary, $mappedPrefix)) {
            return md5((string) inet_ntop(substr($binary, 12)));
        }

        return md5('v6/64:' . bin2hex(substr($binary, 0, 8)));
    }

    /**
     * Marks the current request as already evaluated so `IpGuardFilter` does not add an IP strike.
     *
     * Used for authenticated RBAC denials: logged-in actors are accountable per user, and counting
     * their 403s per IP would ban every colleague sharing the same NAT or reverse-proxy address.
     *
     * @return void
     */
    public static function suppressStrikeForRequest(): void
    {
        self::$strikeRecordedForRequest = true;
    }

    /**
     * Returns whether a strike has already been recorded during the current PHP request.
     *
     * @return bool
     */
    public static function hasRecordedStrikeForRequest(): bool
    {
        return self::$strikeRecordedForRequest;
    }

    /**
     * Resets the per-request deduplication flag (primarily used by CLI self-tests).
     *
     * @return void
     */
    public static function resetRequestFlag(): void
    {
        self::$strikeRecordedForRequest = false;
    }

    /**
     * Determines whether a 404 request path corresponds to benign browser metadata lookups.
     *
     * @param string $path Raw request URI path
     *
     * @return bool
     */
    public static function isBenign404Path(string $path): bool
    {
        $normalized = '/' . ltrim(strtolower(trim($path)), '/');

        if (in_array($normalized, ['/favicon.ico', '/robots.txt'], true)) {
            return true;
        }
        if (str_starts_with($normalized, '/apple-touch-icon') || str_starts_with($normalized, '/.well-known/')) {
            return true;
        }

        return str_ends_with($normalized, '.map');
    }

    /**
     * Checks whether the current request belongs to an already-authenticated Shield session or Bearer PAT actor
     * without starting a new PHP session on cookie-less or forged-cookie traffic (`[KI-21]`, `[A1]`).
     *
     * @return bool
     */
    public static function isCurrentActorAuthenticated(): bool
    {
        if (! function_exists('auth')) {
            return false;
        }

        try {
            $hasActiveSession = session_status() === PHP_SESSION_ACTIVE;
            if (! $hasActiveSession && is_cli()) {
                $sessField        = (string) (config('Auth')->sessionConfig['field'] ?? 'user');
                $hasActiveSession = session()->get($sessField) !== null;
            }

            if ($hasActiveSession && auth('session')->loggedIn()) {
                return true;
            }

            $req = service('request');
            if ($req instanceof IncomingRequest && $req->hasHeader('Authorization') && auth('tokens')->loggedIn()) {
                return true;
            }
        } catch (\Throwable $e) {
            return false;
        }

        return false;
    }

    /**
     * Checks whether the current Shield authenticated actor belongs to `superadmin`.
     *
     * @return bool
     */
    public static function isCurrentActorExemptSuperadmin(): bool
    {
        if (! function_exists('auth')) {
            return false;
        }

        try {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                $req        = service('request');
                $sessionCfg = config('Session');
                $cookieName = (string) ($sessionCfg->cookieName ?: 'ci_session');
                $cookieVal  = ($req instanceof IncomingRequest && $cookieName !== '')
                    ? (string) ($req->getCookie($cookieName) ?? '')
                    : '';
                if ($cookieVal === '') {
                    return false;
                }

                // Prevent banned traffic carrying forged session cookies from starting PHP sessions and creating files on disk.
                if (($sessionCfg->driver ?? '') === \CodeIgniter\Session\Handlers\FileHandler::class) {
                    if (preg_match('/\A[0-9a-f]{32}\z/', $cookieVal) !== 1) {
                        return false;
                    }
                    $rawSavePath = trim((string) ($sessionCfg->savePath ?? ''));
                    if ($rawSavePath === '') {
                        $rawSavePath = trim((string) ini_get('session.save_path'));
                    }
                    $savePath    = rtrim($rawSavePath !== '' ? $rawSavePath : (WRITEPATH . 'session'), '/\\');
                    $ipPrefix    = ! empty($sessionCfg->matchIP) ? md5((string) $req->getIPAddress()) : '';
                    $sessionFile = $savePath . DIRECTORY_SEPARATOR . $cookieName . $ipPrefix . $cookieVal;
                    if (! is_file($sessionFile)) {
                        return false;
                    }
                }
            }

            if (! auth()->loggedIn()) {
                return false;
            }
            $user = auth()->user();

            return $user !== null && $user->inGroup('superadmin');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Returns the active ban payload with remaining `retry_after` seconds, or null if not blocked.
     *
     * @param string $ip Client IP address
     *
     * @return array<string, mixed>|null
     */
    public static function isBlocked(string $ip): ?array
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        try {
            $entry = cache()->get(self::BAN_KEY_PREFIX . self::subjectKey($ip));
            if (! is_array($entry)) {
                return null;
            }

            $expiresTs = (int) ($entry['expires_ts'] ?? 0);
            if ($expiresTs <= time()) {
                return null;
            }

            $entry['retry_after'] = max(1, $expiresTs - time());

            return $entry;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Increments the minute-bucketed IP strike counter (`current + previous` window) via
     * `CacheInterface::increment()` (`C10`) and applies an auto-ban when threshold is reached.
     *
     * Falls back cleanly to `get + save` on cache drivers where `increment()` returns `false`
     * (such as Memcached with `raw = false`).
     *
     * @param string   $ip              Client IP address
     * @param string   $reason          Strike category (`honeypot`, `host_scope`, `http_403`, `http_404`)
     * @param string   $path            Requested URI path
     * @param bool     $allowCliForTest Allow execution inside CLI Spark self-tests
     * @param int|null $nowOverride     Optional deterministic Unix timestamp for window-boundary tests
     *
     * @return bool True when an auto-ban was triggered by this strike
     */
    public static function recordStrike(
        string $ip,
        string $reason,
        string $path = '',
        bool $allowCliForTest = false,
        ?int $nowOverride = null
    ): bool {
        if ((is_cli() && ! $allowCliForTest) || ! isset(self::THRESHOLDS[$reason])) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP) === false || self::isCurrentActorExemptSuperadmin()) {
            return false;
        }
        if ($reason === 'http_403' && self::isCurrentActorAuthenticated()) {
            return false;
        }
        if ($reason === 'http_404' && self::isBenign404Path($path)) {
            return false;
        }

        self::$strikeRecordedForRequest = true;

        try {
            $cache     = cache();
            $hash      = self::subjectKey($ip);
            $now       = ($nowOverride !== null && $nowOverride > 0) ? $nowOverride : time();
            $windowId  = intdiv($now, self::STRIKE_WINDOW_SECONDS);
            $curKey    = self::windowStrikeKey($reason, $hash, $windowId);
            $prevKey   = self::windowStrikeKey($reason, $hash, $windowId - 1);
            $windowTtl = self::STRIKE_WINDOW_SECONDS * 2;

            if ($cache->get($curKey) === null) {
                $cache->save($curKey, 0, $windowTtl);
            }

            $incremented = $cache->increment($curKey);
            if (is_int($incremented)) {
                $curCount = $incremented;
            } else {
                $existing = $cache->get($curKey);
                $curCount = (is_numeric($existing) ? max(0, (int) $existing) : 0) + 1;
                $cache->save($curKey, $curCount, $windowTtl);
            }

            $prevRaw         = $cache->get($prevKey);
            $prevCount       = is_numeric($prevRaw) ? max(0, (int) $prevRaw) : 0;
            $elapsedInWindow = $now % self::STRIKE_WINDOW_SECONDS;
            $prevWeight      = (self::STRIKE_WINDOW_SECONDS - $elapsedInWindow) / self::STRIKE_WINDOW_SECONDS;
            $strikes         = $curCount + (int) round($prevCount * $prevWeight);

            $policy       = SecurityPolicyLibrary::getPolicy();
            $thresholdMap = [
                'honeypot'   => (int) ($policy['strikeHoneypot'] ?? self::THRESHOLDS['honeypot']),
                'host_scope' => (int) ($policy['strikeHostScope'] ?? self::THRESHOLDS['host_scope']),
                'http_403'   => (int) ($policy['strikeHttp403'] ?? self::THRESHOLDS['http_403']),
                'http_404'   => (int) ($policy['strikeHttp404'] ?? self::THRESHOLDS['http_404']),
            ];
            $threshold = $thresholdMap[$reason] ?? self::THRESHOLDS[$reason];

            if ($strikes >= $threshold) {
                self::banIp($ip, $reason, $strikes, $path);

                return true;
            }
        } catch (\Throwable $e) {
            return false;
        }

        return false;
    }

    /**
     * Stores an IP ban entry in cache and updates the bounded lookup index.
     *
     * @param string   $ip        Target IP address
     * @param string   $reason    Strike category reason
     * @param int      $strikes   Accumulated strike count
     * @param string   $path      Last offending URI path
     * @param int|null $customTtl Optional ban duration override in seconds
     *
     * @return void
     */
    public static function banIp(string $ip, string $reason, int $strikes, string $path = '', ?int $customTtl = null): void
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return;
        }

        $configuredTtl = self::DEFAULT_BAN_SECONDS;
        if ($customTtl === null) {
            try {
                $policy        = SecurityPolicyLibrary::getPolicy();
                $configuredTtl = ((int) ($policy['autoBanMinutes'] ?? 15)) * 60;
            } catch (\Throwable $e) {
            }
        }

        $ttl       = min(86400, max(60, $customTtl ?? $configuredTtl));
        $now       = time();
        $expiresTs = $now + $ttl;
        $hash      = self::subjectKey($ip);
        $cleanPath = substr((string) preg_replace('/[^\x20-\x7E]/', '?', $path), 0, 160);

        $entry = [
            'ip'         => $ip,
            'reason'     => $reason,
            'strikes'    => $strikes,
            'last_path'  => $cleanPath,
            'banned_at'  => date('Y-m-d H:i:s', $now),
            'expires_at' => date('Y-m-d H:i:s', $expiresTs),
            'expires_ts' => $expiresTs,
        ];

        try {
            $alreadyBlocked = self::isBlocked($ip) !== null;
            $cache          = cache();
            $cache->save(self::BAN_KEY_PREFIX . $hash, $entry, $ttl);

            $index = $cache->get(self::BAN_INDEX_KEY);
            $index = is_array($index) ? $index : [];
            unset($index[$hash]);
            $index[$hash] = $ip;
            if (count($index) > self::MAX_INDEXED_BANS) {
                $index = array_slice($index, -self::MAX_INDEXED_BANS, null, true);
            }
            $cache->save(self::BAN_INDEX_KEY, $index, 86400);

            if ($alreadyBlocked) {
                return;
            }

            if (service('throttler')->check('ip_ban_log_' . $hash, 1, MINUTE)) {
                log_message('error', '[IpStrikeBox] Auto-banned ip={ip} reason={reason} strikes={strikes} path="{path}" ttl={ttl}s', [
                    'ip'      => $ip,
                    'reason'  => $reason,
                    'strikes' => $strikes,
                    'path'    => $cleanPath,
                    'ttl'     => $ttl,
                ]);
            }

            Events::trigger('security.ip_banned', [
                'ip'      => $ip,
                'reason'  => $reason,
                'strikes' => $strikes,
                'path'    => $cleanPath,
                'ttl'     => $ttl,
            ]);
        } catch (\Throwable $e) {
            log_message('error', '[IpStrikeBox] Failed storing IP ban record: {msg}', ['msg' => $e->getMessage()]);
        }
    }

    /**
     * Lists all active banned IPs ordered newest-first while pruning expired entries from the index.
     *
     * @return list<array<string, mixed>>
     */
    public static function getBlockedIps(): array
    {
        try {
            $cache = cache();
            $index = $cache->get(self::BAN_INDEX_KEY);
            if (! is_array($index) || $index === []) {
                return [];
            }

            $active     = [];
            $cleanIndex = [];
            $now        = time();

            foreach ($index as $hash => $ip) {
                $entry = $cache->get(self::BAN_KEY_PREFIX . $hash);
                if (! is_array($entry) || (int) ($entry['expires_ts'] ?? 0) <= $now) {
                    continue;
                }

                $entry['retry_after'] = max(1, (int) $entry['expires_ts'] - $now);
                $cleanIndex[$hash]    = (string) ($entry['ip'] ?? $ip);
                $active[]             = $entry;
            }

            if (count($cleanIndex) !== count($index)) {
                $cache->save(self::BAN_INDEX_KEY, $cleanIndex, 86400);
            }

            usort($active, static fn (array $a, array $b): int => strcmp((string) ($b['banned_at'] ?? ''), (string) ($a['banned_at'] ?? '')));

            return $active;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Removes an IP ban and clears current and previous window strike counters for that IP.
     *
     * @param string   $ip          Target IP address
     * @param int|null $nowOverride Optional deterministic Unix timestamp for window-boundary tests
     *
     * @return bool
     */
    public static function unblockIp(string $ip, ?int $nowOverride = null): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        try {
            $cache    = cache();
            $hash     = self::subjectKey($ip);
            $now      = ($nowOverride !== null && $nowOverride > 0) ? $nowOverride : time();
            $windowId = intdiv($now, self::STRIKE_WINDOW_SECONDS);
            $cache->delete(self::BAN_KEY_PREFIX . $hash);

            self::deleteStrikeWindowsForHash($cache, $hash, $windowId);

            $index = $cache->get(self::BAN_INDEX_KEY);
            if (is_array($index) && isset($index[$hash])) {
                unset($index[$hash]);
                $cache->save(self::BAN_INDEX_KEY, $index, 86400);
            }

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Clears every active IP ban and associated strike counter from the registry.
     *
     * @return int Number of active IP bans cleared
     */
    public static function clearAllBlocks(): int
    {
        try {
            $cache    = cache();
            $index    = $cache->get(self::BAN_INDEX_KEY);
            $cleared  = 0;
            $windowId = intdiv(time(), self::STRIKE_WINDOW_SECONDS);

            if (is_array($index)) {
                foreach ($index as $hash => $ip) {
                    $entry = $cache->get(self::BAN_KEY_PREFIX . $hash);
                    if (is_array($entry) && (int) ($entry['expires_ts'] ?? 0) > time()) {
                        $cleared++;
                    }
                    $cache->delete(self::BAN_KEY_PREFIX . $hash);
                    self::deleteStrikeWindowsForHash($cache, (string) $hash, $windowId);
                }
            }

            $cache->delete(self::BAN_INDEX_KEY);

            return $cleared;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Re-persists active IP ban records and lookup index after a system cache wipe without
     * emitting duplicate logs or `security.ip_banned` alerts.
     *
     * @param list<array<string, mixed>> $bans Active ban entries captured via `getBlockedIps()`
     *
     * @return void
     */
    public static function restorePreservedBans(array $bans): void
    {
        if ($bans === []) {
            return;
        }

        try {
            $cache = cache();
            $index = [];
            $now   = time();

            foreach ($bans as $entry) {
                if (! is_array($entry)) {
                    continue;
                }
                $ip        = (string) ($entry['ip'] ?? '');
                $expiresTs = (int) ($entry['expires_ts'] ?? 0);
                if (filter_var($ip, FILTER_VALIDATE_IP) === false || $expiresTs <= $now) {
                    continue;
                }
                $ttl          = min(86400, max(1, $expiresTs - $now));
                $hash         = self::subjectKey($ip);
                $cache->save(self::BAN_KEY_PREFIX . $hash, $entry, $ttl);
                $index[$hash] = $ip;
            }

            if ($index !== []) {
                if (count($index) > self::MAX_INDEXED_BANS) {
                    $index = array_slice($index, -self::MAX_INDEXED_BANS, null, true);
                }
                $cache->save(self::BAN_INDEX_KEY, $index, 86400);
            }
        } catch (\Throwable $e) {
            // Non-fatal if cache driver is temporarily unavailable
        }
    }

    /**
     * Builds a minute-bucketed strike counter cache key (`ip_strike_{reason}_{hash}_{windowId}`).
     *
     * @param string $reason   Strike category
     * @param string $hash     Normalized IPv4 or IPv6 `/64` subject hash
     * @param int    $windowId Minute bucket index (`intdiv($timestamp, STRIKE_WINDOW_SECONDS)`)
     *
     * @return string
     */
    private static function windowStrikeKey(string $reason, string $hash, int $windowId): string
    {
        return 'ip_strike_' . $reason . '_' . $hash . '_' . $windowId;
    }

    /**
     * Deletes legacy, current-window, and previous-window strike counter keys for a subject hash.
     *
     * @param \CodeIgniter\Cache\CacheInterface $cache    Active cache handler
     * @param string                            $hash     Subject hash
     * @param int                               $windowId Current minute window index
     *
     * @return void
     */
    private static function deleteStrikeWindowsForHash(\CodeIgniter\Cache\CacheInterface $cache, string $hash, int $windowId): void
    {
        foreach (array_keys(self::THRESHOLDS) as $reason) {
            $cache->delete('ip_strike_' . $reason . '_' . $hash);
            $cache->delete(self::windowStrikeKey($reason, $hash, $windowId));
            $cache->delete(self::windowStrikeKey($reason, $hash, $windowId - 1));
        }
    }
}
