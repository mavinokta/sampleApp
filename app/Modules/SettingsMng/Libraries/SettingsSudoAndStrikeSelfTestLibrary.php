<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

use CodeIgniter\Commands\Utilities\Routes\FilterCollector;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use Config\Services;
use Modules\SettingsMng\Filters\SudoFilter;
use Modules\SettingsMng\Filters\ThrottleFilter;

/**
 * Behavioral self-test suite for `C9` (`SudoFilter` & declarative route ordering) and
 * `C10` (windowed `CacheInterface::increment()` IP strikes & user-keyed `ThrottleFilter`).
 *
 * Extracted as a dedicated standalone library so `SettingsMngSelfTest` and
 * `SettingsSelfTestHelperLibrary` remain well below the 700-line module file cap.
 */
final class SettingsSudoAndStrikeSelfTestLibrary
{
    /**
     * Core unconditional destructive `POST` routes that must carry `'sudo'` after `'session'` and `'throttle'`.
     *
     * @var list<string>
     */
    private const UNCONDITIONAL_SUDO_POST_URIS = [
        'settings/host-profiles',
        'settings/security-policy',
        'usermng/delete/1',
        'usermng/active/1',
        'usermng/add/save',
        'rolemng/save',
        'rolemng/updateuserpermissions/1',
        'rolemng/remove-group-member',
        'rolemng/revoke-direct-permission',
        'modulemng/uninstall-module/sample',
        'legalmng/delete/1',
    ];

    /**
     * Runs all `C9` and `C10` behavioral assertions without mutating persistent database state.
     *
     * @return array{ok: bool, failures: list<string>}
     */
    public static function verifyAll(): array
    {
        $failures = [];

        self::verifyDeclarativeSudoRoutes($failures);
        self::verifySudoFilterResponses($failures);
        self::verifyWindowedStrikeCounters($failures);
        self::verifyUserKeyedThrottleIsolation($failures);
        self::verifyCspSingleSourceAndDevZeroBuildGate($failures);

        return [
            'ok'       => $failures === [],
            'failures' => $failures,
        ];
    }

    /**
     * Verifies via CI4 `FilterCollector` that all 7 unconditional destructive routes run `'sudo'` after `'session'` and `'throttle'`.
     *
     * @param list<string> $failures Collected failure descriptions
     *
     * @return void
     */
    private static function verifyDeclarativeSudoRoutes(array &$failures): void
    {
        $aliases = config('Filters')->aliases ?? [];
        if (($aliases['sudo'] ?? null) !== SudoFilter::class) {
            $failures[] = '[C9] Config\\Filters::$aliases[\'sudo\'] is not registered to SudoFilter';

            return;
        }

        $collector = new FilterCollector();
        foreach (self::UNCONDITIONAL_SUDO_POST_URIS as $uri) {
            $filters  = $collector->get('POST', $uri);
            $before   = is_array($filters['before'] ?? null) ? array_values($filters['before']) : [];
            $sessIdx  = array_search('session', $before, true);
            $sudoIdx  = array_search('sudo', $before, true);
            $throtIdx = -1;
            foreach ($before as $idx => $entry) {
                if (is_string($entry) && str_starts_with($entry, 'throttle:')) {
                    $throtIdx = $idx;
                }
            }

            if ($sessIdx === false || $sudoIdx === false || $sudoIdx <= $sessIdx || ($throtIdx >= 0 && $sudoIdx <= $throtIdx)) {
                $failures[] = '[C9] POST ' . $uri . ' missing ordered sudo filter (' . implode(' -> ', $before) . ')';
            }
        }
    }

    /**
     * Verifies `SudoFilter::before()` returns `428 SUDO_REQUIRED` + CSRF header for JSON and safe same-origin `302` for HTML.
     *
     * @param list<string> $failures Collected failure descriptions
     *
     * @return void
     */
    private static function verifySudoFilterResponses(array &$failures): void
    {
        $origReq     = service('request');
        $session     = session();
        $prevSudoTs  = $session->get('security_sudo_confirmed_at');
        $prevSudoUid = $session->get('security_sudo_user_id');

        try {
            SudoModeLibrary::revoke();
            $appCfg = config('App');
            $filter = new SudoFilter();

            $jsonReq = new IncomingRequest($appCfg, new SiteURI($appCfg, 'settings/security-policy'), '{}', new UserAgent());
            $jsonReq->setMethod('POST');
            $jsonReq->setHeader('Accept', 'application/json');
            $jsonReq->setHeader('Content-Type', 'application/json');
            Services::injectMock('request', $jsonReq);

            $jsonRes = $filter->before($jsonReq);
            $decoded = ($jsonRes instanceof ResponseInterface)
                ? json_decode((string) $jsonRes->getBody(), true)
                : null;
            if (
                ! ($jsonRes instanceof ResponseInterface)
                || $jsonRes->getStatusCode() !== 428
                || ! $jsonRes->hasHeader(csrf_header())
                || ! is_array($decoded)
                || ($decoded['error_code'] ?? '') !== 'SUDO_REQUIRED'
                || ($decoded['sudoRequired'] ?? false) !== true
            ) {
                $failures[] = '[C9] SudoFilter::before() failed 428 SUDO_REQUIRED JSON + CSRF header contract';
            }

            $htmlReq = new IncomingRequest($appCfg, new SiteURI($appCfg, 'usermng/delete/5'), null, new UserAgent());
            $htmlReq->setMethod('POST');
            $htmlReq->setHeader('Accept', 'text/html');
            $htmlReq->setGlobal('server', ['HTTP_REFERER' => 'https://evil.attacker.example/phish']);
            Services::injectMock('request', $htmlReq);

            $htmlRes  = $filter->before($htmlReq);
            $location = ($htmlRes instanceof RedirectResponse) ? $htmlRes->getHeaderLine('Location') : '';
            if (! ($htmlRes instanceof RedirectResponse) || str_contains($location, 'evil.attacker.example')) {
                $failures[] = '[C9] SudoFilter::before() HTML redirect allowed external Referer: ' . $location;
            }
        } finally {
            $prevSudoTs === null ? $session->remove('security_sudo_confirmed_at') : $session->set('security_sudo_confirmed_at', $prevSudoTs);
            $prevSudoUid === null ? $session->remove('security_sudo_user_id') : $session->set('security_sudo_user_id', $prevSudoUid);
            Services::injectMock('request', $origReq);
            Services::resetSingle('response');
        }
    }

    /**
     * Verifies `C10` minute-bucketed `cache()->increment()` strikes, cross-window carry-over bans, and dual-window cleanup.
     *
     * @param list<string> $failures Collected failure descriptions
     *
     * @return void
     */
    private static function verifyWindowedStrikeCounters(array &$failures): void
    {
        $probeIp = '198.51.100.201';
        $baseTs  = 1800000030;
        $prevTs  = $baseTs - IpStrikeBoxLibrary::STRIKE_WINDOW_SECONDS;
        $hash    = IpStrikeBoxLibrary::subjectKey($probeIp);
        $winId   = intdiv($baseTs, IpStrikeBoxLibrary::STRIKE_WINDOW_SECONDS);
        $curKey  = 'ip_strike_honeypot_' . $hash . '_' . $winId;
        $prevKey = 'ip_strike_honeypot_' . $hash . '_' . ($winId - 1);

        try {
            IpStrikeBoxLibrary::unblockIp($probeIp, $baseTs);
            $threshold = (int) (SecurityPolicyLibrary::getPolicy()['strikeHoneypot'] ?? IpStrikeBoxLibrary::THRESHOLDS['honeypot']);

            if ($threshold >= 2) {
                for ($i = 1; $i < $threshold; $i++) {
                    $bannedPrev = IpStrikeBoxLibrary::recordStrike($probeIp, 'honeypot', '/login', true, $prevTs);
                    if ($bannedPrev) {
                        $failures[] = '[C10] Premature ban in previous strike window';
                    }
                }
                $bannedCarry = IpStrikeBoxLibrary::recordStrike($probeIp, 'honeypot', '/login', true, $baseTs);
                if (! $bannedCarry || IpStrikeBoxLibrary::isBlocked($probeIp) === null) {
                    $failures[] = '[C10] Previous + current window strike sum did not trigger auto-ban';
                }
            } else {
                $bannedSingle = IpStrikeBoxLibrary::recordStrike($probeIp, 'honeypot', '/login', true, $baseTs);
                if (! $bannedSingle) {
                    $failures[] = '[C10] Single-threshold strike did not trigger auto-ban';
                }
            }

            IpStrikeBoxLibrary::unblockIp($probeIp, $baseTs);
            if (cache()->get($curKey) !== null || cache()->get($prevKey) !== null || IpStrikeBoxLibrary::isBlocked($probeIp) !== null) {
                $failures[] = '[C10] unblockIp() left residual current/previous window strike keys';
            }

            // [A1] Sliding-window decay: strikes from previous minute decay near end of current minute (:58)
            $http404Limit = (int) (SecurityPolicyLibrary::getPolicy()['strikeHttp404'] ?? IpStrikeBoxLibrary::THRESHOLDS['http_404']);
            $lateTs       = 1800000058;
            $prevWinTs    = 1799999998;
            IpStrikeBoxLibrary::unblockIp($probeIp, $lateTs);
            $steadyCount = max(2, intdiv($http404Limit, 2) + 1);
            for ($i = 0; $i < $steadyCount; $i++) {
                IpStrikeBoxLibrary::recordStrike($probeIp, 'http_404', '/probe-' . $i, true, $prevWinTs);
            }
            $falseBan = false;
            for ($i = 0; $i < $steadyCount; $i++) {
                if (IpStrikeBoxLibrary::recordStrike($probeIp, 'http_404', '/probe2-' . $i, true, $lateTs)) {
                    $falseBan = true;
                }
            }
            if ($falseBan) {
                $failures[] = '[A1] Sliding-window strike interpolation false-banned steady sub-threshold traffic';
            }
            IpStrikeBoxLibrary::unblockIp($probeIp, $lateTs);
        } finally {
            IpStrikeBoxLibrary::unblockIp($probeIp, $baseTs);
            IpStrikeBoxLibrary::resetRequestFlag();
        }
    }

    /**
     * Verifies `C10` user-ID keyed `ThrottleFilter` isolation across NAT colleagues without breaking guest IP buckets.
     *
     * @param list<string> $failures Collected failure descriptions
     *
     * @return void
     */
    private static function verifyUserKeyedThrottleIsolation(array &$failures): void
    {
        $origReq        = service('request');
        $session        = session();
        $sessionCfg     = (array) (setting('Auth.sessionConfig') ?? config('Auth')->sessionConfig ?? []);
        $authSessionKey = (string) ($sessionCfg['field'] ?? 'user');
        $prevAuthUser   = $session->get($authSessionKey);
        $throttler      = service('throttler');
        $natIp          = '198.51.100.220';
        $ipBucket       = 'throttle_selftest_throttle_' . md5($natIp);
        $userIdA        = 0;

        try {
            if (function_exists('auth')) {
                $firstActive = auth()->getProvider()->where('active', 1)->first();
                $userIdA     = (int) ($firstActive->id ?? 0);
            }

            if ($userIdA <= 0) {
                return;
            }

            $userBucketA = 'throttle_selftest_throttle_u' . $userIdA;
            $throttler->remove($userBucketA);
            $throttler->remove($ipBucket);

            $appCfg = config('App');
            $reqNat = new IncomingRequest($appCfg, new SiteURI($appCfg, 'settings/save'), null, new UserAgent());
            $reqNat->setMethod('POST');
            $reqNat->setGlobal('server', ['REMOTE_ADDR' => $natIp]);
            Services::injectMock('request', $reqNat);

            $session->set($authSessionKey, ['id' => $userIdA]);
            Services::resetSingle('auth');

            $filter = new ThrottleFilter();
            $u1     = $filter->before($reqNat, ['2', '60', 'selftest_throttle']);
            $u2     = $filter->before($reqNat, ['2', '60', 'selftest_throttle']);
            $u3     = $filter->before($reqNat, ['2', '60', 'selftest_throttle']);

            $session->remove($authSessionKey);
            Services::resetSingle('auth');
            $guestBehindSameNat = $filter->before($reqNat, ['2', '60', 'selftest_throttle']);

            if ($u1 !== null || $u2 !== null || ! ($u3 instanceof ResponseInterface) || $u3->getStatusCode() !== 429 || $guestBehindSameNat !== null) {
                $failures[] = '[C10] ThrottleFilter did not isolate authenticated user bucket from shared NAT IP bucket';
            }

            // [A1] Authenticated actor `http_403` never records an IP strike
            $session->set($authSessionKey, ['id' => $userIdA]);
            Services::resetSingle('auth');
            IpStrikeBoxLibrary::unblockIp($natIp);
            $auth403Banned = false;
            for ($s = 0; $s < 20; $s++) {
                if (IpStrikeBoxLibrary::recordStrike($natIp, 'http_403', '/forbidden-probe', true)) {
                    $auth403Banned = true;
                }
            }
            if ($auth403Banned || IpStrikeBoxLibrary::isBlocked($natIp) !== null) {
                $failures[] = '[A1] Authenticated actor http_403 unexpectedly recorded IP strikes';
            }
            $session->remove($authSessionKey);
            Services::resetSingle('auth');

            // [A1] IPv6 /64 rotation shares the same ThrottleFilter guest bucket
            $v6IpA    = '2001:db8:abcd:12::1';
            $v6IpB    = '2001:db8:abcd:12::ffff';
            $v6Bucket = 'throttle_selftest_throttle_' . IpStrikeBoxLibrary::subjectKey($v6IpA);
            $throttler->remove($v6Bucket);
            $reqV6A = new IncomingRequest($appCfg, new SiteURI($appCfg, 'login'), null, new UserAgent());
            $reqV6A->setMethod('POST');
            $reqV6A->setGlobal('server', ['REMOTE_ADDR' => $v6IpA]);
            $reqV6B = new IncomingRequest($appCfg, new SiteURI($appCfg, 'login'), null, new UserAgent());
            $reqV6B->setMethod('POST');
            $reqV6B->setGlobal('server', ['REMOTE_ADDR' => $v6IpB]);
            $v6First  = $filter->before($reqV6A, ['1', '60', 'selftest_throttle']);
            $v6Second = $filter->before($reqV6B, ['1', '60', 'selftest_throttle']);
            $throttler->remove($v6Bucket);
            if ($v6First !== null || ! ($v6Second instanceof ResponseInterface) || $v6Second->getStatusCode() !== 429) {
                $failures[] = '[A1] ThrottleFilter failed to share IPv6 /64 prefix bucket across rotated interface IDs';
            }

            // [C1] RequestContext::syncLightweightLocale() honors configured `Site.defaultLanguage`
            $origDefLang = setting('Site.defaultLanguage');
            try {
                service('settings')->set('Site.defaultLanguage', 'de');
                $reqDe      = new IncomingRequest($appCfg, new SiteURI($appCfg, 'missing-404-page'), null, new UserAgent());
                $resolvedDe = \Modules\SettingsMng\Services\RequestContext::current()->syncLightweightLocale($reqDe);
                if ($resolvedDe !== 'de') {
                    $failures[] = '[C1] syncLightweightLocale() ignored Site.defaultLanguage=de (got ' . $resolvedDe . ')';
                }
            } finally {
                if ($origDefLang === null) {
                    service('settings')->forget('Site.defaultLanguage');
                } else {
                    service('settings')->set('Site.defaultLanguage', $origDefLang);
                }
                \Modules\SettingsMng\Services\RequestContext::current()->syncLocale($origReq);
            }

            $throttler->remove($userBucketA);
            $throttler->remove($ipBucket);
        } finally {
            $throttler->remove($ipBucket);
            if ($userIdA > 0) {
                $throttler->remove('throttle_selftest_throttle_u' . $userIdA);
            }
            $prevAuthUser !== null ? $session->set($authSessionKey, $prevAuthUser) : $session->remove($authSessionKey);
            Services::resetSingle('auth');
            Services::injectMock('request', $origReq);
            Services::resetSingle('response');
        }
    }

    /**
     * Verifies `A3a` single-source CSP parity, zero `cdn.jsdelivr.net` in production even without Vite manifest,
     * and runtime `cdn.jsdelivr.net` fallback injection strictly in non-production zero-build mode.
     *
     * @param list<string> $failures Collected failure descriptions
     *
     * @return void
     */
    private static function verifyCspSingleSourceAndDevZeroBuildGate(array &$failures): void
    {
        if (\Modules\SettingsMng\Config\Registrar::ContentSecurityPolicy() !== CspPolicyLibrary::REGISTRAR_DIRECTIVES) {
            $failures[] = '[A3a] Registrar::ContentSecurityPolicy() diverged from CspPolicyLibrary::REGISTRAR_DIRECTIVES';
        }
        if (
            CspPolicyLibrary::shouldAllowDevZeroBuildCdn(false, 'production') !== false
            || CspPolicyLibrary::shouldAllowDevZeroBuildCdn(true, 'development') !== false
            || CspPolicyLibrary::shouldAllowDevZeroBuildCdn(false, 'development') !== true
        ) {
            $failures[] = '[A3a] CspPolicyLibrary::shouldAllowDevZeroBuildCdn matrix failed';
        }

        try {
            Services::resetSingle('csp');
            $prodResp = Services::response(null, false);
            CspPolicyLibrary::configureNativeCsp($prodResp->getCSP(), false, 'production');
            $prodResp->getCSP()->finalize($prodResp);
            $prodHeader = $prodResp->getHeaderLine('Content-Security-Policy') . $prodResp->getHeaderLine('Content-Security-Policy-Report-Only');

            Services::resetSingle('csp');
            $devResp = Services::response(null, false);
            CspPolicyLibrary::configureNativeCsp($devResp->getCSP(), false, 'development');
            $devResp->getCSP()->finalize($devResp);
            $devHeader = $devResp->getHeaderLine('Content-Security-Policy') . $devResp->getHeaderLine('Content-Security-Policy-Report-Only');

            if (str_contains($prodHeader, 'cdn.jsdelivr.net') || ! str_contains($devHeader, 'cdn.jsdelivr.net')) {
                $failures[] = '[A3a] Finalized CSP header leaked jsdelivr in prod or missed dev zero-build fallback';
            }
        } finally {
            Services::resetSingle('csp');
            Services::resetSingle('response');
        }
    }
}
