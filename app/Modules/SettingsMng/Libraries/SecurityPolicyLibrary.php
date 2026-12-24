<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

/**
 * SecurityPolicyLibrary — Cache-Backed Operational Security Shield Policies with Hard Guardrails.
 *
 * Manages configurable operational thresholds (auto-ban TTL, strike counters, global GET ceiling,
 * Sudo confirmation TTL, audit log retention days, and CSP mode) while strictly clamping every value
 * inside safe minimum/maximum bounds and caching snapshots to avoid DB queries per HTTP request.
 */
final class SecurityPolicyLibrary
{
    /** @var string Cache key storing the validated security policy snapshot */
    private const CACHE_KEY = 'security_policy_snapshot_v1';

    /** @var int Cache TTL in seconds (1 hour) */
    private const CACHE_TTL = 3600;

    /**
     * Hard guardrail definitions `[min, max, default]` for every configurable policy field.
     *
     * @var array<string, array{0: int, 1: int, 2: int}>
     */
    public const BOUNDS = [
        'autoBanMinutes'          => [1, 1440, 15],
        'globalGetLimitPerMinute' => [60, 1000, 180],
        'strikeHoneypot'          => [1, 10, 2],
        'strikeHostScope'         => [3, 50, 10],
        'strikeHttp403'           => [5, 50, 15],
        'strikeHttp404'           => [10, 100, 30],
        'sudoTtlMinutes'          => [5, 60, 15],
        'auditRetentionDays'      => [30, 3650, 365],
    ];

    /**
     * Per-request in-memory policy cache avoiding repeated cache backend lookups.
     *
     * @var array<string, int|string>|null
     */
    private static ?array $runtimeCache = null;

    /**
     * Returns the clamped operational security policy from memory, CI4 Cache, or Settings fallback.
     *
     * @return array<string, int|string>
     */
    public static function getPolicy(): array
    {
        if (self::$runtimeCache !== null) {
            return self::$runtimeCache;
        }

        try {
            $cached = cache()->get(self::CACHE_KEY);
            if (is_array($cached) && isset($cached['autoBanMinutes'], $cached['cspMode'])) {
                self::$runtimeCache = self::sanitize($cached);

                return self::$runtimeCache;
            }
        } catch (\Throwable $e) {
            // Fall through to settings/defaults when cache backend is unavailable
        }

        $raw = [
            'autoBanMinutes'          => self::readMinutesFromSeconds('Security.autoBanSeconds', self::BOUNDS['autoBanMinutes'][2]),
            'globalGetLimitPerMinute' => self::readRawSetting('Security.globalGetLimitPerMinute', self::BOUNDS['globalGetLimitPerMinute'][2]),
            'strikeHoneypot'          => self::readRawSetting('Security.strikeHoneypot', self::BOUNDS['strikeHoneypot'][2]),
            'strikeHostScope'         => self::readRawSetting('Security.strikeHostScope', self::BOUNDS['strikeHostScope'][2]),
            'strikeHttp403'           => self::readRawSetting('Security.strikeHttp403', self::BOUNDS['strikeHttp403'][2]),
            'strikeHttp404'           => self::readRawSetting('Security.strikeHttp404', self::BOUNDS['strikeHttp404'][2]),
            'sudoTtlMinutes'          => self::readMinutesFromSeconds('Security.sudoTtlSeconds', self::BOUNDS['sudoTtlMinutes'][2]),
            'auditRetentionDays'      => self::readRawSetting('Security.auditRetentionDays', self::BOUNDS['auditRetentionDays'][2]),
            'cspMode'                 => self::readRawSetting('Security.cspMode', CspPolicyLibrary::MODE_ENFORCE),
        ];

        $sanitized          = self::sanitize($raw);
        self::$runtimeCache = $sanitized;

        try {
            cache()->save(self::CACHE_KEY, $sanitized, self::CACHE_TTL);
        } catch (\Throwable $e) {
            // Keep runtime snapshot even if cache persistence fails
        }

        return $sanitized;
    }

    /**
     * Strictly clamps every policy field inside its safe hardcoded bounds (`BOUNDS`) and
     * prevents disabling CSP (`off` is normalized to `enforce`).
     *
     * @param array<string, mixed> $raw Raw input or stored settings map
     *
     * @return array<string, int|string>
     */
    public static function sanitize(array $raw): array
    {
        $clean = [];
        foreach (self::BOUNDS as $key => [$min, $max, $default]) {
            $val         = is_numeric($raw[$key] ?? null) ? (int) $raw[$key] : $default;
            $clean[$key] = max($min, min($max, $val));
        }

        $rawCsp           = strtolower(trim((string) ($raw['cspMode'] ?? CspPolicyLibrary::MODE_ENFORCE)));
        $clean['cspMode'] = $rawCsp === CspPolicyLibrary::MODE_REPORT_ONLY
            ? CspPolicyLibrary::MODE_REPORT_ONLY
            : CspPolicyLibrary::MODE_ENFORCE;

        return $clean;
    }

    /**
     * Persists validated security policy thresholds into CodeIgniter Settings and refreshes cache.
     *
     * @param array<string, mixed> $input Validated user input array
     *
     * @return array<string, int|string> Saved sanitized policy values
     */
    public static function savePolicy(array $input): array
    {
        $clean    = self::sanitize($input);
        $settings = service('settings');

        $settings->set('Security.autoBanSeconds', ((int) $clean['autoBanMinutes']) * 60);
        $settings->set('Security.globalGetLimitPerMinute', (int) $clean['globalGetLimitPerMinute']);
        $settings->set('Security.strikeHoneypot', (int) $clean['strikeHoneypot']);
        $settings->set('Security.strikeHostScope', (int) $clean['strikeHostScope']);
        $settings->set('Security.strikeHttp403', (int) $clean['strikeHttp403']);
        $settings->set('Security.strikeHttp404', (int) $clean['strikeHttp404']);
        $settings->set('Security.sudoTtlSeconds', ((int) $clean['sudoTtlMinutes']) * 60);
        $settings->set('Security.auditRetentionDays', (int) $clean['auditRetentionDays']);
        $settings->set('Security.cspMode', (string) $clean['cspMode']);

        self::$runtimeCache = $clean;
        try {
            cache()->save(self::CACHE_KEY, $clean, self::CACHE_TTL);
        } catch (\Throwable $e) {
            // Non-fatal if cache write fails
        }

        return $clean;
    }

    /**
     * Resets only the in-memory per-request policy cache (safe for FrankenPHP Worker Mode).
     *
     * @return void
     */
    public static function resetRequestState(): void
    {
        self::$runtimeCache = null;
    }

    /**
     * Clears both in-memory and CI4 cache snapshots so updated settings apply immediately.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::$runtimeCache = null;
        try {
            cache()->delete(self::CACHE_KEY);
        } catch (\Throwable $e) {
            // Ignore cache driver deletion errors
        }
    }

    /**
     * Returns immutable code-level core security summaries for read-only admin display.
     *
     * @return array{
     *   sessionMinutes: int,
     *   unusedPatDays: int,
     *   defaultPatDays: int,
     *   honeypotEnabled: bool,
     *   hmacChainEnabled: bool
     * }
     */
    public static function getCoreLockedSummary(): array
    {
        $sessionExp = 7200;
        $unusedPat  = 30 * DAY;
        try {
            $sessionCfg = config('Session');
            $tokenCfg   = config('AuthToken');
            $sessionExp = (int) ($sessionCfg->expiration ?? 7200);
            $unusedPat  = (int) ($tokenCfg->unusedTokenLifetime ?? (30 * DAY));
        } catch (\Throwable $e) {
        }

        return [
            'sessionMinutes'   => max(1, (int) round($sessionExp / 60)),
            'unusedPatDays'    => max(1, (int) round($unusedPat / DAY)),
            'defaultPatDays'   => 90,
            'honeypotEnabled'  => true,
            'hmacChainEnabled' => true,
        ];
    }

    /**
     * Reads a raw setting value safely, returning `$default` when unavailable.
     *
     * @param string $key     Settings key (`Security.*`)
     * @param mixed  $default Fallback default value
     *
     * @return mixed
     */
    private static function readRawSetting(string $key, mixed $default): mixed
    {
        try {
            helper('setting');
            $val = setting($key);

            return $val ?? $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }

    /**
     * Reads a duration setting stored in seconds and converts it into whole minutes.
     *
     * @param string $key            Settings key (`Security.*`)
     * @param int    $defaultMinutes Fallback duration in minutes
     *
     * @return int
     */
    private static function readMinutesFromSeconds(string $key, int $defaultMinutes): int
    {
        $val = self::readRawSetting($key, null);
        if (! is_numeric($val)) {
            return $defaultMinutes;
        }

        return max(1, (int) round(((int) $val) / 60));
    }
}
