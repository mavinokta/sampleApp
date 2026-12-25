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
     * Development-only CDN origin dynamically permitted strictly when Vite build artifacts are absent in non-production.
     *
     * @var string
     */
    public const DEV_FALLBACK_CDN_ORIGIN = 'https://cdn.jsdelivr.net';

    /**
     * Canonical single-source `Config\ContentSecurityPolicy` property map consumed by `SettingsMng\Config\Registrar` (`A3a`).
     *
     * Keywords in `$validSources` (`self`, `none`, `unsafe-inline`, `unsafe-eval`, `wasm-unsafe-eval`) are stored
     * unquoted as required by `CodeIgniter\HTTP\ContentSecurityPolicy::addToHeader()`.
     *
     * @var array<string, mixed>
     */
    public const REGISTRAR_DIRECTIVES = [
        'reportURI'      => '/csp-report',
        'autoNonce'      => false,
        'defaultSrc'     => 'none',
        'baseURI'        => 'self',
        'objectSrc'      => 'none',
        'frameAncestors' => 'none',
        'formAction'     => ['self', 'https://accounts.google.com'],
        'scriptSrc'      => ['self', 'unsafe-eval', 'wasm-unsafe-eval'],
        'scriptSrcElem'  => [],
        'scriptSrcAttr'  => [],
        'styleSrc'       => ['self', 'unsafe-inline', 'https://fonts.googleapis.com'],
        'styleSrcElem'   => [],
        'styleSrcAttr'   => 'unsafe-inline',
        'fontSrc'        => ['self', 'data:', 'https://fonts.gstatic.com'],
        'imageSrc'       => ['self', 'data:', 'blob:', 'https://*.googleusercontent.com'],
        'mediaSrc'       => ['self', 'blob:', 'data:'],
        'workerSrc'      => ['self', 'blob:'],
        'childSrc'       => ['self', 'blob:'],
        'manifestSrc'    => 'self',
        'connectSrc'     => ['self', 'https://storage.googleapis.com'],
    ];

    /**
     * CSP keyword tokens automatically single-quoted by CodeIgniter's `ContentSecurityPolicy`.
     *
     * @var list<string>
     */
    private const QUOTED_KEYWORDS = [
        'self',
        'none',
        'unsafe-inline',
        'unsafe-eval',
        'strict-dynamic',
        'unsafe-hashes',
        'wasm-unsafe-eval',
    ];

    /**
     * Checks whether the non-production zero-build CDN fallback may be dynamically enabled.
     *
     * Returns `false` unconditionally when `$env` is `'production'` or when compiled Vite manifest exists.
     *
     * @param bool|null   $hasManifestOverride Optional manifest presence override for unit tests
     * @param string|null $envOverride         Optional environment name override for unit tests
     *
     * @return bool
     */
    public static function shouldAllowDevZeroBuildCdn(?bool $hasManifestOverride = null, ?string $envOverride = null): bool
    {
        $env = $envOverride ?? (defined('ENVIRONMENT') ? (string) ENVIRONMENT : 'production');
        if ($env === 'production') {
            return false;
        }

        $hasManifest = $hasManifestOverride ?? (
            defined('FCPATH')
            && (is_file(FCPATH . 'dist/.vite/manifest.json') || is_file(FCPATH . 'dist/manifest.json'))
        );

        return ! $hasManifest;
    }

    /**
     * Builds the associative CSP directive map directly from `self::REGISTRAR_DIRECTIVES`
     * including dynamic module `csp.connect_sources` origins.
     *
     * @return array<string, string> Map of CSP directive names to source expressions
     */
    public static function buildDirectives(): array
    {
        $extraOrigins = self::resolveDynamicConnectOrigins();
        $connectItems = array_merge((array) self::REGISTRAR_DIRECTIVES['connectSrc'], $extraOrigins);
        $reportUri    = function_exists('site_url') ? site_url('csp-report') : (string) self::REGISTRAR_DIRECTIVES['reportURI'];

        return [
            'default-src'     => self::formatSources(self::REGISTRAR_DIRECTIVES['defaultSrc']),
            'base-uri'        => self::formatSources(self::REGISTRAR_DIRECTIVES['baseURI']),
            'object-src'      => self::formatSources(self::REGISTRAR_DIRECTIVES['objectSrc']),
            'frame-ancestors' => self::formatSources(self::REGISTRAR_DIRECTIVES['frameAncestors']),
            'form-action'     => self::formatSources(self::REGISTRAR_DIRECTIVES['formAction']),
            'script-src'      => self::formatSources(self::REGISTRAR_DIRECTIVES['scriptSrc']),
            'style-src'       => self::formatSources(self::REGISTRAR_DIRECTIVES['styleSrc']),
            'style-src-attr'  => self::formatSources(self::REGISTRAR_DIRECTIVES['styleSrcAttr']),
            'font-src'        => self::formatSources(self::REGISTRAR_DIRECTIVES['fontSrc']),
            'img-src'         => self::formatSources(self::REGISTRAR_DIRECTIVES['imageSrc']),
            'media-src'       => self::formatSources(self::REGISTRAR_DIRECTIVES['mediaSrc']),
            'worker-src'      => self::formatSources(self::REGISTRAR_DIRECTIVES['workerSrc']),
            'child-src'       => self::formatSources(self::REGISTRAR_DIRECTIVES['childSrc']),
            'manifest-src'    => self::formatSources(self::REGISTRAR_DIRECTIVES['manifestSrc']),
            'connect-src'     => self::formatSources($connectItems),
            'report-uri'      => $reportUri,
        ];
    }

    /**
     * Synchronizes CodeIgniter's native `ContentSecurityPolicy` instance (`service('csp')`) with
     * the persisted runtime mode (`enforce` vs `report_only`), subfolder-aware `report-uri`,
     * dynamic module `csp.connect_sources`, and non-production zero-build CDN fallback.
     *
     * @param ContentSecurityPolicy $csp                 Active CodeIgniter CSP service instance
     * @param bool|null             $hasManifestOverride Optional manifest presence override for tests
     * @param string|null           $envOverride         Optional environment override for tests
     *
     * @return void
     */
    public static function configureNativeCsp(
        ContentSecurityPolicy $csp,
        ?bool $hasManifestOverride = null,
        ?string $envOverride = null
    ): void {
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

        if (self::shouldAllowDevZeroBuildCdn($hasManifestOverride, $envOverride)) {
            $csp->addScriptSrc(self::DEV_FALLBACK_CDN_ORIGIN, $isReportOnly);
            $csp->addStyleSrc(self::DEV_FALLBACK_CDN_ORIGIN, $isReportOnly);
            $csp->addFontSrc(self::DEV_FALLBACK_CDN_ORIGIN, $isReportOnly);
            $csp->addConnectSrc(self::DEV_FALLBACK_CDN_ORIGIN, $isReportOnly);
        }
    }

    /**
     * Formats one or more `ContentSecurityPolicy` source tokens into a header expression string.
     *
     * @param list<string>|string $raw Raw directive value from `REGISTRAR_DIRECTIVES`
     *
     * @return string
     */
    private static function formatSources(array|string $raw): string
    {
        $tokens    = is_array($raw) ? $raw : [$raw];
        $formatted = [];
        foreach ($tokens as $token) {
            $clean = trim((string) $token);
            if ($clean === '') {
                continue;
            }
            $formatted[] = in_array($clean, self::QUOTED_KEYWORDS, true) ? "'{$clean}'" : $clean;
        }

        return implode(' ', $formatted);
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

        log_message('error', '[CSP] Violation ({mode}) ip={ip} directive={dir} blocked={blocked} doc={doc}', [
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
