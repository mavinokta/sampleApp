<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use Modules\SettingsMng\Libraries\HostProfileLibrary;

/**
 * ThemeRedirectGuardLibrary (`app/Modules/ThemeMng/Libraries/ThemeRedirectGuardLibrary.php`).
 *
 * Centralizes switcher request origin checks and CWE-601 Open Redirect validation
 * for engine and language switchers while supporting multi-host subdomain profiles.
 */
final class ThemeRedirectGuardLibrary
{
    /**
     * Verifies that GET switcher requests are real same-origin top-level navigations
     * rather than browser prefetch, prerender, cross-site subresource triggers, or stripped-header CSRF probes.
     * Fails closed on GET unless `Sec-Fetch-Site: same-origin` or a validated same-origin `Referer` is present.
     *
     * @param IncomingRequest $request Active HTTP request instance
     *
     * @return bool
     */
    public static function isSafeSwitcherRequest(IncomingRequest $request): bool
    {
        if (strtoupper($request->getMethod()) === 'POST') {
            return true;
        }

        $purpose = strtolower(trim($request->getHeaderLine('Purpose') . ' ' . $request->getHeaderLine('Sec-Purpose')));
        if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender')) {
            return false;
        }

        $fetchDest = strtolower(trim($request->getHeaderLine('Sec-Fetch-Dest')));
        if ($fetchDest !== '' && $fetchDest !== 'document') {
            return false;
        }

        $fetchSite = strtolower(trim($request->getHeaderLine('Sec-Fetch-Site')));
        if ($fetchSite === 'same-origin') {
            return true;
        }
        if ($fetchSite !== '' && $fetchSite !== 'none') {
            return false;
        }

        return self::hasSameOriginReferer($request);
    }

    /**
     * Checks whether the request carries an explicit `Referer` header pointing to the active origin or configured baseURL.
     *
     * @param IncomingRequest $request Active HTTP request instance
     *
     * @return bool
     */
    private static function hasSameOriginReferer(IncomingRequest $request): bool
    {
        $referer = trim((string) $request->getHeaderLine('Referer'));
        if ($referer === '') {
            return false;
        }

        $parts = parse_url($referer);
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host   = strtolower((string) ($parts['host'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        $port      = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $baseParts = parse_url(site_url('/'));
        if (is_array($baseParts)) {
            $baseScheme = strtolower((string) ($baseParts['scheme'] ?? 'http'));
            $baseHost   = strtolower((string) ($baseParts['host'] ?? ''));
            $basePort   = (int) ($baseParts['port'] ?? ($baseScheme === 'https' ? 443 : 80));
            if ($baseHost !== '' && $host === $baseHost && $port === $basePort) {
                return true;
            }
        }

        $rawCurrentHost = trim((string) ($request->getServer('HTTP_HOST') ?? ''));
        if ($rawCurrentHost !== '' && preg_match('/^([a-z0-9.-]+)(?::(\d{1,5}))?$/i', $rawCurrentHost, $m) === 1) {
            $curHost = strtolower($m[1]);
            $curPort = ! empty($m[2]) ? (int) $m[2] : ($scheme === 'https' ? 443 : 80);
            if ($host === $curHost && $port === $curPort) {
                return ! class_exists(HostProfileLibrary::class) || HostProfileLibrary::isRequestHostAllowed($rawCurrentHost);
            }
        }

        return false;
    }

    /**
     * Resolves a validated same-origin or allowed-host previous URL, falling back to the application root.
     *
     * Prevents CWE-601 Open Redirect, credential/userinfo spoofing, auth/logout traps,
     * and preserves client-side query parameters (such as `?tab=...`) from `Referer`.
     *
     * @param IncomingRequest $request Active HTTP request instance
     *
     * @return string Safe local redirect target URL
     */
    public static function resolveSafePreviousUrl(IncomingRequest $request): string
    {
        $fallback = (function_exists('auth') && auth()->loggedIn()) ? site_url('/dashboard') : site_url('/');
        $referer  = trim((string) $request->getHeaderLine('Referer'));
        $prev     = $referer !== '' ? $referer : trim((string) previous_url());
        if ($prev === '' || str_contains($prev, 'switch-')) {
            return $fallback;
        }

        $targetParts = parse_url($prev);
        $baseParts   = parse_url(site_url('/'));
        if (! is_array($targetParts) || ! is_array($baseParts)) {
            return $fallback;
        }

        if (isset($targetParts['user']) || isset($targetParts['pass'])) {
            return $fallback;
        }

        $scheme = strtolower((string) ($targetParts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return $fallback;
        }

        $targetHost = strtolower((string) ($targetParts['host'] ?? ''));
        $baseHost   = strtolower((string) ($baseParts['host'] ?? ''));
        if ($targetHost === '' || $baseHost === '') {
            return $fallback;
        }

        $targetHasPort = isset($targetParts['port']);
        $targetPort    = (int) ($targetParts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $baseScheme    = strtolower((string) ($baseParts['scheme'] ?? 'http'));
        $basePort      = (int) ($baseParts['port'] ?? ($baseScheme === 'https' ? 443 : 80));
        $matchesBase   = ($targetHost === $baseHost && $targetPort === $basePort);

        $currentRawHost = trim((string) ($request->getServer('HTTP_HOST') ?? ''));
        $currentHost    = '';
        $currentPort    = $scheme === 'https' ? 443 : 80;
        if ($currentRawHost !== '' && preg_match('/^([a-z0-9.-]+)(?::(\d{1,5}))?$/i', $currentRawHost, $hostMatches) === 1) {
            $currentHost = strtolower($hostMatches[1]);
            if (! empty($hostMatches[2])) {
                $currentPort = (int) $hostMatches[2];
            }
        }

        $hostPortForCheck          = $targetHost . ($targetHasPort ? ':' . $targetPort : '');
        $matchesAllowedCurrentHost = $currentHost !== ''
            && $targetHost === $currentHost
            && $targetPort === $currentPort
            && (! class_exists(HostProfileLibrary::class) || HostProfileLibrary::isRequestHostAllowed($hostPortForCheck));

        if (! $matchesBase && ! $matchesAllowedCurrentHost) {
            return $fallback;
        }

        $rawPath  = (string) ($targetParts['path'] ?? '/');
        $basePath = rtrim((string) ($baseParts['path'] ?? ''), '/');
        if ($basePath !== '') {
            if ($rawPath === $basePath) {
                $rawPath = '/';
            } elseif (str_starts_with($rawPath, $basePath . '/')) {
                $rawPath = substr($rawPath, strlen($basePath)) ?: '/';
            } else {
                return $fallback;
            }
        }

        $decodedPath = $rawPath;
        for ($pass = 0; $pass < 3; $pass++) {
            $nextPath = rawurldecode($decodedPath);
            if ($nextPath === $decodedPath) {
                break;
            }
            $decodedPath = $nextPath;
        }
        if (preg_match('/[\x00-\x1f\x7f\\\\]/', $decodedPath)) {
            return $fallback;
        }

        $segments = [];
        foreach (explode('/', $decodedPath) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                return $fallback;
            }
            $segments[] = $part;
        }
        while ($segments !== [] && strtolower($segments[0]) === 'index.php') {
            array_shift($segments);
        }
        $cleanRel = implode('/', $segments);

        if ($cleanRel !== '') {
            if (
                preg_match('#^(?:switch-|login/verify-magic-link(?:/|$)|auth/a/(?:handle|verify)(?:/|$))#i', $cleanRel)
                || preg_match('#(?:^|/)(?:logout|csp-report|save|update|store|delete|remove|restore|purge|active|bulk-delete|bulk-restore|revoke|mark-read|mark-all-read|csrf)(?:/|$)#i', $cleanRel)
            ) {
                return $fallback;
            }

            $isLoggedIn = function_exists('auth') && auth()->loggedIn();
            if ($isLoggedIn && preg_match('#^(?:login|register|forgot-password|magic-link)(?:/|$)#i', $cleanRel)) {
                return $fallback;
            }

            if (preg_match('#^auth/a/show(?:/|$)#i', $cleanRel)) {
                $isPendingAction = function_exists('auth') && auth('session')->getAuthenticator()->isPending();
                if (! $isPendingAction) {
                    return $fallback;
                }
            }
        }

        $query = (string) ($targetParts['query'] ?? '');
        if ($matchesBase) {
            return site_url($cleanRel) . ($query !== '' ? '?' . $query : '');
        }

        $prefix = $basePath !== '' ? $basePath : '';
        if ($cleanRel !== '') {
            $pathPart = $prefix . '/' . $cleanRel;
        } elseif ($prefix !== '') {
            $pathPart = $prefix . '/';
        } else {
            $pathPart = '/';
        }
        $portPart = $targetHasPort ? ':' . $targetPort : '';

        return $scheme . '://' . $targetHost . $portPart . $pathPart . ($query !== '' ? '?' . $query : '');
    }
}
