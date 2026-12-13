<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use Modules\SettingsMng\Controllers\SettingsController;
use Modules\SettingsMng\Controllers\SettingsTelegramController;
use Modules\SettingsMng\Filters\CspFilter;
use Modules\SettingsMng\Filters\IpGuardFilter;
use Modules\SettingsMng\Filters\MaintenanceFilter;
use Modules\SettingsMng\Filters\ThrottleFilter;
use Modules\SettingsMng\Libraries\CspPolicyLibrary;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\SettingsMng\Libraries\HostRegistrarCacheLibrary;
use Modules\SettingsMng\Libraries\IpStrikeBoxLibrary;
use Modules\SettingsMng\Libraries\SecurityPolicyLibrary;
use Modules\SettingsMng\Libraries\SettingsHealthService;
use Modules\SettingsMng\Libraries\SettingsStateLibrary;
use Modules\SettingsMng\Libraries\SudoModeLibrary;
use Modules\SettingsMng\Libraries\SupportImapReaderLibrary;
use Modules\SettingsMng\Libraries\TelegramAlertLibrary;
use Modules\SettingsMng\Validation\SettingsValidation;

/**
 * Read-only self-test command of the SettingsMng module (`php spark settingsmng:selftest`).
 *
 * Does NOT write persistent configuration to the database. Verifies CI4, Shield,
 * Settings, Dual-Engine parity, security filters, file hygiene, and edge-case behaviors.
 */
final class SettingsMngSelfTest extends BaseCommand
{
    /**
     * Spark command group.
     *
     * @var string
     */
    protected $group = 'SettingsMng';

    /**
     * Spark command name.
     *
     * @var string
     */
    protected $name = 'settingsmng:selftest';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Read-only security, parity, and integrity self-test suite for SettingsMng.';

    /**
     * Number of failed checks.
     *
     * @var int
     */
    private int $fail = 0;

    /**
     * Prints one check result and increments failure count on failure.
     *
     * @param string $label Check description
     * @param bool   $ok    Whether the check passed
     * @param string $extra Optional diagnostic detail
     *
     * @return void
     */
    private function check(string $label, bool $ok, string $extra = ''): void
    {
        CLI::write(($ok ? '[OK]   ' : '[FAIL] ') . $label . ($extra !== '' ? "  ($extra)" : ''), $ok ? 'green' : 'red');
        if (! $ok) {
            $this->fail++;
        }
    }

    /**
     * Runs all read-only self-test checks of the SettingsMng module.
     *
     * @param array<int|string, string> $params CLI command parameters
     *
     * @return int EXIT_SUCCESS when every check passes, EXIT_ERROR otherwise
     */
    public function run(array $params): int
    {
        $this->checkBackendArchitectureAndRegistrars();
        $this->checkSecurityLibraries();
        $this->checkMultiHostAndRouting();
        $this->checkValidationAndLanguageParity();
        $this->checkFiltersAndControllerContracts();
        $this->checkFileHygieneAndViews();
        $this->checkRuntimeDualEngineDom();

        CLI::newLine();
        CLI::write($this->fail === 0 ? 'ALL CHECKS PASSED' : "{$this->fail} CHECK(S) FAILED", $this->fail === 0 ? 'green' : 'red');

        return $this->fail === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }

    /**
     * Checks Archetype C service encapsulation and official CI4 Registrar discovery.
     *
     * @return void
     */
    private function checkBackendArchitectureAndRegistrars(): void
    {
        $healthSvc = new SettingsHealthService();
        $health    = $healthSvc->getSystemHealthData();
        $history   = SettingsStateLibrary::getActivityHistory(5);

        $this->check(
            'SettingsHealthService & SettingsStateLibrary provide health telemetry, settings state, and audit history',
            isset($health['phpVersion'], $health['checks']['writable_cache'])
                && is_array($history)
                && method_exists(SettingsStateLibrary::class, 'persistSettings')
                && method_exists(SettingsStateLibrary::class, 'canAccessAuditMng')
        );

        $authGroups    = config('AuthGroups');
        $filtersConfig = config('Filters');
        $this->check(
            'Registrar::AuthGroups() & Registrar::Filters() register settings.*, maintenance, throttle, host_scope, ip_guard & csp_guard',
            isset(
                $authGroups->permissions['settings.access'],
                $authGroups->permissions['settings.action'],
                $authGroups->permissions['settings.view'],
                $filtersConfig->aliases['maintenance'],
                $filtersConfig->aliases['throttle'],
                $filtersConfig->aliases['host_scope'],
                $filtersConfig->aliases['ip_guard'],
                $filtersConfig->aliases['csp_guard']
            )
                && in_array('throttle', $filtersConfig->methods['POST'] ?? [], true)
                && in_array('ip_guard', $filtersConfig->globals['before'] ?? [], true)
                && in_array('csp_guard', $filtersConfig->globals['before'] ?? [], true)
                && in_array('invalidchars', $filtersConfig->globals['before'] ?? [], true)
                && in_array('secureheaders', $filtersConfig->globals['after'] ?? [], true)
        );
    }

    /**
     * Checks Honeypot, IpStrikeBoxLibrary, Session/AuthToken hardening, SudoModeLibrary, CSP, and SecurityPolicyLibrary.
     *
     * @return void
     */
    private function checkSecurityLibraries(): void
    {
        $honeypotCfg = config('Honeypot');
        $honeypotOk  = $honeypotCfg !== null
            && $honeypotCfg->name === 'hp_website_url'
            && ! str_contains($honeypotCfg->container, 'style=');

        $testIp   = '203.0.113.99';
        $strikeOk = false;
        try {
            IpStrikeBoxLibrary::unblockIp($testIp);
            IpStrikeBoxLibrary::resetRequestFlag();
            $firstStrike  = IpStrikeBoxLibrary::recordStrike($testIp, 'honeypot', '/login', true);
            $secondStrike = IpStrikeBoxLibrary::recordStrike($testIp, 'honeypot', '/login', true);
            $banEntry     = IpStrikeBoxLibrary::isBlocked($testIp);
            $unblocked    = IpStrikeBoxLibrary::unblockIp($testIp);
            $afterUnblock = IpStrikeBoxLibrary::isBlocked($testIp);
            $strikeOk     = ! $firstStrike
                && $secondStrike
                && is_array($banEntry)
                && ($banEntry['reason'] ?? '') === 'honeypot'
                && $unblocked
                && $afterUnblock === null;
        } finally {
            IpStrikeBoxLibrary::unblockIp($testIp);
            IpStrikeBoxLibrary::resetRequestFlag();
        }
        $this->check('Honeypot CSS trap & IpStrikeBoxLibrary strike -> auto-ban -> unblock round-trip', $honeypotOk && $strikeOk);

        $sessionCfg   = config('Session');
        $authTokenCfg = config('AuthToken');
        SudoModeLibrary::revoke();
        $sudoSrc = (string) file_get_contents(APPPATH . 'Modules/SettingsMng/Libraries/SudoModeLibrary.php');
        $sudoOk  = $sessionCfg !== null
            && (int) $sessionCfg->expiration === 7200
            && (bool) $sessionCfg->regenerateDestroy === true
            && $authTokenCfg !== null
            && (int) $authTokenCfg->unusedTokenLifetime === (30 * DAY)
            && SudoModeLibrary::isConfirmed() === false
            && SudoModeLibrary::verifyAndConfirm('') === false
            && str_contains($sudoSrc, "'sudo_failed'");
        $this->check('Registrar::Session() (7200s), AuthToken (30d), and SudoModeLibrary audit contract verified', $sudoOk);

        $cspPolicy = CspPolicyLibrary::buildPolicyValue();
        $cspOk     = CspPolicyLibrary::resolveHeaderName('report_only') === 'Content-Security-Policy-Report-Only'
            && CspPolicyLibrary::resolveHeaderName('enforce') === 'Content-Security-Policy'
            && CspPolicyLibrary::resolveHeaderName('off') === ''
            && str_contains($cspPolicy, "default-src 'self'")
            && str_contains($cspPolicy, "object-src 'none'")
            && str_contains($cspPolicy, "frame-ancestors 'none'")
            && str_contains($cspPolicy, "base-uri 'self'")
            && str_contains($cspPolicy, 'report-uri /csp-report')
            && CspPolicyLibrary::recordViolationReport('{"csp-report":{"blocked-uri":"https://evil.example/x.js","violated-directive":"script-src"}}', '203.0.113.10') === true;
        $this->check('CspPolicyLibrary directives & violation parser verified', $cspOk);

        $sanitized = SecurityPolicyLibrary::sanitize([
            'autoBanMinutes'          => 0,
            'globalGetLimitPerMinute' => 999999,
            'strikeHoneypot'          => 0,
            'strikeHostScope'         => 1,
            'strikeHttp403'           => 999,
            'strikeHttp404'           => 2,
            'sudoTtlMinutes'          => 999,
            'auditRetentionDays'      => 1,
            'cspMode'                 => 'off',
        ]);
        $policyRules = SettingsValidation::securityPolicyRules();
        $this->check(
            'SecurityPolicyLibrary clamps out-of-range thresholds & forbids CSP off',
            $sanitized['autoBanMinutes'] === 1
                && $sanitized['globalGetLimitPerMinute'] === 1000
                && $sanitized['strikeHoneypot'] === 1
                && $sanitized['strikeHostScope'] === 3
                && $sanitized['strikeHttp403'] === 50
                && $sanitized['strikeHttp404'] === 10
                && $sanitized['sudoTtlMinutes'] === 60
                && $sanitized['auditRetentionDays'] === 30
                && $sanitized['cspMode'] === 'enforce'
                && isset($policyRules['autoBanMinutes']['errors'], $policyRules['cspMode']['errors'])
        );
    }

    /**
     * Checks HostProfileLibrary normalization, wildcard checks, and module route ownership.
     *
     * @return void
     */
    private function checkMultiHostAndRouting(): void
    {
        $normHost   = HostProfileLibrary::normalizeHost('Farma.Example.COM:8443');
        $lockoutRes = HostProfileLibrary::sanitizeAndValidateProfiles([[
            'label'          => 'No Admin',
            'hosts'          => ['ci4shield.test'],
            'allowAdmin'     => false,
            'allowedModules' => ['*'],
        ]], 'ci4shield.test');
        $subOnlyRes = HostProfileLibrary::sanitizeAndValidateProfiles([[
            'label'          => 'Farma Only',
            'hosts'          => ['farma.ci4shield.test'],
            'allowAdmin'     => false,
            'allowedModules' => ['rx', 'medlax'],
        ]], 'ci4shield.test');
        $optModKeys = array_column(HostProfileLibrary::getOptionalModuleOptions(), 'key');
        $this->check(
            'HostProfileLibrary normalizes hosts, prevents self-lockout, and validates wildcards/admin keys',
            $normHost === 'farma.example.com'
                && ! $lockoutRes['ok']
                && $subOnlyRes['ok']
                && HostProfileLibrary::isRequestHostAllowed('evil.attacker.com') === false
                && HostProfileLibrary::isRequestHostAllowed('localhost', '203.0.113.55') === false
                && HostProfileLibrary::normalizeRoutePath('/index.php/usermng') === 'usermng'
                && HostProfileLibrary::normalizeHost('*.com') === ''
                && HostRegistrarCacheLibrary::matchesSingleLabelWildcard('farma.ci4shield.test', '*.ci4shield.test') === true
                && HostRegistrarCacheLibrary::matchesSingleLabelWildcard('evil.sub.ci4shield.test', '*.ci4shield.test') === false
                && ! in_array('auditmng', $optModKeys, true)
                && ! in_array('taskqueuemng', $optModKeys, true)
        );

        $folderToKey = [];
        foreach (\Modules\ModuleMng\Libraries\ModuleManager::getAllDiscoveredModules() as $mk => $md) {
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
        $this->check(
            'Route ownership audit maps every module route to its owning module',
            $routesScanned > 100 && $ownershipBad === [],
            $ownershipBad === [] ? "{$routesScanned} routes" : implode(', ', array_slice($ownershipBad, 0, 5))
        );
    }

    /**
     * Checks SettingsValidation rules, localized error maps, TR/EN parity, and State invariants.
     *
     * @return void
     */
    private function checkValidationAndLanguageParity(): void
    {
        $norm = SettingsValidation::normalizeInput([
            'siteTitle'          => '  Management Portal  ',
            'siteEmail'          => 'null',
            'defaultEngine'      => 'undefined',
            'supportedLanguages' => [' tr ', 'en', ''],
        ]);
        $this->check(
            'SettingsValidation::normalizeInput strips "null"/"undefined" and preserves array checkboxes',
            $norm['siteTitle'] === 'Management Portal'
                && $norm['siteEmail'] === ''
                && $norm['defaultEngine'] === ''
                && $norm['supportedLanguages'] === ['tr', 'en']
        );

        $v = service('validation');
        $v->reset();
        $v->setRules(SettingsValidation::rules(['default', 'login_only'], ['tr', 'en']));
        $bad = $v->run([
            'siteTitle'           => 'A',
            'siteEmail'           => 'invalid-email',
            'sitePhone'           => 'invalid<script>',
            'defaultEngine'       => 'react',
            'defaultLanguage'     => 'fr',
            'defaultTheme'        => 'neon',
            'defaultColorTheme'   => 'Neon_Theme',
            'defaultLandingTheme' => 'unknown_theme',
        ]);
        $errs = $v->getErrors();
        $v->reset();
        $v->setRules(SettingsValidation::rules(['default'], ['tr', 'en', 'de']));
        $deValid = $v->run(['siteTitle' => 'SelfTest', 'sitePhone' => '+90 212 555 00 00', 'defaultLanguage' => 'de']);
        $this->check(
            'SettingsValidation::rules rejects invalid inputs (incl. sitePhone) with localized VAL-01 errors',
            ! $bad && $deValid && isset($errs['siteTitle'], $errs['siteEmail'], $errs['sitePhone'], $errs['defaultEngine'], $errs['defaultLanguage'])
        );

        $invariants = SettingsStateLibrary::enforceCapabilityInvariants([
            'defaultLanguage'    => 'en',
            'supportedLanguages' => ['tr'],
            'defaultEngine'      => 'vue',
            'supportedEngines'   => ['html'],
        ], ['tr', 'en']);
        $hashA = SettingsStateLibrary::computeSettingsHash(['siteTitle' => 'Alpha', 'defaultLanguage' => 'tr']);
        $hashB = SettingsStateLibrary::computeSettingsHash(['defaultLanguage' => 'tr', 'siteTitle' => 'Alpha']);
        $hashC = SettingsStateLibrary::computeSettingsHash(['siteTitle' => 'Beta', 'defaultLanguage' => 'tr']);
        $this->check(
            'SettingsStateLibrary enforces defaultLanguage/defaultEngine capability invariants & deterministic snapshot hashes',
            in_array('en', $invariants['supportedLanguages'], true)
                && in_array('vue', $invariants['supportedEngines'], true)
                && $hashA === $hashB
                && $hashA !== $hashC
                && SettingsStateLibrary::canAccessAuditMng(null) === false
                && SettingsStateLibrary::canAccessAuditMng(new \stdClass()) === false
        );

        $trLang  = require APPPATH . 'Modules/SettingsMng/Language/tr/Settings.php';
        $enLang  = require APPPATH . 'Modules/SettingsMng/Language/en/Settings.php';
        $trFlat  = $this->flattenKeys($trLang);
        $enFlat  = $this->flattenKeys($enLang);
        $missing = array_merge(array_diff($trFlat, $enFlat), array_diff($enFlat, $trFlat));
        $this->check(
            'Language/{tr,en}/Settings.php have 100% recursive key parity without dead admin_access keys',
            $missing === [] && ! isset($trLang['registrar']['admin_access'], $trLang['registrar']['admin_settings']),
            count($trFlat) . ' keys'
        );
    }

    /**
     * Tests runtime behavioral edge cases for MaintenanceFilter, IpGuardFilter, ThrottleFilter, and Controller contracts.
     *
     * @return void
     */
    private function checkFiltersAndControllerContracts(): void
    {
        $throttleFilter = new ThrottleFilter();
        $req            = service('request');
        $ip             = (string) ($req->getIPAddress() ?: '127.0.0.1');
        $bucketKey      = 'throttle_selftest_throttle_' . md5($ip);
        $throttler      = service('throttler');
        $throttler->remove($bucketKey);
        $pass1 = $throttleFilter->before($req, ['2', '60', 'selftest_throttle']);
        $pass2 = $throttleFilter->before($req, ['2', '60', 'selftest_throttle']);
        $block = $throttleFilter->before($req, ['2', '60', 'selftest_throttle']);
        $throttler->remove($bucketKey);
        $this->check(
            'ThrottleFilter permits 2 requests and blocks 3rd with HTTP 429 + Retry-After',
            $pass1 === null && $pass2 === null && $block instanceof ResponseInterface && $block->getStatusCode() === 429 && $block->hasHeader('Retry-After')
        );

        $origReq = service('request');
        $maintOk = false;
        $ipOk    = false;
        try {
            $appCfg      = config('App');
            $baseUrl     = rtrim((string) ($appCfg->baseURL ?: 'http://localhost:8080'), '/');
            $maintFilter = new MaintenanceFilter();

            $reqMaint = new \CodeIgniter\HTTP\IncomingRequest($appCfg, new \CodeIgniter\HTTP\URI($baseUrl . '/index.php/maintenance'), null, new \CodeIgniter\HTTP\UserAgent());
            $reqMaint->setMethod('GET');
            $maintPass1 = $maintFilter->before($reqMaint, ['selftest_maintenance', 'on']);

            $reqLogin = new \CodeIgniter\HTTP\IncomingRequest($appCfg, new \CodeIgniter\HTTP\URI($baseUrl . '/index.php/login'), null, new \CodeIgniter\HTTP\UserAgent());
            $reqLogin->setMethod('GET');
            $maintPass2 = $maintFilter->before($reqLogin, ['selftest_maintenance', 'on']);

            $reqJson = new \CodeIgniter\HTTP\IncomingRequest($appCfg, new \CodeIgniter\HTTP\URI($baseUrl . '/dashboard'), null, new \CodeIgniter\HTTP\UserAgent());
            $reqJson->setMethod('GET');
            $reqJson->setHeader('Accept', 'application/json');
            $maint503 = $maintFilter->before($reqJson, ['selftest_maintenance', 'on']);

            $maintSrc = (string) file_get_contents(APPPATH . 'Modules/SettingsMng/Filters/MaintenanceFilter.php');
            $maintOk  = $maintPass1 === null
                && $maintPass2 === null
                && $maint503 instanceof ResponseInterface
                && $maint503->getStatusCode() === 503
                && $maint503->hasHeader('Retry-After')
                && ! str_contains($maintSrc, 'admin.access');

            $testIp  = '203.0.113.88';
            $ipGuard = new IpGuardFilter();
            IpStrikeBoxLibrary::unblockIp($testIp);
            IpStrikeBoxLibrary::resetRequestFlag();
            $reqHp = new \CodeIgniter\HTTP\IncomingRequest($appCfg, new \CodeIgniter\HTTP\URI($baseUrl . '/index.php/login'), null, new \CodeIgniter\HTTP\UserAgent());
            $reqHp->setMethod('POST');
            $hpName = (string) (config('Honeypot')->name ?? 'hp_website_url');
            $reqHp->setGlobal('post', [$hpName => 'bot-value']);
            $reqHp->setGlobal('server', ['REMOTE_ADDR' => $testIp]);
            Services::injectMock('request', $reqHp);
            $ipGuard->before($reqHp, ['selftest_ip_guard']);
            $ipOk = IpStrikeBoxLibrary::hasRecordedStrikeForRequest();
            IpStrikeBoxLibrary::unblockIp($testIp);
            IpStrikeBoxLibrary::resetRequestFlag();
        } finally {
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::resetSingle('response');
            Services::resetSingle('uri');
        }
        $this->check('MaintenanceFilter (/index.php/ loop safety + 503 + pure Shield) & IpGuardFilter (/index.php/login honeypot)', $maintOk && $ipOk);

        $hstsOk         = false;
        $prevForceHttps = $appCfg->forceGlobalSecureRequests;
        $sg             = service('superglobals');
        $prevHttps      = $sg->server('HTTPS');
        try {
            $appCfg->forceGlobalSecureRequests = true;
            $cspFilter                         = new CspFilter();
            $httpsReq                          = new \CodeIgniter\HTTP\IncomingRequest($appCfg, new \CodeIgniter\HTTP\URI('https://example.com/login'), null, new \CodeIgniter\HTTP\UserAgent());
            $sg->setServer('HTTPS', 'on');
            $httpsRes = $cspFilter->after($httpsReq, new \CodeIgniter\HTTP\Response($appCfg));

            $httpReq = new \CodeIgniter\HTTP\IncomingRequest($appCfg, new \CodeIgniter\HTTP\URI('http://example.com/login'), null, new \CodeIgniter\HTTP\UserAgent());
            $sg->unsetServer('HTTPS');
            $httpRes = $cspFilter->after($httpReq, new \CodeIgniter\HTTP\Response($appCfg));
            $hstsOk  = $httpsRes->getHeaderLine('Strict-Transport-Security') === 'max-age=31536000' && ! $httpRes->hasHeader('Strict-Transport-Security');
        } finally {
            $appCfg->forceGlobalSecureRequests = $prevForceHttps;
            $prevHttps === null ? $sg->unsetServer('HTTPS') : $sg->setServer('HTTPS', $prevHttps);
        }
        $this->check('CspFilter emits Strict-Transport-Security only on active HTTPS when forceGlobalSecureRequests=true', $hstsOk);

        $routesSrc    = (string) file_get_contents(APPPATH . 'Modules/SettingsMng/Config/Routes.php');
        $ctrlSrc      = (string) file_get_contents(APPPATH . 'Modules/SettingsMng/Controllers/SettingsController.php');
        $maintCtrlSrc = (string) file_get_contents(APPPATH . 'Modules/SettingsMng/Controllers/MaintenanceController.php');
        $tgHtmlSample = TelegramAlertLibrary::formatHtmlMessage('TEST', 'Alert', ['Email' => 'benimkutu@example.com', 'Password' => 'Sec!']);
        $imapB64      = SupportImapReaderLibrary::sanitizePreviewSnippet("Content-Transfer-Encoding: base64\n\n" . base64_encode('Merhaba destek talebi şğü'));
        $tgCtrlRef    = new \ReflectionClass(SettingsTelegramController::class);
        $this->check(
            'Routes, Controllers (FORBIDDEN, 409, noCache, settings.view), 503, and Telegram/IMAP contracts',
            str_contains($routesSrc, "'throttle:10,60,settings_critical'") && str_contains($routesSrc, "'telegram/save'")
                && str_contains($ctrlSrc, "'FORBIDDEN'") && str_contains($ctrlSrc, 'setStatusCode(409)')
                && str_contains($ctrlSrc, "can('settings.view')") && str_contains($ctrlSrc, '->noCache()')
                && str_contains($maintCtrlSrc, '->setStatusCode(503)') && $tgCtrlRef->isFinal() && $tgCtrlRef->getTraitNames() === []
                && str_contains($tgHtmlSample, 'be***u@example.com') && str_contains($tgHtmlSample, '[REDACTED]')
                && $imapB64 === 'Merhaba destek talebi şğü'
                && isset(SettingsValidation::telegramConfigRules()['chat_id'], SettingsValidation::telegramTestRules()['chat_id'])
        );
    }

    /**
     * Scans all module PHP, Vue, and JS files for size budget, LF line endings, zero custom CSS, and English comments.
     *
     * @return void
     */
    private function checkFileHygieneAndViews(): void
    {
        $root     = APPPATH . 'Modules/SettingsMng';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $scanned  = 0;
        $badFiles = [];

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
            $rel      = str_replace($root . DIRECTORY_SEPARATOR, '', $path);
            $contents = (string) file_get_contents($path);
            $lines    = substr_count($contents, "\n") + 1;
            $bytes    = strlen($contents);

            if ($lines >= 700 || $bytes >= 40000 || str_contains($contents, "\r\n")) {
                $badFiles[] = "{$rel} ({$lines}L / {$bytes}B)";
            }
            $disallowedToken = 'select-' . 'none';
            $styleTagToken   = '<' . 'style';
            $isCommandFile   = str_starts_with($rel, 'Commands' . DIRECTORY_SEPARATOR) || str_starts_with($rel, 'Commands/');
            if (! $isCommandFile && in_array($ext, ['php', 'vue'], true) && (str_contains($contents, $disallowedToken) || preg_match('/\sstyle\s*=\s*["\']/i', $contents) === 1 || str_contains($contents, $styleTagToken))) {
                $badFiles[] = "{$rel} (css/select-none)";
            }
        }

        $contentPhp = (string) file_get_contents($root . '/Views/settings/content.php');
        $indexPhp   = (string) file_get_contents($root . '/Views/settings/index.php');
        $this->check(
            'All SettingsMng module files (<700L, <40KB, LF, zero inline style/select-none) & zero partials/',
            $scanned >= 24 && $badFiles === [] && ! is_dir($root . '/Views/settings/partials'),
            $badFiles === [] ? "{$scanned} files" : implode(', ', $badFiles)
        );
        $this->check(
            'content.php & index.php pass JSON_HEX_TAG flags, canViewDetails, and MOD-08 canAccessAuditMng',
            str_contains($contentPhp, 'JSON_HEX_TAG')
                && str_contains($contentPhp, 'canViewDetails')
                && str_contains($indexPhp, 'canAccessAuditMng')
        );
    }

    /**
     * Runs isolated CI4 TestResponse DOM checks for both HTML + Alpine.js and Vue 3 MPA engines.
     *
     * @return void
     */
    private function checkRuntimeDualEngineDom(): void
    {
        $origReq    = service('request');
        $session    = session();
        $prevEngine = $session->get('frontend_engine');

        $baseViewData = [
            'title'               => 'Site Settings',
            'viewFolder'          => 'settings',
            'subViewFolder'       => 'main',
            'settings'            => ['siteTitle' => 'SelfTestBrand', 'defaultEngine' => 'html'],
            'settingsHash'        => 'selftest_hash',
            'hostProfilesHash'    => 'selftest_host_hash',
            'landingOptions'      => [['key' => 'login_only', 'label' => 'Login Only', 'badge' => 'Default']],
            'availableLanguages'  => [['code' => 'tr', 'label' => 'Türkçe', 'flag' => '🇹🇷', 'flagSvg' => ''], ['code' => 'de', 'label' => 'Deutsch', 'flag' => '🇩🇪', 'flagSvg' => '']],
            'securityPolicy'      => SecurityPolicyLibrary::getPolicy(),
            'coreSecuritySummary' => SecurityPolicyLibrary::getCoreLockedSummary(),
            'tgConfig'            => TelegramAlertLibrary::getConfig(),
            'tgEventGroups'       => TelegramAlertLibrary::getExtraEventGroups(),
            'isSuperadmin'        => true,
            'canAction'           => true,
            'canViewDetails'      => true,
            'canAccessAuditMng'   => false,
            'auditHistory'        => [],
            'healthData'          => ['phpVersion' => PHP_VERSION, 'ciVersion' => '4.7.6', 'checks' => []],
            'siteTitle'           => 'SelfTestBrand',
            'siteFooter'          => 'SelfTest Footer',
            'activeLang'          => 'tr',
        ];

        try {
            Services::injectMock('request', Services::incomingrequest(null, false));
            Services::resetSingle('security');

            $session->set('frontend_engine', 'html');
            $htmlOut = view('Modules\SettingsMng\Views\settings\index', array_merge($baseViewData, ['frontendEngine' => 'html']));
            $htmlRes = new TestResponse(Services::response(null, false)->setBody($htmlOut));
            $htmlOk  = str_contains($htmlOut, 'siteSettingsPage')
                && str_contains($htmlOut, 'siteTitle')
                && ! str_contains($htmlOut, lang('Settings.sec_policy.manage_audit_btn'));
            $htmlRes->assertSeeElement('#ci4-html-main');

            $session->set('frontend_engine', 'vue');
            $vueOut = view('Modules\SettingsMng\Views\settings\index', array_merge($baseViewData, ['frontendEngine' => 'vue']));
            $vueRes = new TestResponse(Services::response(null, false)->setBody($vueOut));
            $vueOk  = str_contains($vueOut, 'window.vueData') && str_contains($vueOut, 'SiteSettings');
            $vueRes->assertSeeElement('#app');

            $this->check('Runtime Dual-Engine DOM assertions (`TestResponse` HTML & Vue SSR bridge + MOD-08 gate)', $htmlOk && $vueOk);
        } catch (\Throwable $e) {
            $this->check('Runtime Dual-Engine DOM assertions (`TestResponse` HTML & Vue SSR bridge + MOD-08 gate)', false, $e->getMessage());
        } finally {
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::resetSingle('response');
            if ($prevEngine !== null) {
                $session->set('frontend_engine', $prevEngine);
            } else {
                $session->remove('frontend_engine');
            }
        }

        // End-to-end SettingsController regression test (csrf, apiGet, index in HTML & Vue modes)
        $sessionCfg     = (array) (setting('Auth.sessionConfig') ?? config('Auth')->sessionConfig ?? []);
        $authSessionKey = (string) ($sessionCfg['field'] ?? 'user');
        $prevAuthUser   = $session->get($authSessionKey);
        $ctrlPrevEngine = $session->get('frontend_engine');
        try {
            $ctrlReq = Services::incomingrequest(null, false);
            $ctrlReq->setMethod('GET');
            Services::injectMock('request', $ctrlReq);
            Services::resetSingle('security');

            $targetUser = null;
            if (function_exists('auth')) {
                foreach (auth()->getProvider()->where('active', 1)->findAll(25) as $cand) {
                    if ($cand->inGroup('superadmin') || $cand->can('settings.access')) {
                        $targetUser = $cand;
                        break;
                    }
                }
            }

            if ($targetUser === null) {
                $this->check('SettingsController end-to-end (csrf, apiGet, index HTML & Vue) skipped — no active privileged user in DB', true);
            } else {
                $session->set($authSessionKey, ['id' => (int) $targetUser->id]);
                Services::resetSingle('auth');

                $runCtrl = static function (string $method) use ($ctrlReq): mixed {
                    $c = new SettingsController();
                    $c->initController($ctrlReq, Services::response(null, false), Services::logger());

                    return $c->{$method}();
                };

                $csrfRes  = $runCtrl('csrf');
                $csrfJson = json_decode((string) $csrfRes->getBody(), true);
                $apiRes   = $runCtrl('apiGet');
                $apiJson  = json_decode((string) $apiRes->getBody(), true);
                $session->set('frontend_engine', 'html');
                $htmlIndexOut = $runCtrl('index');
                $session->set('frontend_engine', 'vue');
                $vueIndexOut = $runCtrl('index');

                $expectedAudit = \Modules\ModuleMng\Libraries\ModuleManager::isInstalled('auditmng')
                    && ($targetUser->inGroup('superadmin') || $targetUser->can('auditmng.access'));
                $e2eOk = $csrfRes->getStatusCode() === 200
                    && ! empty($csrfJson['success'])
                    && $apiRes->getStatusCode() === 200
                    && ! empty($apiJson['success'])
                    && SettingsStateLibrary::canAccessAuditMng($targetUser) === $expectedAudit
                    && is_string($htmlIndexOut)
                    && str_contains($htmlIndexOut, 'siteSettingsPage')
                    && is_string($vueIndexOut)
                    && str_contains($vueIndexOut, 'window.vueData');

                $this->check('SettingsController end-to-end (csrf, apiGet, index HTML & Vue) executes cleanly', $e2eOk);
            }
        } catch (\Throwable $e) {
            $this->check('SettingsController end-to-end (csrf, apiGet, index HTML & Vue) executes cleanly', false, $e->getMessage());
        } finally {
            $prevAuthUser !== null ? $session->set($authSessionKey, $prevAuthUser) : $session->remove($authSessionKey);
            $ctrlPrevEngine !== null ? $session->set('frontend_engine', $ctrlPrevEngine) : $session->remove('frontend_engine');
            Services::resetSingle('auth');
            Services::injectMock('request', $origReq);
            Services::resetSingle('security');
            Services::resetSingle('response');
        }
    }

    /**
     * Recursively flattens nested associative language array keys using dot notation.
     *
     * @param array<string, mixed> $arr    Nested language array
     * @param string               $prefix Current key prefix
     *
     * @return list<string>
     */
    private function flattenKeys(array $arr, string $prefix = ''): array
    {
        $out = [];
        foreach ($arr as $key => $val) {
            $path = $prefix === '' ? (string) $key : ($prefix . '.' . $key);
            if (is_array($val)) {
                $out = array_merge($out, $this->flattenKeys($val, $path));
            } else {
                $out[] = $path;
            }
        }

        return $out;
    }
}
