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
            || ! str_contains($ctrlSrc, 'SUDO_REQUIRED')
            || ! str_contains($ctrlSrc, 'expected_policy_hash')
            || ! str_contains($tgLibSrc, "str_contains(\$chatId, '***')")
        ) {
            $failures[] = 'Controller/Library contracts (SUDO_REQUIRED, expected_policy_hash, masked chatId, safe tab redirect) failed';
        }

        self::verifyCachePreservationRoundTrips($failures);

        return [
            'ok'       => $failures === [],
            'failures' => $failures,
        ];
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
