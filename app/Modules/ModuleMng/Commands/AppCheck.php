<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\App;
use Config\Cookie;
use Config\Database;
use Config\Database as DatabaseConfig;
use Config\Encryption;
use Config\Services;
use Config\Session as SessionConfig;
use Modules\ModuleMng\Libraries\ModularFileLocator;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\SettingsMng\Libraries\CspPolicyLibrary;

/**
 * Preflight Environment & Readiness Checker (`php spark app:check`).
 *
 * Verifies PHP version, required extensions (including GD WebP & OPcache), `.env`, encryption key,
 * database connectivity & pending migrations, OWASP security filters, writable directories,
 * core module integrity, and compiled Vue 3 frontend manifest before or after installation.
 */
final class AppCheck extends BaseCommand
{
    /**
     * Spark command group.
     *
     * @var string
     */
    protected $group = 'Modules';

    /**
     * Spark command name.
     *
     * @var string
     */
    protected $name = 'app:check';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Checks PHP extensions, .env, encryption.key, database, writable folders, core modules, and Vite assets.';

    /**
     * Spark command usage syntax.
     *
     * @var string
     */
    protected $usage = 'app:check [--strict] [--production]';

    /**
     * CLI options definition.
     *
     * @var array<string, string>
     */
    protected $options = [
        '--strict'     => 'Treat warnings (WARN) as errors and exit with EXIT_ERROR.',
        '--production' => 'Run strict production checks (CI_ENVIRONMENT, HTTPS, cookies, non-root DB, CSP enforce, session TTL).',
    ];

    /**
     * Executes the preflight checks (11 standard + 5 production checks with `--production`) and prints a summary table.
     *
     * @param array<int|string, string|null> $params CLI parameters
     *
     * @return int `EXIT_SUCCESS` when critical checks pass, `EXIT_ERROR` otherwise
     */
    public function run(array $params): int
    {
        $strict     = array_key_exists('strict', $params) || CLI::getOption('strict') !== null;
        $production = array_key_exists('production', $params) || CLI::getOption('production') !== null;

        CLI::write('================================================================================', 'cyan');
        CLI::write('  CI4SHIELD — PREFLIGHT ENVIRONMENT & READINESS CHECK (php spark app:check)', 'cyan');
        CLI::write('================================================================================', 'cyan');

        $rows   = [];
        $passed = 0;
        $warned = 0;
        $failed = 0;

        $checks = [
            $this->checkPhpVersion(),
            $this->checkPhpExtensions(),
            $this->checkEnvFile(),
            $this->checkEncryptionKey(),
            $this->checkDatabase(),
            $this->checkWritableDirs(),
            $this->checkCoreAndLocator(),
            $this->checkViteBundle(),
            $this->checkOpcache(),
            $this->checkSecurityFilters(),
            $this->checkPendingMigrations(),
        ];

        if ($production) {
            $checks[] = $this->checkProductionEnvironment();
            $checks[] = $this->checkProductionHttps();
            $checks[] = $this->checkProductionCookies();
            $checks[] = $this->checkProductionDbUser();
            $checks[] = $this->checkProductionCspAndSession();
            $checks[] = $this->checkProductionProxyAndTopology();
            $checks[] = $this->checkProductionLegacySettingsPii();
        }

        foreach ($checks as $item) {
            if ($item['status'] === 'PASS') {
                $passed++;
            } elseif ($item['status'] === 'WARN') {
                $warned++;
            } else {
                $failed++;
            }

            $rows[] = [$item['check'], $item['status'], $item['detail']];
        }

        CLI::table($rows, ['Check', 'Status', 'Details']);
        CLI::newLine();

        $hasBlockingIssue = $failed > 0 || ($strict && $warned > 0);
        if (! $hasBlockingIssue) {
            CLI::write(
                sprintf('PASS: %d passed, %d warning(s), 0 critical failures.', $passed, $warned),
                $warned > 0 ? 'yellow' : 'green'
            );

            return EXIT_SUCCESS;
        }

        CLI::write(
            sprintf('FAIL: %d passed, %d warning(s), %d failed.', $passed, $warned, $failed),
            'red'
        );

        return EXIT_ERROR;
    }

    /**
     * Check minimum PHP 8.3+ runtime version.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkPhpVersion(): array
    {
        $ok = PHP_VERSION_ID >= 80300;

        return [
            'check'  => '1. PHP Version (>= 8.3)',
            'status' => $ok ? 'PASS' : 'FAIL',
            'detail' => $ok ? 'PHP ' . PHP_VERSION : 'PHP ' . PHP_VERSION . ' detected; upgrade to PHP 8.3+',
        ];
    }

    /**
     * Check required PHP extensions and GD WebP support.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkPhpExtensions(): array
    {
        $required = ['intl', 'mbstring', 'mysqli', 'curl', 'json', 'gd'];
        $missing  = [];

        foreach ($required as $ext) {
            if (! extension_loaded($ext)) {
                $missing[] = $ext;
            }
        }

        if (! function_exists('imagewebp')) {
            $missing[] = 'gd-webp (imagewebp)';
        }

        return [
            'check'  => '2. PHP Extensions & WebP',
            'status' => $missing === [] ? 'PASS' : 'FAIL',
            'detail' => $missing === []
                ? 'intl, mbstring, mysqli, curl, json, gd+WebP loaded'
                : 'Missing: ' . implode(', ', $missing),
        ];
    }

    /**
     * Check whether `.env` exists in the project root.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkEnvFile(): array
    {
        $exists = is_file(ROOTPATH . '.env');

        return [
            'check'  => '3. Environment File (.env)',
            'status' => $exists ? 'PASS' : 'WARN',
            'detail' => $exists
                ? 'ROOTPATH/.env found'
                : '.env missing — create .env with app.baseURL, database.default.*, and encryption.key',
        ];
    }

    /**
     * Check whether an encryption key is configured in `.env` or `Config\Encryption`.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkEncryptionKey(): array
    {
        $envKey = trim((string) env('encryption.key', ''));
        $cfgKey = trim((string) config(Encryption::class)->key);
        $hasKey = $envKey !== '' || $cfgKey !== '';

        return [
            'check'  => '4. Encryption Key',
            'status' => $hasKey ? 'PASS' : 'WARN',
            'detail' => $hasKey
                ? 'encryption.key configured'
                : 'encryption.key is empty — run: php spark key:generate',
        ];
    }

    /**
     * Check live database connectivity and `systemmodules` installation status.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkDatabase(): array
    {
        try {
            $db = Database::connect();
            $db->query('SELECT 1');
            $installed = $db->tableExists('systemmodules');

            return [
                'check'  => '5. Database Connection',
                'status' => $installed ? 'PASS' : 'WARN',
                'detail' => $installed
                    ? 'Connected (' . $db->getDatabase() . ') & systemmodules ready'
                    : 'Connected (' . $db->getDatabase() . '), systemmodules missing — run: php spark app:install --core-only',
            ];
        } catch (\Throwable $e) {
            return [
                'check'  => '5. Database Connection',
                'status' => 'FAIL',
                'detail' => 'Connection failed: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Check required writable directories for existence and write permissions.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkWritableDirs(): array
    {
        $dirs     = ['cache', 'logs', 'session', 'uploads'];
        $problems = [];

        foreach ($dirs as $subDir) {
            $path = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . $subDir;
            if (! is_dir($path) || ! is_writable($path)) {
                $problems[] = 'writable/' . $subDir;
            }
        }

        return [
            'check'  => '6. Writable Directories',
            'status' => $problems === [] ? 'PASS' : 'FAIL',
            'detail' => $problems === []
                ? 'writable/{cache,logs,session,uploads} writable'
                : 'Not writable or missing: ' . implode(', ', $problems),
        ];
    }

    /**
     * Check `ModularFileLocator` wiring and mandatory 8 core modules on disk.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkCoreAndLocator(): array
    {
        try {
            ModuleManager::verifyCoreModulesOrFail();
            $locator     = Services::locator();
            $rawLocator  = Services::locator(false);
            $isModularOk = $locator instanceof ModularFileLocator
                || ($locator instanceof \CodeIgniter\Autoloader\FileLocatorCached && $rawLocator instanceof ModularFileLocator);
            if (! $isModularOk) {
                return [
                    'check'  => '7. Core Modules & Locator',
                    'status' => 'FAIL',
                    'detail' => 'Services::locator() is not ModularFileLocator (' . get_class($locator) . ')',
                ];
            }

            return [
                'check'  => '7. Core Modules & Locator',
                'status' => 'PASS',
                'detail' => count(ModuleManager::REQUIRED_CORE_MODULES) . ' core modules + ModularFileLocator active',
            ];
        } catch (\Throwable $e) {
            return [
                'check'  => '7. Core Modules & Locator',
                'status' => 'FAIL',
                'detail' => $e->getMessage(),
            ];
        }
    }

    /**
     * Check compiled Vite manifest under `public/dist/` for Vue 3 (MPA) engine mode.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkViteBundle(): array
    {
        $hasManifest = is_file(FCPATH . 'dist/.vite/manifest.json') || is_file(FCPATH . 'dist/manifest.json');

        return [
            'check'  => '8. Vite Vue 3 Bundle',
            'status' => $hasManifest ? 'PASS' : 'WARN',
            'detail' => $hasManifest
                ? 'public/dist/.vite/manifest.json present (Vue 3 & HTML ready)'
                : 'public/dist/ manifest missing (HTML works; run npm --prefix frontend install && npm --prefix frontend run build for Vue)',
        ];
    }

    /**
     * Check whether PHP OPcache bytecode acceleration is active.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkOpcache(): array
    {
        $status  = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        $enabled = is_array($status) && ! empty($status['opcache_enabled']);

        return [
            'check'  => '9. PHP OPcache',
            'status' => $enabled ? 'PASS' : 'WARN',
            'detail' => $enabled
                ? 'OPcache enabled (fast PHP bytecode execution)'
                : 'OPcache disabled — enable opcache in php.ini for production speed',
        ];
    }

    /**
     * Check active OWASP security filters (`csrf`, `legal_register_guard`, `invalidchars`, `secureheaders`,
     * `throttle`, `host_scope`, `ip_guard`, `csp_guard`), exception trace masking, and Shield PAT TTL.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkSecurityFilters(): array
    {
        $filters = config('Filters');
        $missing = [];
        $before  = array_merge((array) ($filters->required['before'] ?? []), (array) ($filters->globals['before'] ?? []));
        $after   = array_merge((array) ($filters->required['after'] ?? []), (array) ($filters->globals['after'] ?? []));

        if (! isset($filters->aliases['csrf'])) {
            $missing[] = 'csrf';
        }
        $regPaths = (array) ($filters->filters['legal_register_guard']['before'] ?? []);
        if (! isset($filters->aliases['legal_register_guard']) || ! in_array('register', $regPaths, true) || ! in_array('register/*', $regPaths, true)) {
            $missing[] = 'legal_register_guard';
        }
        if (! in_array('ip_guard', $before, true)) {
            $missing[] = 'ip_guard';
        }
        if (! in_array('host_scope', $before, true)) {
            $missing[] = 'host_scope';
        }
        if (! in_array('invalidchars', $before, true)) {
            $missing[] = 'invalidchars';
        }
        if (! in_array('secureheaders', $after, true)) {
            $missing[] = 'secureheaders';
        }
        if (! in_array('csp_guard', $after, true)) {
            $missing[] = 'csp_guard';
        }
        if (! in_array('throttle', (array) ($filters->methods['POST'] ?? []), true)) {
            $missing[] = 'throttle';
        }
        if (! isset($filters->aliases['sudo'])) {
            $missing[] = 'sudo';
        }
        if ((array) (config('Exceptions')->sensitiveDataInTrace ?? []) === []) {
            $missing[] = 'Exceptions::$sensitiveDataInTrace';
        }
        if ((int) (config('AuthToken')->unusedTokenLifetime ?? (YEAR + 1)) > (30 * DAY)) {
            $missing[] = 'AuthToken::$unusedTokenLifetime<=30d';
        }
        if (! (bool) (config('Security')->tokenRandomize ?? false)) {
            $missing[] = 'Security::$tokenRandomize';
        }

        return [
            'check'  => '10. OWASP Security Filters',
            'status' => $missing === [] ? 'PASS' : 'WARN',
            'detail' => $missing === []
                ? 'csrf, tokenRandomize, legal_register_guard, invalidchars, secureheaders, throttle, host_scope, ip_guard, csp_guard, traceMask, 30d PAT active'
                : 'Missing hardening: ' . implode(', ', $missing),
        ];
    }

    /**
     * Check whether any module or core database migrations are pending execution.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkPendingMigrations(): array
    {
        try {
            $runner       = Services::migrations();
            $discovered   = $runner->setNamespace(null)->findMigrations();
            $history      = $runner->getHistory('default');
            $executedMap  = [];
            foreach ($history as $entry) {
                $executedMap[(string) ($entry->version ?? '')] = true;
            }

            $activeNamespaces = [
                'App'                  => true,
                'CodeIgniter\\Settings' => true,
                'CodeIgniter\\Shield'   => true,
            ];
            $pending          = 0;
            $scopedCount      = 0;

            foreach ($discovered as $migration) {
                $ns      = trim((string) ($migration->namespace ?? ''));
                $inScope = isset($activeNamespaces[$ns]);

                if (! $inScope && str_starts_with($ns, 'Modules\\')) {
                    $parts   = explode('\\', $ns);
                    $folder  = (string) ($parts[1] ?? '');
                    $inScope = $folder !== '' && ModuleManager::isModuleFolderEnabled($folder);
                }

                if (! $inScope) {
                    continue;
                }

                $scopedCount++;
                if (! isset($executedMap[(string) ($migration->version ?? '')])) {
                    $pending++;
                }
            }

            return [
                'check'  => '11. Database Migrations',
                'status' => $pending === 0 ? 'PASS' : 'WARN',
                'detail' => $pending === 0
                    ? $scopedCount . ' active discovered migrations up to date (0 pending)'
                    : $pending . ' pending migration(s) — run: php spark migrate --all',
            ];
        } catch (\Throwable $e) {
            return [
                'check'  => '11. Database Migrations',
                'status' => 'WARN',
                'detail' => 'Unable to inspect migrations: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Check that runtime environment is strictly set to `production` with `CI_DEBUG` disabled.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkProductionEnvironment(): array
    {
        $ok = ENVIRONMENT === 'production' && ! CI_DEBUG;

        return [
            'check'  => '12. Production Environment',
            'status' => $ok ? 'PASS' : 'FAIL',
            'detail' => $ok
                ? 'CI_ENVIRONMENT=production and CI_DEBUG=false'
                : 'ENVIRONMENT=' . ENVIRONMENT . ', CI_DEBUG=' . (CI_DEBUG ? 'true' : 'false') . ' — set CI_ENVIRONMENT = production in .env',
        ];
    }

    /**
     * Check that `app.baseURL` uses HTTPS and `app.forceGlobalSecureRequests` is enabled.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkProductionHttps(): array
    {
        $appCfg     = config(App::class);
        $isHttpsUrl = str_starts_with(strtolower(trim((string) ($appCfg->baseURL ?? ''))), 'https://');
        $forcedSsl  = (bool) ($appCfg->forceGlobalSecureRequests ?? false);
        $ok         = $isHttpsUrl && $forcedSsl;

        return [
            'check'  => '13. HTTPS & Forced SSL',
            'status' => $ok ? 'PASS' : 'FAIL',
            'detail' => $ok
                ? 'HTTPS baseURL + forceGlobalSecureRequests=true'
                : 'Set https:// app.baseURL and app.forceGlobalSecureRequests = true in .env',
        ];
    }

    /**
     * Check secure, HttpOnly, and SameSite cookie flags for HTTPS production deployment.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkProductionCookies(): array
    {
        $cookie   = config(Cookie::class);
        $secure   = (bool) ($cookie->secure ?? false);
        $httpOnly = (bool) ($cookie->httponly ?? false);
        $sameSite = strtolower((string) ($cookie->samesite ?? ''));
        $ok       = $secure && $httpOnly && in_array($sameSite, ['lax', 'strict'], true);

        return [
            'check'  => '14. Cookie Security Flags',
            'status' => $ok ? 'PASS' : 'FAIL',
            'detail' => $ok
                ? 'cookie.secure=true, httponly=true, samesite=' . ($cookie->samesite ?? 'Lax')
                : 'Set cookie.secure = true, cookie.httponly = true, cookie.samesite = Lax in .env',
        ];
    }

    /**
     * Check that the default database connection does not use `root` or an empty password.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkProductionDbUser(): array
    {
        $dbCfg = config(DatabaseConfig::class);
        $user  = strtolower(trim((string) ($dbCfg->default['username'] ?? '')));
        $pass  = trim((string) ($dbCfg->default['password'] ?? ''));
        $ok    = $user !== '' && $user !== 'root' && $pass !== '';

        return [
            'check'  => '15. DB Least-Privilege User',
            'status' => $ok ? 'PASS' : 'FAIL',
            'detail' => $ok
                ? 'Dedicated DB user (' . $user . ') with non-empty password configured'
                : 'Avoid root or empty DB password — configure a schema-scoped DB user in .env',
        ];
    }

    /**
     * Check that CSP is running in enforcing mode and session expiration + regeneration cleanup are tightened.
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkProductionCspAndSession(): array
    {
        $cspMode    = CspPolicyLibrary::resolveMode();
        $sessionCfg = config(SessionConfig::class);
        $exp        = (int) ($sessionCfg->expiration ?? 0);
        $regenDest  = (bool) ($sessionCfg->regenerateDestroy ?? false);
        $ok         = $cspMode === CspPolicyLibrary::MODE_ENFORCE && $exp > 0 && $exp <= 14400 && $regenDest;

        return [
            'check'  => '16. CSP Enforce & Session TTL',
            'status' => $ok ? 'PASS' : 'FAIL',
            'detail' => $ok
                ? 'CSP=enforce, session.expiration=' . $exp . 's, regenerateDestroy=true'
                : 'Require CSP enforce mode and session expiration <= 14400s with regenerateDestroy=true',
        ];
    }

    /**
     * Check reverse-proxy IP trust (`proxyIPs`) and multi-server session/cache driver readiness (`C10`, `C12`).
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkProductionProxyAndTopology(): array
    {
        $behindProxy  = filter_var(env('APP_BEHIND_PROXY', false), FILTER_VALIDATE_BOOLEAN);
        $multiServer  = filter_var(env('APP_MULTI_SERVER', false), FILTER_VALIDATE_BOOLEAN);
        $proxyIPs     = (array) (config(App::class)->proxyIPs ?? []);
        $sessDriver   = (string) (config(SessionConfig::class)->driver ?? '');
        $cacheHandler = strtolower(trim((string) (config('Cache')->handler ?? 'file')));
        $issues       = [];

        if ($behindProxy && $proxyIPs === []) {
            $issues[] = 'APP_BEHIND_PROXY=true but Config\\App::$proxyIPs is empty (set TRUSTED_PROXY_IPS in .env)';
        }
        if ($multiServer && $sessDriver === \CodeIgniter\Session\Handlers\FileHandler::class) {
            $issues[] = 'APP_MULTI_SERVER=true requires RedisHandler/DatabaseHandler instead of FileHandler';
        }
        if ($multiServer && in_array($cacheHandler, ['file', 'dummy'], true)) {
            $issues[] = 'APP_MULTI_SERVER=true requires redis/predis/memcached Config\\Cache::$handler instead of ' . $cacheHandler;
        }

        return [
            'check'  => '17. Proxy & Multi-Server Topology',
            'status' => $issues === [] ? 'PASS' : 'FAIL',
            'detail' => $issues === []
                ? 'proxyIPs=' . count($proxyIPs) . ', sessionDriver=' . basename(str_replace('\\', '/', $sessDriver)) . ', cache=' . $cacheHandler
                : implode('; ', $issues),
        ];
    }

    /**
     * Check that no legacy NULL-context per-user PII rows remain in the `settings` table (`DEBT-10`).
     *
     * @return array{check: string, status: string, detail: string}
     */
    private function checkProductionLegacySettingsPii(): array
    {
        try {
            $db            = Database::connect();
            $settingsTable = (string) (config('Settings')->database['table'] ?? 'settings');
            if (! $db->tableExists($settingsTable)) {
                return [
                    'check'  => '18. Clean Null-Context Settings',
                    'status' => 'PASS',
                    'detail' => 'settings table not installed yet',
                ];
            }

            $legacyCount = (int) $db->table($settingsTable)
                ->where('context IS NULL', null, false)
                ->groupStart()
                    ->groupStart()
                        ->where('class', 'Profile')
                        ->like('key', 'userDevices_', 'after')
                    ->groupEnd()
                    ->orGroupStart()
                        ->where('class', 'LegalMng')
                        ->like('key', 'userMarketingConsent_', 'after')
                    ->groupEnd()
                ->groupEnd()
                ->countAllResults();

            return [
                'check'  => '18. Clean Null-Context Settings',
                'status' => $legacyCount === 0 ? 'PASS' : 'FAIL',
                'detail' => $legacyCount === 0
                    ? '0 legacy NULL-context per-user PII rows in settings'
                    : $legacyCount . ' legacy NULL-context row(s) found — run: php spark settings:prune-legacy-context',
            ];
        } catch (\Throwable $e) {
            return [
                'check'  => '18. Clean Null-Context Settings',
                'status' => 'WARN',
                'detail' => 'Unable to inspect settings table: ' . $e->getMessage(),
            ];
        }
    }
}
