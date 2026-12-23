<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

use ArrayObject;
use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\ContentSecurityPolicy;

/**
 * CspPolicyLibrary — Configurable Dual-Mode Content-Security-Policy (CSP) Policy & Violation Collector.
 *
 * Emits either an enforced `Content-Security-Policy` header or a monitoring
 * `Content-Security-Policy-Report-Only` header calibrated for Dual-Engine SSR HTML + Alpine.js,
 * Vue 3 + PrimeVue 4, Google Fonts, Google OAuth, and optional module `csp.connect_sources` listeners.
 */
final class CspPolicyLibrary
{
    /** @var string Enforcing CSP policy mode (`Content-Security-Policy`) */
    public const MODE_ENFORCE = 'enforce';

    /** @var string Observation CSP mode (`Content-Security-Policy-Report-Only`) */
    public const MODE_REPORT_ONLY = 'report_only';

    /** @var string Disabled CSP header emission mode */
    public const MODE_OFF = 'off';

    /** @var string CodeIgniter Settings key storing the active CSP policy mode */
    private const SETTING_KEY = 'Security.cspMode';

    /**
     * Resolves the active CSP enforcement mode (`enforce` default, `report_only`, or `off`).
     *
     * @return string One of `MODE_ENFORCE`, `MODE_REPORT_ONLY`, or `MODE_OFF`
     */
    public static function resolveMode(): string
    {
        try {
            $policyMode = strtolower(trim((string) (SecurityPolicyLibrary::getPolicy()['cspMode'] ?? self::MODE_ENFORCE)));

            return $policyMode === self::MODE_REPORT_ONLY
                ? self::MODE_REPORT_ONLY
                : self::MODE_ENFORCE;
        } catch (\Throwable $e) {
            return self::MODE_ENFORCE;
        }
    }

    /**
     * Persists a validated CSP enforcement mode in CodeIgniter Settings (`enforce` or `report_only`).
     *
     * @param string $mode Candidate CSP mode (`enforce` or `report_only`)
     *
     * @return string Saved normalized mode
     */
    public static function setMode(string $mode): string
    {
        $clean = ($mode === self::MODE_REPORT_ONLY)
            ? self::MODE_REPORT_ONLY
            : self::MODE_ENFORCE;

        service('settings')->set(self::SETTING_KEY, $clean);
        SecurityPolicyLibrary::clearCache();

        return $clean;
    }

    /**
     * Resolves the HTTP response header name corresponding to the active or given CSP mode.
     *
     * @param string|null $mode Optional explicit CSP mode
     *
     * @return string Header name, or empty string when disabled (`MODE_OFF`)
     */
    public static function resolveHeaderName(?string $mode = null): string
    {
        $activeMode = $mode ?? self::resolveMode();

        return match ($activeMode) {
            self::MODE_REPORT_ONLY => 'Content-Security-Policy-Report-Only',
            self::MODE_OFF         => '',
            default                => 'Content-Security-Policy',
        };
    }

    /**
     * Builds the associative CSP directive map including dynamic module `csp.connect_sources` origins.
     *
     * @return array<string, string> Map of CSP directive names to source expressions
     */
    public static function buildDirectives(): array
    {
        $extraOrigins = self::resolveDynamicConnectOrigins();
        $connectSrc   = "'self' https://cdn.jsdelivr.net https://storage.googleapis.com";
        if ($extraOrigins !== []) {
            $connectSrc .= ' ' . implode(' ', $extraOrigins);
        }

        $reportUri = function_exists('site_url') ? site_url('csp-report') : '/csp-report';

        return [
            'default-src'     => "'none'",
            'base-uri'        => "'self'",
            'object-src'      => "'none'",
            'frame-ancestors' => "'none'",
            'form-action'     => "'self' https://accounts.google.com",
            'script-src'      => "'self' 'unsafe-eval' 'wasm-unsafe-eval' https://cdn.jsdelivr.net",
            'style-src'       => "'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net",
            'style-src-attr'  => "'unsafe-inline'",
            'font-src'        => "'self' data: https://fonts.gstatic.com https://cdn.jsdelivr.net",
            'img-src'         => "'self' data: blob: https://*.googleusercontent.com",
            'media-src'       => "'self' blob: data:",
            'worker-src'      => "'self' blob:",
            'child-src'       => "'self' blob:",
            'manifest-src'    => "'self'",
            'connect-src'     => $connectSrc,
            'report-uri'      => $reportUri,
        ];
    }

    /**
     * Synchronizes CodeIgniter's native `ContentSecurityPolicy` instance (`service('csp')`) with
     * the persisted runtime mode (`enforce` vs `report_only`), the subfolder-aware `report-uri`
     * (`site_url('csp-report')`), and dynamic module `csp.connect_sources`.
     *
     * @param ContentSecurityPolicy $csp Active CodeIgniter CSP service instance
     *
     * @return void
     */
    public static function configureNativeCsp(ContentSecurityPolicy $csp): void
    {
        if (! $csp->enabled()) {
            return;
        }

        $isReportOnly = self::resolveMode() === self::MODE_REPORT_ONLY;
        $csp->reportOnly($isReportOnly);
        $csp->setReportURI(site_url('csp-report'));

        $extraOrigins = self::resolveDynamicConnectOrigins();
        if ($extraOrigins !== []) {
            $csp->addConnectSrc($extraOrigins, $isReportOnly);
        }
    }

    /**
     * Compiles all CSP directives into a semicolon-delimited HTTP header value.
     *
     * @return string Serialized Content-Security-Policy header value
     */
    public static function buildPolicyValue(): string
    {
        $parts = [];
        foreach (self::buildDirectives() as $directive => $sources) {
            $parts[] = trim($directive . ' ' . $sources);
        }

        return implode('; ', $parts);
    }

    /**
     * Parses and logs an incoming browser CSP violation JSON report (`csp-report` or Reporting API array).
     *
     * @param string $rawBody   Raw HTTP POST JSON body
     * @param string $ipAddress Reporting client IP address
     *
     * @return bool True when a valid violation payload was logged, false otherwise
     */
    public static function recordViolationReport(string $rawBody, string $ipAddress): bool
    {
        if ($rawBody === '' || strlen($rawBody) > 8192) {
            return false;
        }

        $decoded = json_decode($rawBody, true);
        if (! is_array($decoded)) {
            return false;
        }

        $report = [];
        if (is_array($decoded['csp-report'] ?? null)) {
            $report = $decoded['csp-report'];
        } elseif (is_array($decoded[0]['body'] ?? null)) {
            $report = $decoded[0]['body'];
        } else {
            return false;
        }

        $directive = self::sanitizeReportValue((string) ($report['effective-directive'] ?? $report['effectiveDirective'] ?? $report['violated-directive'] ?? 'unknown'));
        $blocked   = self::sanitizeReportValue((string) ($report['blocked-uri'] ?? $report['blockedURL'] ?? 'inline'));
        $docUri    = self::sanitizeReportValue((string) ($report['document-uri'] ?? $report['documentURL'] ?? ''));

        log_message('warning', '[CSP] Violation ({mode}) ip={ip} directive={dir} blocked={blocked} doc={doc}', [
            'mode'    => self::resolveMode(),
            'ip'      => self::sanitizeReportValue($ipAddress),
            'dir'     => $directive,
            'blocked' => $blocked,
            'doc'     => $docUri,
        ]);

        return true;
    }

    /**
     * Validates and normalizes an external `connect-src` scheme/host/port origin.
     *
     * @param string $rawUrl Raw URL or origin candidate
     *
     * @return string Normalized origin or empty string when invalid
     */
    public static function normalizeConnectOrigin(string $rawUrl): string
    {
        $trimmed = trim($rawUrl);
        if ($trimmed === '') {
            return '';
        }

        $parsed = parse_url($trimmed);
        if (! is_array($parsed) || empty($parsed['host'])) {
            return '';
        }

        $scheme         = strtolower((string) ($parsed['scheme'] ?? ''));
        $allowedSchemes = ENVIRONMENT === 'production' ? ['wss', 'https'] : ['wss', 'https', 'ws', 'http'];
        if (! in_array($scheme, $allowedSchemes, true)) {
            return '';
        }

        $host = strtolower(trim((string) $parsed['host']));
        if (preg_match('/\A[a-z0-9.-]+\z/', $host) !== 1) {
            return '';
        }

        $port = isset($parsed['port']) && (int) $parsed['port'] > 0 && (int) $parsed['port'] <= 65535
            ? ':' . (int) $parsed['port']
            : '';

        return "{$scheme}://{$host}{$port}";
    }

    /**
     * Collects validated dynamic `connect-src` origins from installed modules (`csp.connect_sources`)
     * and optional `.env` `CSP_EXTRA_CONNECT_SRC` overrides without hardcoding optional module hosts.
     *
     * @return list<string>
     */
    private static function resolveDynamicConnectOrigins(): array
    {
        $candidates = [];

        try {
            if (class_exists(Events::class)) {
                $payload = new ArrayObject(['sources' => []]);
                Events::trigger('csp.connect_sources', $payload);
                if (is_array($payload['sources'] ?? null)) {
                    foreach ($payload['sources'] as $src) {
                        $candidates[] = (string) $src;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Keep baseline CSP directives intact when module event listeners fail
        }

        $envExtra = function_exists('env') ? trim((string) env('CSP_EXTRA_CONNECT_SRC', '')) : '';
        if ($envExtra !== '') {
            foreach (preg_split('/[\s,;]+/', $envExtra) ?: [] as $item) {
                $candidates[] = (string) $item;
            }
        }

        $origins = [];
        foreach ($candidates as $candidate) {
            $norm = self::normalizeConnectOrigin((string) $candidate);
            if ($norm !== '' && ! in_array($norm, $origins, true)) {
                $origins[] = $norm;
            }
        }

        return $origins;
    }

    /**
     * Strips ASCII control characters and caps report field length to prevent log injection.
     *
     * @param string $value Raw untrusted report field string
     *
     * @return string Sanitized single-line string (max 200 characters)
     */
    private static function sanitizeReportValue(string $value): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);

        return mb_substr(trim((string) $clean), 0, 200);
    }
}
