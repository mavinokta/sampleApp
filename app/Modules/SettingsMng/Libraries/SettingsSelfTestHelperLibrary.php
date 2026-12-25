<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

use CodeIgniter\Events\Events;
use Modules\ModuleMng\Libraries\ModuleManager;

/**
 * Modular self-test verification helpers for the SettingsMng module.
 *
 * Encapsulates route-ownership scanning, recursive TR/EN language key-order checks,
 * static file hygiene scans, and regression assertions for `[S-01]`..`[S-18]` so
 * `SettingsMngSelfTest` stays concise and well below the 700-line readability cap.
 */
final class SettingsSelfTestHelperLibrary
{
    /**
     * Scans every registered GET/POST/PUT/PATCH/DELETE module route and verifies
     * dynamic longest-prefix ownership resolution without hardcoded module names.
     *
     * @return array{scanned: int, bad: list<string>}
     */
    public static function auditRouteOwnership(): array
    {
        $folderToKey = [];
        foreach (ModuleManager::getAllDiscoveredModules() as $mk => $md) {
            $folderToKey[strtolower((string) ($md['folder'] ?? $mk))] = (string) $mk;
        }

        $routeColl     = service('routes');
        $ownershipBad  = [];
        $routesScanned = 0;

        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $verb) {
            foreach ($routeColl->getRoutes($verb) as $routeKey => $handler) {
                $routesScanned++;
                if (! is_string($handler) || preg_match('/Modules\\\\([^\\\\]+)\\\\/i', $handler, $hm) !== 1) {
                    continue;
                }
                $ownerKey  = $folderToKey[strtolower($hm[1])] ?? '';
                $cleanKey  = HostProfileLibrary::normalizeRoutePath((string) $routeKey);
                $firstPart = (string) explode('/', $cleanKey, 2)[0];
                if (in_array($firstPart, HostProfileLibrary::ALWAYS_ALLOWED_PREFIXES, true)) {
                    continue;
                }
                if (HostProfileLibrary::resolveModuleKeyForRoute($cleanKey) !== $ownerKey) {
                    $ownershipBad[] = $verb . ' ' . $routeKey;
                }
            }
        }

        return [
            'scanned' => $routesScanned,
            'bad'     => $ownershipBad,
        ];
    }

    /**
     * Audits TR and EN Settings language files for exact recursive key and order parity,
     * ensuring dead legacy keys (`admin_access`, `admin_settings`) remain absent.
     *
     * @param string $trPath Absolute path to `Language/tr/Settings.php`
     * @param string $enPath Absolute path to `Language/en/Settings.php`
     *
     * @return array{ok: bool, count: int, trOnly: list<string>, enOnly: list<string>, orderMismatch: bool, hasDeadKeys: bool}
     */
    public static function auditLanguageKeyOrder(string $trPath, string $enPath): array
    {
        $trLang        = require $trPath;
        $enLang        = require $enPath;
        $trFlat        = self::flattenKeys(is_array($trLang) ? $trLang : []);
        $enFlat        = self::flattenKeys(is_array($enLang) ? $enLang : []);
        $trOnly        = array_values(array_diff($trFlat, $enFlat));
        $enOnly        = array_values(array_diff($enFlat, $trFlat));
        $orderMismatch = $trFlat !== $enFlat;
        $hasDeadKeys   = isset($trLang['registrar']['admin_access'], $trLang['registrar']['admin_settings'])
            || isset($enLang['registrar']['admin_access'], $enLang['registrar']['admin_settings']);

        return [
            'ok'            => $trOnly === [] && $enOnly === [] && ! $orderMismatch && ! $hasDeadKeys,
            'count'         => count($trFlat),
            'trOnly'        => $trOnly,
            'enOnly'        => $enOnly,
            'orderMismatch' => $orderMismatch,
            'hasDeadKeys'   => $hasDeadKeys,
        ];
    }

    /**
     * Scans all PHP, Vue, and JS files inside SettingsMng for line/byte budgets,
     * LF line endings, forbidden inline CSS / text-selection blockers, zero `Views/settings/partials/`,
     * zero `config()`/`service()`/`location.reload()` in views, and zero optional-module hardcoding.
     *
     * @param string $root Absolute path to `app/Modules/SettingsMng`
     *
     * @return array{scanned: int, badFiles: list<string>, hasPartialsDir: bool, viewsViolations: list<string>, couplingViolations: list<string>}
     */
    public static function auditModuleFileHygiene(string $root): array
    {
        $iterator           = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $scanned            = 0;
        $badFiles           = [];
        $viewsViolations    = [];
        $couplingViolations = [];
        $disallowedToken    = 'select-' . 'none';
        $styleTagToken      = '<' . 'style';
        $legacyCouplingRe   = '/' . 'far' . 'ma|\\b' . 'med' . 'lax\\b|[\'"]' . 'rx' . '[\'"]/i';

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $ext = strtolower($file->getExtension());
            if (! in_array($ext, ['php', 'vue', 'js'], true)) {
                continue;
            }
            $scanned++;
            $path     = $file->getPathname();
            $rel      = str_replace('\\', '/', str_replace($root . DIRECTORY_SEPARATOR, '', $path));
            $contents = (string) file_get_contents($path);
            $lines    = substr_count($contents, "\n") + 1;
            $bytes    = strlen($contents);

            if ($lines >= 700 || $bytes >= 40000 || str_contains($contents, "\r\n")) {
                $badFiles[] = "{$rel} ({$lines}L / {$bytes}B)";
            }

            $isSelfHelper  = $rel === 'Libraries/SettingsSelfTestHelperLibrary.php';
            $isCommandFile = str_starts_with($rel, 'Commands/');
            if (! $isCommandFile && ! $isSelfHelper && in_array($ext, ['php', 'vue'], true)) {
                $hasCssViolation = str_contains($contents, $disallowedToken)
                    || preg_match('/\sstyle\s*=\s*["\']/i', $contents) === 1
                    || str_contains($contents, $styleTagToken);
                if ($hasCssViolation) {
                    $badFiles[] = "{$rel} (css/select-none)";
                }
            }

            if (str_starts_with($rel, 'Views/') && $ext === 'php') {
                if (preg_match('/\b(?:config|service)\s*\(|location\.reload\s*\(/i', $contents) === 1) {
                    $viewsViolations[] = $rel;
                }
            }

            if (! $isSelfHelper && preg_match($legacyCouplingRe, $contents) === 1) {
                $couplingViolations[] = $rel;
            }
            if ((str_starts_with($rel, 'Filters/') || $rel === 'Libraries/HostProfileLibrary.php')
                && preg_match('/[\'"](?:auditmng|taskqueuemng|support\/contact)[\'"]/i', $contents) === 1
            ) {
                $couplingViolations[] = $rel . ' (hardcoded optional module)';
            }
        }

        return [
            'scanned'            => $scanned,
            'badFiles'           => $badFiles,
            'hasPartialsDir'     => is_dir($root . '/Views/settings/partials'),
            'viewsViolations'    => $viewsViolations,
            'couplingViolations' => $couplingViolations,
        ];
    }

    /**
     * Verifies behavioral and security regressions (`[S-01]`..`[S-18]`) without modifying persistent config:
     * route filter order, percent/subdir route normalization, `csp.connect_sources` decoupling,
     * preserved IP bans & IMAP UID across cache wipes, masked `chatId` guard, and `securityPolicyHash`.
     *
     * @param string $root Absolute path to `app/Modules/SettingsMng`
     *
     * @return array{ok: bool, failures: list<string>}
     */
    public static function verifyBehavioralRegressions(string $root): array
    {
        $failures = [];

        $routesSrc = (string) file_get_contents($root . '/Config/Routes.php');
        $permPos   = strpos($routesSrc, "'custom_permission:settings.*'");
        $sessPos   = strpos($routesSrc, "'session'", $permPos !== false ? $permPos : 0);
        if (
            ! str_contains($routesSrc, "'filter' => ['csrf']")
            || ! str_contains($routesSrc, "'throttle:60,60,maintenance_read'")
            || $permPos === false
            || $sessPos === false
        ) {
            $failures[] = 'Routes filter ordering or maintenance throttle check failed';
        }

        $decodedRoute = HostProfileLibrary::normalizeRoutePath('/index.php/index.php/%61%64%6d%69%6e');
        if ($decodedRoute !== 'admin') {
            $failures[] = 'HostProfileLibrary::normalizeRoutePath failed percent/double-index decode: ' . $decodedRoute;
        }

        $expectedHttpOrigin = ENVIRONMENT === 'production' ? '' : 'http://insecure.example.com';
        if (
            CspPolicyLibrary::normalizeConnectOrigin('https://signal.example.com:8443/socket') !== 'https://signal.example.com:8443'
            || CspPolicyLibrary::normalizeConnectOrigin('http://insecure.example.com/path') !== $expectedHttpOrigin
            || CspPolicyLibrary::normalizeConnectOrigin('javascript:alert(1)') !== ''
        ) {
            $failures[] = 'CspPolicyLibrary::normalizeConnectOrigin failed validation';
        }

        $cliIo = new \CodeIgniter\Test\Mock\MockInputOutput();
        \CodeIgniter\CLI\CLI::setInputOutput($cliIo);
        try {
            $dryRunCmdOut = (string) command('settings:check-support-mail --dry-run') . $cliIo->getOutput();
        } finally {
            \CodeIgniter\CLI\CLI::resetInputOutput();
        }
        if (! str_contains($dryRunCmdOut, '(dry-run)')) {
            $failures[] = 'SettingsCheckSupportMailCommand ignored --dry-run when invoked via command()';
        }

        $cspListener = static function (\ArrayObject $payload): void {
            $sources   = (array) ($payload['sources'] ?? []);
            $sources[] = 'https://selftest-rtc.example.com:9443/ws';
            $payload['sources'] = $sources;
        };
        Events::on('csp.connect_sources', $cspListener);
        $cspWithHook = CspPolicyLibrary::buildPolicyValue();
        Events::removeListener('csp.connect_sources', $cspListener);
        if (! str_contains($cspWithHook, 'https://selftest-rtc.example.com:9443')) {
            $failures[] = 'csp.connect_sources CI4 Event hook was not honored in CSP policy';
        }

        $policyA = SecurityPolicyLibrary::getPolicy();
        $policyB = array_reverse($policyA, true);
        $hashA   = SettingsStateLibrary::computeSecurityPolicyHash($policyA);
        $hashB   = SettingsStateLibrary::computeSecurityPolicyHash($policyB);
        $mutated = $policyA;
        $mutated['sudoTtlMinutes'] = ((int) ($mutated['sudoTtlMinutes'] ?? 15)) === 15 ? 20 : 15;
        $hashC   = SettingsStateLibrary::computeSecurityPolicyHash($mutated);
        if ($hashA === '' || $hashA !== $hashB || $hashA === $hashC) {
            $failures[] = 'SettingsStateLibrary::computeSecurityPolicyHash determinism failed';
        }

        if (TelegramAlertLibrary::maskIdentifier('123456789') !== '12***9') {
            $failures[] = 'TelegramAlertLibrary::maskIdentifier unexpected output';
        }

        $ctrlSrc  = (string) file_get_contents($root . '/Controllers/SettingsController.php');
        $tgLibSrc = (string) file_get_contents($root . '/Libraries/TelegramAlertLibrary.php');
        if (
            str_contains($ctrlSrc, 'redirect()->back()')
            || ! str_contains($ctrlSrc, 'SudoModeLibrary::requiredPayload()')
            || ! str_contains($ctrlSrc, 'expected_policy_hash')
            || ! str_contains($tgLibSrc, "str_contains(\$chatId, '***')")
        ) {
            $failures[] = 'Controller/Library contracts (SUDO_REQUIRED, expected_policy_hash, masked chatId, safe tab redirect) failed';
        }

        self::verifyProxyAndIpv6StrikeKeys($failures);
        self::verifyAuthSecuritySudoGate($failures);
        self::verifyCachePreservationRoundTrips($failures);
        self::verifyRequestContextAndDecoupling($failures);

        return [
            'ok'       => $failures === [],
            'failures' => $failures,
        ];
    }

    /**
     * Verifies `[A1]` trusted proxy parsing (`HostRegistrarCacheLibrary::resolveTrustedProxyIps()`), IPv6 `/64` and
     * IPv4-mapped strike subject keys, and that a ban on one IPv6 interface ID covers its whole `/64`.
     *
     * @param list<string> $failures Collected failure messages (by reference)
     *
     * @return void
     */
    private static function verifyProxyAndIpv6StrikeKeys(array &$failures): void
    {
        $parsed   = HostRegistrarCacheLibrary::resolveTrustedProxyIps(
            '10.0.0.0/8, 0.0.0.0/0, bogus, 2001:db8::/12, 2001:db8::/48, 192.168.1.10, 10.1.1.1/x',
            'X-Real-IP'
        );
        $expected = [
            '10.0.0.0/8'    => 'X-Real-IP',
            '2001:db8::/48' => 'X-Real-IP',
            '192.168.1.10'  => 'X-Real-IP',
        ];
        $badHdr   = HostRegistrarCacheLibrary::resolveTrustedProxyIps('10.0.0.1', "X-Bad\r\nInjected");
        $appProxy = config('App')->proxyIPs;
        if ($parsed !== $expected || $badHdr !== ['10.0.0.1' => 'X-Forwarded-For'] || ! is_array($appProxy) || is_int(array_key_first($appProxy) ?? '')) {
            $failures[] = '[A1] HostRegistrarCacheLibrary::resolveTrustedProxyIps rejected/accepted unexpected entries';
        }

        $sameNet  = IpStrikeBoxLibrary::subjectKey('2001:db8:1:2::1') === IpStrikeBoxLibrary::subjectKey('2001:db8:1:2:ffff:ffff:ffff:ffff');
        $otherNet = IpStrikeBoxLibrary::subjectKey('2001:db8:1:2::1') !== IpStrikeBoxLibrary::subjectKey('2001:db8:1:3::1');
        $mapped   = IpStrikeBoxLibrary::subjectKey('::ffff:203.0.113.5') === IpStrikeBoxLibrary::subjectKey('203.0.113.5');
        $v4Split  = IpStrikeBoxLibrary::subjectKey('203.0.113.5') !== IpStrikeBoxLibrary::subjectKey('203.0.113.6');
        if (! $sameNet || ! $otherNet || ! $mapped || ! $v4Split) {
            $failures[] = '[A1] IpStrikeBoxLibrary::subjectKey IPv6 /64 or IPv4-mapped keying failed';
        }

        $probeIp = '2001:db8:77:1::10';
        try {
            IpStrikeBoxLibrary::unblockIp($probeIp);
            IpStrikeBoxLibrary::banIp($probeIp, 'selftest_v6', 1, '/selftest', 120);
            if (IpStrikeBoxLibrary::isBlocked('2001:db8:77:1:abcd::99') === null || IpStrikeBoxLibrary::isBlocked('2001:db8:77:2::10') !== null) {
                $failures[] = '[A1] IPv6 ban did not cover the /64 prefix or leaked into a neighbour /64';
            }
        } finally {
            IpStrikeBoxLibrary::unblockIp($probeIp);
        }
    }

    /**
     * Verifies `[A6]` auth-security toggle gating: flag diff detection, non-superadmin `403 FORBIDDEN`,
     * unconfirmed superadmin `428 SUDO_REQUIRED`, and unchanged flags passing through untouched.
     *
     * @param list<string> $failures Collected failure messages (by reference)
     *
     * @return void
     */
    private static function verifyAuthSecuritySudoGate(array &$failures): void
    {
        $current = ['force2FA' => false, 'allowRegistration' => true, 'allowGoogleLogin' => true];
        $diffOk  = SudoModeLibrary::changedAuthSecurityFlags(['force2FA' => '0', 'allowRegistration' => 'on', 'allowGoogleLogin' => true], $current) === []
            && SudoModeLibrary::changedAuthSecurityFlags(['force2FA' => '1', 'allowRegistration' => '1'], $current) === ['force2FA', 'allowGoogleLogin']
            && SudoModeLibrary::resolveInlinePassword(['sudoPassword' => 'x']) === 'x'
            && SudoModeLibrary::resolveInlinePassword(['sudo_password' => ['x']]) === null
            && (SudoModeLibrary::requiredPayload()['error_code'] ?? '') === 'SUDO_REQUIRED';
        if (! $diffOk) {
            $failures[] = '[A6] SudoModeLibrary auth-security flag diff / payload helpers failed';
        }

        $origReq = service('request');
        try {
            $mockReq = \Config\Services::incomingrequest(null, false);
            \Config\Services::injectMock('request', $mockReq);
            \Config\Services::resetSingle('security');
            $ctrl = new \Modules\SettingsMng\Controllers\SettingsController();
            $ctrl->initController($mockReq, service('response'), service('logger'));
            $guard    = (new \ReflectionMethod($ctrl, 'guardAuthSecurityChanges'))->getClosure($ctrl);
            $weakened = ['force2FA' => false, 'allowRegistration' => true, 'allowGoogleLogin' => true];
            $strict   = ['force2FA' => true, 'allowRegistration' => true, 'allowGoogleLogin' => true];
            $nobody   = new \CodeIgniter\Shield\Entities\User(['id' => 999999991]);
            $resSame  = $guard($nobody, $strict, $strict, [], null);
            $resDeny  = $guard($nobody, $weakened, $strict, [], null);
            $denyCode = $resDeny?->getStatusCode();
            $superId  = (int) (db_connect()->table(config('Auth')->tables['groups_users'] ?? 'shield_auth_groups_users')
                ->select('user_id')->where('group', 'superadmin')->get(1)->getRow()->user_id ?? 0);
            $superUsr = $superId > 0 ? auth()->getProvider()->findById($superId) : null;
            $resSudo  = $superUsr !== null ? $guard($superUsr, $weakened, $strict, [], null) : null;
            $sudoOk   = $superUsr === null || ($resSudo !== null && $resSudo->getStatusCode() === 428);
            if ($resSame !== null || $denyCode !== 403 || ! $sudoOk) {
                $failures[] = '[A6] SettingsController::guardAuthSecurityChanges did not enforce superadmin + Sudo Mode (same='
                    . ($resSame === null ? 'null' : (string) $resSame->getStatusCode()) . ', deny='
                    . (string) ($denyCode ?? 'null') . ', sudo='
                    . ($resSudo === null ? 'null' : (string) $resSudo->getStatusCode()) . ')';
            }
        } catch (\Throwable $e) {
            $failures[] = '[A6] Auth-security Sudo gate threw: ' . $e->getMessage();
        } finally {
            \Config\Services::injectMock('request', $origReq);
            \Config\Services::resetSingle('security');
        }
    }

    /**
     * Exercises `IpStrikeBoxLibrary::restorePreservedBans()` and `SupportImapReaderLibrary::restoreLastSeenUid()`
     * inside clean restore/cleanup `finally` guards.
     *
     * @param list<string> $failures Collected failure messages (by reference)
     *
     * @return void
     */
    private static function verifyCachePreservationRoundTrips(array &$failures): void
    {
        $testBanIp = '203.0.113.77';
        $origBans  = IpStrikeBoxLibrary::getBlockedIps();
        try {
            IpStrikeBoxLibrary::unblockIp($testBanIp);
            IpStrikeBoxLibrary::restorePreservedBans([[
                'ip'         => $testBanIp,
                'reason'     => 'selftest_probe',
                'strikes'    => 2,
                'last_path'  => 'selftest',
                'banned_at'  => date('Y-m-d H:i:s'),
                'expires_at' => date('Y-m-d H:i:s', time() + 300),
                'expires_ts' => time() + 300,
            ]]);
            $restored = IpStrikeBoxLibrary::isBlocked($testBanIp);
            if (! is_array($restored) || ($restored['reason'] ?? '') !== 'selftest_probe') {
                $failures[] = 'IpStrikeBoxLibrary::restorePreservedBans round-trip failed';
            }
        } finally {
            IpStrikeBoxLibrary::unblockIp($testBanIp);
            if ($origBans !== []) {
                IpStrikeBoxLibrary::restorePreservedBans($origBans);
            }
        }

        $syntheticKey = SupportImapReaderLibrary::buildLastUidCacheKey('selftest@example.com', 'mail.example.com', 'INBOX');
        if ($syntheticKey === '' || ! str_starts_with($syntheticKey, 'tg_imap_last_uid_')) {
            $failures[] = 'SupportImapReaderLibrary::buildLastUidCacheKey failed';

            return;
        }

        $origUidSnap        = SupportImapReaderLibrary::snapshotLastSeenUid();
        $syntheticSetKey    = SupportImapReaderLibrary::buildLastUidSettingKey('selftest@example.com', 'mail.example.com', 'INBOX');
        try {
            SupportImapReaderLibrary::restoreLastSeenUid(['key' => $syntheticKey, 'uid' => 42]);
            $cachedVal = cache()->get($syntheticKey);
            if ((int) $cachedVal !== 42) {
                $failures[] = 'SupportImapReaderLibrary::restoreLastSeenUid failed cache round-trip';
            }

            SupportImapReaderLibrary::saveLastSeenUid(77, 'selftest@example.com', 'mail.example.com', 'INBOX');
            cache()->delete($syntheticKey);
            $persistedVal = SupportImapReaderLibrary::getLastSeenUid('selftest@example.com', 'mail.example.com', 'INBOX');
            if ($persistedVal !== 77) {
                $failures[] = 'SupportImapReaderLibrary::getLastSeenUid did not survive cache wipe via persistent Settings';
            }
        } finally {
            try {
                cache()->delete($syntheticKey);
                if ($syntheticSetKey !== '') {
                    service('settings')->forget($syntheticSetKey);
                }
            } catch (\Throwable $e) {
                // Non-fatal cleanup guard
            }
            if ($origUidSnap !== null) {
                SupportImapReaderLibrary::restoreLastSeenUid($origUidSnap);
            }
        }

        // Verify duplicate banIp() on an already-banned IP does not re-emit security.ip_banned
        $burstIp       = '203.0.113.78';
        $banEventCount = 0;
        $banListener   = static function (mixed $payload) use ($burstIp, &$banEventCount): void {
            if (is_array($payload) && ($payload['ip'] ?? '') === $burstIp) {
                $banEventCount++;
            }
        };
        Events::on('security.ip_banned', $banListener);
        try {
            IpStrikeBoxLibrary::unblockIp($burstIp);
            IpStrikeBoxLibrary::banIp($burstIp, 'http_404', 15, '/probe1', 300);
            IpStrikeBoxLibrary::banIp($burstIp, 'http_404', 16, '/probe2', 300);
            if ($banEventCount !== 1) {
                $failures[] = 'IpStrikeBoxLibrary::banIp emitted duplicate security.ip_banned events (' . $banEventCount . ')';
            }
        } finally {
            Events::removeListener('security.ip_banned', $banListener);
            IpStrikeBoxLibrary::unblockIp($burstIp);
        }

        $tgSrc = (string) file_get_contents(APPPATH . 'Modules/SettingsMng/Libraries/TelegramAlertLibrary.php');
        $claimPos = strpos($tgSrc, '$cooldownClaimed = cache()->save(');
        $postPos  = strpos($tgSrc, 'self::postTelegramMessage($token');
        if ($claimPos === false || $postPos === false || $claimPos > $postPos) {
            $failures[] = 'TelegramAlertLibrary::dispatch must claim cooldown cache before outbound HTTP post';
        }

        // Verify A11/A12/A13 hardening: empty Host rejection, tokenRandomize, pre_system reset & CsrfProtectionFilter 403 signal
        if (HostProfileLibrary::isRequestHostAllowed('') !== false) {
            $failures[] = 'HostProfileLibrary::isRequestHostAllowed must reject empty Host header';
        }
        if (! (bool) (config('Security')->tokenRandomize ?? false)) {
            $failures[] = 'Config\\Security::$tokenRandomize must be true via SettingsMng Registrar';
        }
        IpStrikeBoxLibrary::suppressStrikeForRequest();
        Events::trigger('pre_system');
        if (IpStrikeBoxLibrary::hasRecordedStrikeForRequest()) {
            $failures[] = 'pre_system listener did not reset IpStrikeBoxLibrary request flag for Worker Mode';
        }

        $origReq = service('request');
        try {
            $badCsrfReq = \Config\Services::incomingrequest(null, false);
            $badCsrfReq->setMethod('POST');
            $badCsrfReq->setHeader('X-Requested-With', 'XMLHttpRequest');
            $badCsrfReq->setHeader('Accept', 'application/json');
            \Config\Services::injectMock('request', $badCsrfReq);
            \Config\Services::resetSingle('security');
            $badCsrfReq->setHeader(csrf_header(), 'invalid-csrf-token-selftest');

            $h1 = (string) csrf_hash();
            $h2 = (string) csrf_hash();
            if (strlen($h1) !== 64 || $h1 === $h2) {
                $failures[] = 'CSRF tokenRandomize did not produce distinct 64-hex masked tokens';
            }

            $csrfFilter = new \Modules\SettingsMng\Filters\CsrfProtectionFilter();
            $csrfRes    = $csrfFilter->before($badCsrfReq);
            $csrfJson   = $csrfRes !== null ? json_decode((string) $csrfRes->getBody(), true) : null;
            if (
                $csrfRes === null
                || $csrfRes->getStatusCode() !== 403
                || $csrfRes->getHeaderLine('X-CSRF-Rejected') !== '1'
                || ($csrfJson['error_code'] ?? '') !== 'CSRF_MISMATCH'
                || empty($csrfJson['csrfRejected'])
            ) {
                $failures[] = 'CsrfProtectionFilter must emit 403 + X-CSRF-Rejected: 1 + CSRF_MISMATCH on AJAX CSRF failure';
            }
        } finally {
            \Config\Services::injectMock('request', $origReq);
            \Config\Services::resetSingle('security');
            \Config\Services::resetSingle('response');
        }

        // Verify B7 hardening: forged ci_session cookie cannot pass FileHandler existence guard
        $ipGuardSrc = (string) file_get_contents(APPPATH . 'Modules/SettingsMng/Filters/IpGuardFilter.php');
        if (! str_contains($ipGuardSrc, '$ctx->hasSessionCookie($request)') || ! str_contains($ipGuardSrc, '&& $this->isRecoveryPath($path)')) {
            $failures[] = 'IpGuardFilter::before must check session cookie & recovery path before superadmin session';
        }
        $origReqB7 = service('request');
        try {
            $forgedReq  = \Config\Services::incomingrequest(null, false);
            $cookieName = (string) (config('Session')->cookieName ?: 'ci_session');
            $forgedReq->setGlobal('cookie', [$cookieName => 'not-a-valid-hex-session-id-999']);
            \Config\Services::injectMock('request', $forgedReq);
            if (IpStrikeBoxLibrary::isCurrentActorExemptSuperadmin() !== false) {
                $failures[] = 'IpStrikeBoxLibrary::isCurrentActorExemptSuperadmin must reject forged session cookie';
            }
        } finally {
            \Config\Services::injectMock('request', $origReqB7);
        }
    }

    /**
     * Verifies Paket P2 (`DEBT-14` `RequestContext` + `DEBT-13` manifest decoupling):
     * service discovery, `spl_object_id` multi-request isolation, RFC-7231 `Negotiate` `wantsJson`,
     * `Cookie::$prefix` locale lookup, and core-only `HostProfileLibrary::ADMIN_MODULE_KEYS`.
     *
     * @param list<string> $failures Mutable failure collector
     *
     * @return void
     */
    private static function verifyRequestContextAndDecoupling(array &$failures): void
    {
        $ctx = service('requestcontext');
        if (! ($ctx instanceof \Modules\SettingsMng\Services\RequestContext)) {
            $failures[] = 'service(requestcontext) did not resolve Modules\SettingsMng\Services\RequestContext';

            return;
        }

        $appCfg  = config('App');
        $ua      = new \CodeIgniter\HTTP\UserAgent();
        $reqHtml = new \CodeIgniter\HTTP\IncomingRequest($appCfg, new \CodeIgniter\HTTP\URI('https://example.com/dashboard'), null, $ua);
        $reqHtml->setHeader('Accept', 'text/html,application/xhtml+xml,*/*;q=0.8');

        $reqQ0 = new \CodeIgniter\HTTP\IncomingRequest($appCfg, new \CodeIgniter\HTTP\URI('https://example.com/dashboard'), null, $ua);
        $reqQ0->setHeader('Accept', 'application/json;q=0');

        $reqAxios = new \CodeIgniter\HTTP\IncomingRequest($appCfg, new \CodeIgniter\HTTP\URI('https://example.com/dashboard'), null, $ua);
        $reqAxios->setHeader('Accept', 'application/json, text/plain, */*');

        $reqApi = new \CodeIgniter\HTTP\IncomingRequest($appCfg, new \CodeIgniter\HTTP\URI('https://example.com/menumng/api'), null, $ua);
        $reqApi->setHeader('Accept', 'text/html');

        $reqJsonBody = new \CodeIgniter\HTTP\IncomingRequest($appCfg, new \CodeIgniter\HTTP\URI('https://example.com/settings/save'), null, $ua);
        $reqJsonBody->setHeader('Content-Type', 'application/json');

        if (
            $ctx->normalizedPath($reqHtml) !== 'dashboard'
            || $ctx->wantsJson($reqHtml) !== false
            || $ctx->wantsJson($reqQ0) !== false
            || $ctx->wantsJson($reqAxios) !== true
            || $ctx->wantsJson($reqApi) !== true
            || $ctx->wantsJson($reqJsonBody) !== true
        ) {
            $failures[] = 'RequestContext::wantsJson or multi-request spl_object_id isolation failed';
        }

        $cookieCfg  = config('Cookie');
        $origPrefix = $cookieCfg->prefix;
        try {
            $cookieCfg->prefix = 'ci4p2_';
            $reqPrefixed       = new \CodeIgniter\HTTP\IncomingRequest($appCfg, new \CodeIgniter\HTTP\URI('https://example.com/'), null, $ua);
            $reqPrefixed->setGlobal('cookie', ['ci4p2_language' => 'en']);
            if ($ctx->resolveLocale($reqPrefixed, 'de') !== 'de') {
                $failures[] = 'RequestContext::resolveLocale explicit override failed';
            }
            if (session_status() !== PHP_SESSION_ACTIVE && $ctx->resolveLocale($reqPrefixed) !== 'en') {
                $failures[] = 'RequestContext::resolveLocale did not honor Cookie::$prefix';
            }
        } finally {
            $cookieCfg->prefix = $origPrefix;
        }

        if (
            in_array('auditmng', HostProfileLibrary::ADMIN_MODULE_KEYS, true)
            || in_array('taskqueuemng', HostProfileLibrary::ADMIN_MODULE_KEYS, true)
        ) {
            $failures[] = 'HostProfileLibrary::ADMIN_MODULE_KEYS must not hardcode optional modules';
        }
        if (is_dir(APPPATH . 'Modules/AuditMng') && ! HostProfileLibrary::isAdminScopedModule('auditmng')) {
            $failures[] = 'HostProfileLibrary::isAdminScopedModule did not honor AuditMng hostAdminScoped manifest flag';
        }

        // Verify B6 hardening: flushAllSystemCaches(false) clears app caches without wiping throttler/OTP security counters
        $stateSrc    = (string) file_get_contents(APPPATH . 'Modules/SettingsMng/Libraries/SettingsStateLibrary.php');
        $thrKey      = 'throttler_selftest_b6_probe';
        $otpKey      = 'email_verify_attempts_999999999';
        $appSetKey   = 'settings_selftest_b6_probe';
        $appMenuKey  = 'menumng_selftest_b6_probe';
        try {
            cache()->save($thrKey, 5, 120);
            cache()->save($otpKey, 3, 120);
            cache()->save($appSetKey, 'stale', 120);
            cache()->save($appMenuKey, 'stale', 120);

            SettingsStateLibrary::flushAllSystemCaches(false);

            if (
                str_contains($stateSrc, 'cache()->clean()')
                || ! str_contains($stateSrc, 'bool $resetOpcache = false')
                || cache()->get($thrKey) !== 5
                || cache()->get($otpKey) !== 3
                || cache()->get($appSetKey) !== null
                || cache()->get($appMenuKey) !== null
            ) {
                $failures[] = 'SettingsStateLibrary::flushAllSystemCaches(false) must preserve security counters while clearing app caches';
            }
        } finally {
            cache()->delete($thrKey);
            cache()->delete($otpKey);
            cache()->delete($appSetKey);
            cache()->delete($appMenuKey);
        }

        // Verify DEBT-09: ip_guard precedes core_runtime, banned 429 uses 0 setting() calls, and core_runtime preserves strike flag
        $reqBefore = (array) (config('Filters')->required['before'] ?? []);
        $ipIdx     = array_search('ip_guard', $reqBefore, true);
        $coreIdx   = array_search('core_runtime', $reqBefore, true);
        $banIp     = '203.0.113.91';
        $origReqD9 = service('request');
        $origSetD9 = service('settings');
        $d9BanOk   = false;
        $d9FlagOk  = false;
        try {
            IpStrikeBoxLibrary::banIp($banIp, 'http_404', 30, '/wp-login.php', 120);
            $banReq = new \CodeIgniter\HTTP\IncomingRequest($appCfg, new \CodeIgniter\HTTP\URI('https://example.com/wp-login.php'), null, $ua);
            $banReq->setMethod('GET');
            $banReq->setGlobal('server', ['REMOTE_ADDR' => $banIp]);
            \Config\Services::injectMock('request', $banReq);
            \Config\Services::injectMock('settings', new class {
                /** @param string $n @param list<mixed> $a @return never */
                public function __call(string $n, array $a): never
                {
                    throw new \RuntimeException('Settings must not run on banned 429');
                }
            });
            $banRes  = (new \Modules\SettingsMng\Filters\IpGuardFilter())->before($banReq, ['selftest_ip_guard']);
            $d9BanOk = $banRes instanceof \CodeIgniter\HTTP\ResponseInterface && $banRes->getStatusCode() === 429;
            IpStrikeBoxLibrary::suppressStrikeForRequest();
            (new \Modules\SettingsMng\Filters\CoreRuntimeFilter())->before($banReq);
            $d9FlagOk = IpStrikeBoxLibrary::hasRecordedStrikeForRequest();
        } finally {
            IpStrikeBoxLibrary::unblockIp($banIp);
            IpStrikeBoxLibrary::resetRequestFlag();
            \Config\Services::injectMock('settings', $origSetD9);
            \Config\Services::injectMock('request', $origReqD9);
            \Config\Services::resetSingle('response');
        }
        if ($ipIdx === false || $coreIdx === false || $ipIdx > $coreIdx || ! $d9BanOk || ! $d9FlagOk) {
            $failures[] = 'DEBT-09 filter order (ip_guard < core_runtime), 0-DB banned 429, or strike flag preservation failed';
        }

        SettingsCacheSelfTestLibrary::verifyCachedSettingsHandler($failures);
    }

    /**
     * Recursively flattens nested associative language array keys using dot notation
     * while preserving exact declaration order for TR/EN parity comparisons.
     *
     * @param array<string, mixed> $arr    Nested language array
     * @param string               $prefix Current key prefix
     *
     * @return list<string>
     */
    private static function flattenKeys(array $arr, string $prefix = ''): array
    {
        $out = [];
        foreach ($arr as $key => $val) {
            $path = $prefix === '' ? (string) $key : ($prefix . '.' . $key);
            if (is_array($val)) {
                $out = array_merge($out, self::flattenKeys($val, $path));
            } else {
                $out[] = $path;
            }
        }

        return $out;
    }
}
