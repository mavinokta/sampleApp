<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\CodeIgniter;
use Config\Services;
use Modules\ModuleMng\Libraries\Ci4AuditBackendLayersLibrary;
use Modules\ModuleMng\Libraries\Ci4AuditCoreChecksLibrary;
use Modules\ModuleMng\Libraries\Ci4AuditDatabaseAndMvcLibrary;
use Modules\ModuleMng\Libraries\Ci4AuditManifestValidationLibrary;
use Modules\ModuleMng\Libraries\Ci4AuditSecurityAndParityLibrary;

/**
 * Ci4GuideAudit (`php spark ci4:audit`)
 *
 * Verifies that all modules comply with the Official CodeIgniter 4.7.6+ User Guide
 * (`https://codeigniter.com/user_guide/index.html`), CodeIgniter Shield, and CodeIgniter Settings.
 */
final class Ci4GuideAudit extends BaseCommand
{
    /**
     * Spark command group.
     *
     * @var string
     */
    protected $group = 'Development';

    /**
     * Spark command name.
     *
     * @var string
     */
    protected $name = 'ci4:audit';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Audits all modules against the Official CodeIgniter 4.7.6+ User Guide, Shield, and Settings standards.';

    /**
     * Spark command usage syntax.
     *
     * @var string
     */
    protected $usage = 'ci4:audit';

    /**
     * Number of passed checks.
     *
     * @var int
     */
    private int $passed = 0;

    /**
     * Number of failed checks.
     *
     * @var int
     */
    private int $failed = 0;

    /**
     * Executes the 23 CodeIgniter 4.7.6+ User Guide and Biblio Gold Standard compliance checks.
     *
     * @param array<int|string, string|null> $params CLI parameters
     *
     * @return int `EXIT_SUCCESS` when all checks pass, `EXIT_ERROR` otherwise
     */
    public function run(array $params): int
    {
        $this->passed = 0;
        $this->failed = 0;

        CLI::write('==========================================================================', 'cyan');
        CLI::write(' Official CodeIgniter ' . CodeIgniter::CI_VERSION . ' User Guide & Packages — Full Workspace Audit ', 'cyan');
        CLI::write('==========================================================================', 'cyan');

        $modulesDir = APPPATH . 'Modules';
        $modules    = array_values(array_filter(
            scandir($modulesDir) ?: [],
            static fn (string $d): bool => $d !== '.' && $d !== '..' && is_dir($modulesDir . DIRECTORY_SEPARATOR . $d)
        ));

        // 1. Check .agents/skills/ci4-user-guide reference library & backend micro-card reference links
        $skillDir     = ROOTPATH . '.agents/skills/ci4-user-guide';
        $refFiles     = glob($skillDir . '/references/*.md') ?: [];
        $cardDir      = ROOTPATH . 'docs/guides/04-backend-module';
        $cardIssues   = [];
        $checkedCards = 0;
        $isProdNoDocs = ENVIRONMENT === 'production' && ! is_dir(ROOTPATH . '.agents');
        $hasGuideLib  = is_file($skillDir . '/SKILL.md') && count($refFiles) === 7;
        if (! $isProdNoDocs && is_dir($cardDir)) {
            foreach (glob($cardDir . '/*.md') ?: [] as $cardPath) {
                $checkedCards++;
                $cardName = basename($cardPath);
                $cardSrc  = (string) file_get_contents($cardPath);
                if (str_contains($cardSrc, "\r")) {
                    $cardIssues[] = "{$cardName}: CRLF";
                }
                if ((substr_count(rtrim($cardSrc, "\n"), "\n") + 1) > 48) {
                    $cardIssues[] = "{$cardName}: >48 lines";
                }
                if (! preg_match_all('#\.agents/skills/ci4-user-guide/references/full/([A-Za-z0-9_/-]+\.md)#', $cardSrc, $rm)) {
                    $cardIssues[] = "{$cardName}: missing references/full link";
                } elseif ($hasGuideLib) {
                    foreach (array_unique($rm[1]) as $relRef) {
                        if (! is_file($skillDir . '/references/full/' . $relRef)) {
                            $cardIssues[] = "{$cardName}: missing {$relRef}";
                        }
                    }
                }
            }
        }
        $fullDir       = $skillDir . '/references/full';
        $fullPageCount = 0;
        if (! $isProdNoDocs && is_dir($fullDir)) {
            $fullIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($fullDir, \FilesystemIterator::SKIP_DOTS));
            foreach ($fullIt as $fullFile) {
                if ($fullFile->isFile() && $fullFile->getExtension() === 'md') {
                    $fullPageCount++;
                }
            }
        }
        if ($isProdNoDocs) {
            $check1Pass   = true;
            $check1Detail = 'Üretim ortamı (ENVIRONMENT=production): .agents/ ve docs/ dağıtım dışı (.gitignore) — atlandı';
        } else {
            $check1Pass   = $hasGuideLib && $cardIssues === [];
            $check1Detail = count($refFiles) . " referans dosyası ({$fullPageCount} tam metin resmi sayfa)";
            if ($checkedCards > 0) {
                $check1Detail .= $cardIssues === []
                    ? ", {$checkedCards}/{$checkedCards} backend mikro-kart bağlantısı doğrulandı"
                    : ' | Mikro-kart hatası: ' . implode('; ', $cardIssues);
            }
        }
        $this->record(
            '1. Kalıcı CI4 User Guide & Eklentiler Referans Kütüphanesi (`.agents/skills/ci4-user-guide/`)',
            $check1Pass,
            $check1Detail
        );

        // 2. Check PSR-4 Namespace Compliance (`general/modules.html`)
        $nonModularClasses = [];
        $totalModuleClasses = 0;
        $brokenUseImports   = [];
        foreach ($modules as $mod) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modulesDir . '/' . $mod));
            foreach ($it as $f) {
                if (! $f->isFile() || $f->getExtension() !== 'php') {
                    continue;
                }
                $src = (string) file_get_contents($f->getPathname());
                if (preg_match('/^\s*namespace\s+([^;]+);/m', $src, $ns)
                    && preg_match('/^\s*(?:abstract\s+|final\s+)?(?:class|trait|interface)\s+([A-Za-z0-9_]+)/m', $src, $cl)
                ) {
                    $totalModuleClasses++;
                    $expectedPrefix = 'Modules\\' . $mod . '\\';
                    if (! str_starts_with(trim($ns[1]) . '\\', $expectedPrefix)) {
                        $nonModularClasses[] = trim($ns[1]) . '\\' . $cl[1];
                    }
                }

                if (preg_match_all('/^\s*use\s+(Modules\\\\[A-Za-z0-9_\\\\]+)(?:\s+as\s+[A-Za-z0-9_]+)?\s*;/m', $src, $useMatches)) {
                    foreach ($useMatches[1] as $importedClass) {
                        $importedClass = trim($importedClass);
                        if (! class_exists($importedClass) && ! interface_exists($importedClass) && ! trait_exists($importedClass)) {
                            $relPath            = substr(str_replace('\\', '/', $f->getPathname()), strlen(str_replace('\\', '/', $modulesDir)) + 1);
                            $brokenUseImports[] = "{$relPath} -> {$importedClass}";
                        }
                    }
                }
            }
        }
        $nsAndUseIssues = array_merge($nonModularClasses, $brokenUseImports);
        $this->record(
            '2. PSR-4 Modül Namespace & `use` Import Bütünlüğü (`Modules\\{ModülAdı}\\*` — `general/modules.html`)',
            $nsAndUseIssues === [],
            $nsAndUseIssues === [] ? "{$totalModuleClasses}/{$totalModuleClasses} sınıf ve tüm modül importları uyumlu" : implode(', ', $nsAndUseIssues)
        );

        // 3. Check IncomingRequest & Controller Standards (`incoming/incomingrequest.html`, `incoming/controllers.html`)
        $getVarFiles       = [];
        $superglobalFiles  = [];
        $rawExitHeader     = [];
        $legacyValidate    = [];
        $pkInAllowedFields = [];

        foreach ($modules as $mod) {
            $modPath = $modulesDir . '/' . $mod;
            $it      = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modPath));
            foreach ($it as $f) {
                if (! $f->isFile() || $f->getExtension() !== 'php') {
                    continue;
                }
                $path = str_replace('\\', '/', $f->getPathname());
                $rel  = substr($path, strlen(str_replace('\\', '/', $modulesDir)) + 1);
                $src  = (string) file_get_contents($path);
                $code = $this->stripComments($src);

                if (preg_match('#^[^/]+/(Controllers|Models|Services|Libraries|Handlers)/#', $rel)) {
                    if (str_contains($code, '->getVar(')) {
                        $getVarFiles[] = $rel;
                    }
                    if (preg_match('/\$_(GET|POST|REQUEST|SERVER|FILES|COOKIE|SESSION)\b/', $code, $m)) {
                        $superglobalFiles[] = "{$rel} ({$m[0]})";
                    }
                    if (preg_match('/\b(exit|die)\s*(;|\()/i', $code, $m) || preg_match('/(?<!->)\bheader\s*\(/i', $code, $m)) {
                        $rawExitHeader[] = "{$rel} ({$m[0]})";
                    }
                    if (str_contains($code, '$this->validate(')) {
                        $legacyValidate[] = $rel;
                    }
                } elseif (preg_match('#^[^/]+/Views/#', $rel) && ! str_ends_with($rel, 'error_exception.php')) {
                    if (preg_match('/\$_(GET|POST|REQUEST|SERVER|FILES|COOKIE|SESSION)\b/', $code, $m)) {
                        $superglobalFiles[] = "{$rel} ({$m[0]})";
                    }
                }

                if (preg_match('#^[^/]+/Models/[^/]+\.php$#', $rel)) {
                    if (preg_match('/\$primaryKey\s*=\s*[\'"]([^\'"]+)[\'"]/', $code, $pkMatch)
                        && preg_match('/\$allowedFields\s*=\s*\[([^\]]+)\]/s', $code, $afMatch)
                    ) {
                        $pk      = $pkMatch[1];
                        $afBlock = $afMatch[1];
                        if (preg_match('/[\'"]' . preg_quote($pk, '/') . '[\'"]/', $afBlock)) {
                            $pkInAllowedFields[] = "{$rel} (PK: {$pk})";
                        }
                        foreach (['createdField', 'updatedField', 'deletedField'] as $tf) {
                            if (preg_match('/\$' . $tf . '\s*=\s*[\'"]([^\'"]+)[\'"]/', $code, $tm)) {
                                $tcol = $tm[1];
                                if ($tcol !== '' && preg_match('/[\'"]' . preg_quote($tcol, '/') . '[\'"]/', $afBlock)) {
                                    $pkInAllowedFields[] = "{$rel} ({$tf}: {$tcol})";
                                }
                            }
                        }
                        if (preg_match('/[\'"]([A-Za-z0-9_]*(?:CreatedAt|UpdatedAt|DeletedAt)|created_at|updated_at|deleted_at)[\'"]/', $afBlock, $tsm)) {
                            $pkInAllowedFields[] = "{$rel} (timestamp column in \$allowedFields: {$tsm[1]})";
                        }
                    }
                }
            }
        }

        $this->record(
            '3. Sıfır `$this->request->getVar()` Kullanımı (`incoming/incomingrequest.html#getting-data`)',
            $getVarFiles === [],
            $getVarFiles === [] ? '0 ihlal' : implode(', ', $getVarFiles)
        );
        $this->record(
            '4. Sıfır Ham Süper-Global (`$_GET`, `$_POST`, `$_SERVER`, `$_SESSION`) Kullanımı',
            $superglobalFiles === [],
            $superglobalFiles === [] ? '0 ihlal' : implode(', ', $superglobalFiles)
        );
        $this->record(
            '5. Sıfır Ham `exit` / `die` / `header()` Kullanımı (`outgoing/response.html`)',
            $rawExitHeader === [],
            $rawExitHeader === [] ? '0 ihlal' : implode(', ', $rawExitHeader)
        );
        $this->record(
            '6. Resmi `$this->validateData()` Standardı — Sıfır Eski `$this->validate()` (`incoming/controllers.html`)',
            $legacyValidate === [],
            $legacyValidate === [] ? '0 ihlal' : implode(', ', $legacyValidate)
        );
        $this->record(
            '7. `$allowedFields` İçinde Sıfır Primary Key & Timestamp (`models/model.html#allowedfields`)',
            $pkInAllowedFields === [],
            $pkInAllowedFields === [] ? '0 ihlal' : implode(', ', $pkInAllowedFields)
        );

        // 8. Check Routes, CSRF Filter, Typed Closures & Placeholder Route Ordering (`incoming/routing.html`, `libraries/security.html`)
        $routeConfigViolations = [];
        foreach ($modules as $mod) {
            $rf = $modulesDir . '/' . $mod . '/Config/Routes.php';
            if (is_file($rf)) {
                $rc = (string) file_get_contents($rf);
                if (! str_contains($rc, "'csrf'") && ! str_contains($rc, '"csrf"')) {
                    $routeConfigViolations[] = "{$mod}: CSRF filtresi eksik";
                }
                if (! str_contains($rc, 'declare(strict_types=1);')) {
                    $routeConfigViolations[] = "{$mod}: declare(strict_types=1) eksik";
                }
                if (preg_match('/^\s*namespace\s+/m', $rc)) {
                    $routeConfigViolations[] = "{$mod}: Config/Routes.php içinde namespace tanımı olmamalı";
                }
                if (preg_match('/function\s*\(\s*\$routes\s*\)/', $rc)) {
                    $routeConfigViolations[] = "{$mod}: Config/Routes.php içinde 'static function (RouteCollection \$routes): void' kullanılmalı";
                }
                if (preg_match('/\[\s*\\\\?Modules\\\\[A-Za-z0-9_\\\\]+Controller::class\s*,/', $rc)) {
                    $routeConfigViolations[] = "{$mod}: Config/Routes.php içinde dizi [Controller::class, 'metod'] yerine grup namespace + 'Controller::metod' kullanılmalı";
                }
                if (preg_match_all('/\$routes->group\s*\(\s*[\'"]([^\'"]*)[\'"][^{]*\{(.*?)\}\s*\)\s*;/s', $rc, $gm, PREG_SET_ORDER)) {
                    foreach ($gm as $g) {
                        $groupName = $g[1];
                        $body      = $g[2];
                        if ($groupName !== '' && preg_match('/\$routes->(?:get|post)\s*\(\s*[\'"]\/[\'"]/', $body)) {
                            $routeConfigViolations[] = "{$mod} group '{$groupName}': grup kök rotasında '/' yerine '' kullanılmalı";
                        }
                        if (preg_match_all('/\$routes->(?:get|post|match)\s*\(\s*(?:\[[^\]]+\]\s*,\s*)?[\'"]([^\'"]*)[\'"]/i', $body, $rm)) {
                            $seenCatchAll = null;
                            foreach ($rm[1] as $u) {
                                $trimmed = trim($u, '/');
                                if (in_array($trimmed, ['(:num)', '(:segment)', '(:any)'], true)) {
                                    $seenCatchAll = $trimmed;
                                } elseif ($seenCatchAll !== null && $trimmed !== '') {
                                    $routeConfigViolations[] = "{$mod} group '{$g[1]}': '{$trimmed}' rotası '{$seenCatchAll}' sonrasına konmuş";
                                    break;
                                }
                            }
                        }
                    }
                }
            }
        }
        $routeConfigViolations = array_merge(
            $routeConfigViolations,
            Ci4AuditSecurityAndParityLibrary::auditApiV1RouteThrottleStandards($modulesDir, $modules)
        );
        $this->record(
            '8. Modül Rota Dosyalarında (`Config/Routes.php`) CSRF Filtresi & Rota Sıralaması (`incoming/routing.html`)',
            $routeConfigViolations === [],
            $routeConfigViolations === [] ? count($modules) . '/' . count($modules) . ' modülde CSRF + strict_types + RouteCollection tipi + rota sırası doğrulandı' : implode(', ', $routeConfigViolations)
        );

        // 9. Check Config/{Module,Registrar,Events,Services}.php & Shield AuthGroups Standard (`general/configuration.html#registrars` & Shield)
        $authGroups       = config('AuthGroups');
        $configViolations = Ci4AuditCoreChecksLibrary::auditConfigAndRegistrars($modulesDir, $modules);
        $this->record(
            '9. Resmi `Config/{Module,Registrar}.php` & Shield `AuthGroups` Altın Standardı (`shield.codeigniter.com`)',
            $configViolations === [] && count($authGroups->permissions) >= 20,
            $configViolations === [] ? count($modules) . ' modül Config/ yapısı, anahtar sırası, final Registrar ve ' . count($authGroups->permissions) . ' yetki doğrulandı' : implode(', ', $configViolations)
        );

        // 10. Check Route Handlers Resolution
        $routes = Services::routes();
        $routes->loadRoutes();
        $brokenHandlers = [];
        $checkedRoutes  = 0;
        foreach (['GET', 'POST'] as $verb) {
            foreach ($routes->getRoutes($verb) as $uri => $handler) {
                if (is_string($handler) && preg_match('/^\\\\?(Modules\\\\[A-Za-z0-9_\\\\]+)::([A-Za-z0-9_]+)/', $handler, $m)) {
                    $checkedRoutes++;
                    $cls    = $m[1];
                    $method = $m[2];
                    if (! class_exists($cls) || ! method_exists($cls, $method)) {
                        $brokenHandlers[] = "{$verb} {$uri} -> {$cls}::{$method}";
                    }
                }
            }
        }
        $this->record(
            '10. Tüm Modül Rota Denetleyici Metodlarının Varlık Kontrolü (`incoming/routing.html`)',
            $brokenHandlers === [],
            $brokenHandlers === [] ? "{$checkedRoutes} rota doğrulandı (0 kırık hedef)" : implode(', ', $brokenHandlers)
        );

        // 11. Pure Shield 3-Level Permission Standard ({scope}.{access|view|action}) & Zero Custom Wrapper Inventions
        $shieldViolations = [];
        $coreAllowedPerms = [
            'admin.access',
            'admin.settings',
            'users.manage-admins',
            'users.create',
            'users.edit',
            'users.delete',
            'beta.access',
        ];
        foreach (array_keys($authGroups->permissions) as $permKey) {
            if (in_array($permKey, $coreAllowedPerms, true)) {
                continue;
            }
            if (! preg_match('/^[a-z0-9_]+\.(access|view|action)$/', (string) $permKey)) {
                $shieldViolations[] = "Standart dışı izin adı: {$permKey}";
            }
        }
        $coreAuthSrc = (string) file_get_contents(APPPATH . 'Config/AuthGroups.php');
        if (str_contains($coreAuthSrc, 'legacyMap') || str_contains($coreAuthSrc, 'rolemng.') || str_contains($coreAuthSrc, 'usermng.')) {
            $shieldViolations[] = 'app/Config/AuthGroups.php içinde modüle özel izin adı bulundu';
        }
        $rbacScanDirs = ['Controllers', 'Models', 'Libraries', 'Services', 'Handlers', 'Filters'];
        foreach ($modules as $mod) {
            foreach ($rbacScanDirs as $subDir) {
                $dirPath = $modulesDir . '/' . $mod . '/' . $subDir;
                if (! is_dir($dirPath)) {
                    continue;
                }
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dirPath, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    if (! $f->isFile() || $f->getExtension() !== 'php') {
                        continue;
                    }
                    $file     = $f->getPathname();
                    $codeOnly = $this->stripComments((string) file_get_contents($file));
                    if (preg_match('/function\s+(canAccess\w*|canAction\w*|has\w*Access)\s*\(/i', $codeOnly, $m)) {
                        $shieldViolations[] = str_replace(APPPATH, 'app/', $file) . " ({$m[1]})";
                    }
                }
            }
        }
        $shieldViolations = array_merge(
            $shieldViolations,
            Ci4AuditSecurityAndParityLibrary::auditRbacFailClosedAndTokenScopes($modulesDir, $modules)
        );
        $this->record(
            '11. Saf Shield 3\'lü İzin Standardı (`{kapsam}.{access|view|action}` & Sıfır Özel Sarmalayıcı Metod)',
            $shieldViolations === [],
            $shieldViolations === [] ? '0 ihlal (saf auth()->user()->can() standardı)' : implode(', ', $shieldViolations)
        );

        // 12. Red-Line Core File SHA-256 Integrity Lock (app/Config/**/*.php & app/Controllers/BaseController.php)
        $coreHashes = [
            'app/Config/App.php'                   => 'c03d3f433ee26320a2eb09f3a0fcf816e4522e754d3d4961f0c3c2b8fa9bc2b0',
            'app/Config/Auth.php'                  => '7a9d32bad7672afce92834a3acdaa97cd07df3349f8d27a389699a0fadeebf3d',
            'app/Config/AuthGroups.php'            => 'e844a05b431dc3c37e8126e01f2a2970ced04358cfc19c081f1414ddd0687707',
            'app/Config/Autoload.php'              => '0e43dd93f1ec918d34b0ad9306a1b1a32840615e77d4d1bc9255f2f95b413503',
            'app/Config/Boot/development.php'      => '68c6a987c4b21738ce434abf1d7ccc2d46c2a3a2f5e9c8d73eb2d3999071675c',
            'app/Config/Boot/production.php'       => 'be651b671b8f026b45ea74d318e59688341f19a017866ad347188c86442688c1',
            'app/Config/Boot/testing.php'          => '25b57c066f36be1ec283e488729472c4d448f18d5c58e28aa0d152ad36eb2454',
            'app/Config/Cache.php'                 => 'fa9c20d09c71096583168ad17190ab06246791b4a909a580ad3e720331c6f984',
            'app/Config/Constants.php'             => '32b91d686f4c392ed5f358688edfbe3606ebce8b77cccc460e4659d438fc9104',
            'app/Config/ContentSecurityPolicy.php' => 'b319247f1aee2df85b35ff7170258e3cdb9a417f39ea589e7c963c1562e8bc58',
            'app/Config/Cookie.php'                => '9dd319740cdb5e20a10958995682037984f5a2c91158035e9828ece50c6e45aa',
            'app/Config/Cors.php'                  => 'd2ec38e8bfeb8b75aec83a9d521d875d511722fb627c8f0899a0b0f535b4b314',
            'app/Config/CURLRequest.php'           => '3b4a2489d20ae5efc934362eb4e316b7bd5050cb6c3e1e9d00aa5b87596e3d76',
            'app/Config/Database.php'              => '53badcb4615a84f238cb95dee52e1847b4138b98095fd78fd95aa00a927f81e0',
            'app/Config/DocTypes.php'              => 'e9212a9fcfabab913cf0561103ab5189e622c2aabb13a9607da9e3c5bf5557a1',
            'app/Config/Email.php'                 => '9f3353760ea40e124c6e1dd991743259ee8435c2cd2df985869e0e411bce6f5a',
            'app/Config/Encryption.php'            => 'cc4b097241137702af273e67254eec2df891f4198f76498438460712a0672c89',
            'app/Config/Events.php'                => '7dcab49b49f7f4fc45fca8468f88e47cafe2dd6bac8e1e1787e5a745af9b6b15',
            'app/Config/Exceptions.php'            => '289bd8aafc3208fbd0c57f1814edfd5ee7b2cd4667760a886a026e9ab667c5e8',
            'app/Config/Feature.php'               => '65da74162a88671edc99ff29b50cef2c55fd2c3c3e3d1ad3520ab1f9064932a5',
            'app/Config/Filters.php'               => '6dd9bccba9cbd6f7c23e770e13dfe24ad521461590183bddcf65e6781cb20fad',
            'app/Config/ForeignCharacters.php'     => '5944831f09fe449aaaf670c68ec1124787a0bab65ce99b5d1703a52cab14082d',
            'app/Config/Format.php'                => 'f1ae2168037cf104204f2c9792f6ce092ee5721f472059f64c2f083e2eba657a',
            'app/Config/Generators.php'            => '9fd72ca6975124312457f6d26aead5c424ab2afb3cc4ab1d010f34fd02385d30',
            'app/Config/Honeypot.php'              => 'dd9497285afd25f1b1c312dcc9ccaeb62a3b66e649cba6640e9662016a4b7d23',
            'app/Config/Hostnames.php'             => 'fce2fe1487b8e85d895917c7ba68f2c73cf60aab711a409ee38797001f73d744',
            'app/Config/Images.php'                => 'ae3609c2d8a473844ed17439096201e9eee85cafca585feaae709e03cb780134',
            'app/Config/Kint.php'                  => 'e9515a9bef75f6731f41418ce12fadc0414da21c1d7126cd680351f416b852aa',
            'app/Config/Logger.php'                => 'e2c77f04871c6bd25dfefc8ae31b8d67af631fb5de01fc18996733f0cada4202',
            'app/Config/Migrations.php'            => 'b622532632f574c85d7481e36a937a4faeebadef2b5e3a306e796716a7df21af',
            'app/Config/Mimes.php'                 => 'fd3c376b9cc2f7d8729d9f57683f2779ba8253160ef88e0060f5c10febd5c938',
            'app/Config/Modules.php'               => '7a62eb026450cd949fce53694149cc721299448bf3a45b65873c62711c42c2de',
            'app/Config/Optimize.php'              => '1e3e6d7770b0df28056b1dcee27a89920b2962840af5e438e11fe453bf1643ca',
            'app/Config/Pager.php'                 => 'f662dac48b25a451f2799eb4c174f0a8444e909e7e19e6260cd827ad62c488ff',
            'app/Config/Paths.php'                 => '8e2b730360385cf83ae563566aabf2de6520ef13a55ecdc172502ec4f7e2b0bf',
            'app/Config/Publisher.php'             => '7dcde81c00ce4aab878d24593a9ce06114cc789590dd6f871325612e37589a69',
            'app/Config/Routes.php'                => '9ebffe86e66f3d6dedc87912f5f67414db8f2234764e724e27f2ade133b332c2',
            'app/Config/Routing.php'               => '9fe49163dd93349ac15795d94553f9074e98bcae23e885dfd78f7f09771e6cb6',
            'app/Config/Security.php'              => 'a8c22d7e0a269fce6cb47d41dec3b4c1331d125a163ffe3694bf927cf2911b9f',
            'app/Config/Services.php'              => '102287f4a720d776d7197724dbd9720574112fcd5f6da3f523bb1f8f5fdd1e96',
            'app/Config/Session.php'               => '602d045b8f16c665616a034625ff8cdc587455464b98a251ba4812e77c972039',
            'app/Config/Site.php'                  => 'bbdaa02e595a3896cfbe4149d7207cbed6b39fdcfc89232cac57f8ff016bdf09',
            'app/Config/Tasks.php'                 => '90d44b5c2d7ff69ffc74713bbbe7ece7e3e4d891bea3e9b0db3ee9d9ebe7f49e',
            'app/Config/Toolbar.php'               => '0fa5fb33d1321d23ae8a020305f1ac6e585c49515374bda4a21844e2925e17b0',
            'app/Config/UserAgents.php'            => '7e751ab9964807388af25ae21a3fcbad9ac24be44486ba67e5ecf716a5541974',
            'app/Config/Validation.php'            => 'af775d9dd7574d9fabd41f5c20ff7b772c5d3a1f512c09be864133155a132735',
            'app/Config/View.php'                  => '4854f58e22869ad53e6220d572348c9d84065b25760dc67c4f0b6521c9ecfe67',
            'app/Config/WorkerMode.php'            => 'ade586c3c5cf844363b1a38312b208a56126f7688c6dde71dda787eee6587eef',
            'app/Controllers/BaseController.php'   => 'dfbb8d089d7daaaccbe74b037380ba807a713e1121d3a30e42d82c80fc58a53d',
        ];
        $modifiedCoreFiles = [];
        foreach ($coreHashes as $relCorePath => $expectedHash) {
            $absCorePath = ROOTPATH . $relCorePath;
            if (! is_file($absCorePath) || hash_file('sha256', $absCorePath) !== $expectedHash) {
                $modifiedCoreFiles[] = $relCorePath;
            }
        }
        $this->record(
            '12. Çekirdek Dosya Kilidi (`app/Config/**/*.php` & `BaseController.php` SHA-256 Bütünlük Kilidi)',
            $modifiedCoreFiles === [],
            $modifiedCoreFiles === [] ? count($coreHashes) . '/' . count($coreHashes) . ' çekirdek dosya dokunulmamış (SHA-256 doğrulandı)' : 'İzinsiz değiştirilen çekirdek dosya: ' . implode(', ', $modifiedCoreFiles)
        );

        // 13. Official View Layouts, Partials (`$this->include()`) & Clean View Logic (`outgoing/view_layouts.html`, `outgoing/views.html`)
        $viewAudit      = Ci4AuditCoreChecksLibrary::auditViewArchitecture($modulesDir, $modules);
        $viewViolations = $viewAudit['violations'];
        $totalViewFiles = $viewAudit['totalViewFiles'];
        $this->record(
            '13. Resmi PSR-4 View Namespace (`Modules\\...\\Views\\...`), `$this->include()`, `esc()` & Temiz Şablon Mimarisi',
            $viewViolations === [],
            $viewViolations === [] ? "{$totalViewFiles} View/Partial şablonu %100 uyumlu (PSR-4 namespace, \$this->include(), esc(), 0 DB/Model/Request sorgusu)" : implode(', ', $viewViolations)
        );

        // 14. Official CI4 View & TestResponse DOMParser Verification (`testing/response.html`)
        $domFailures = Ci4AuditManifestValidationLibrary::auditRuntimeDomViews($modulesDir);
        $this->record(
            '14. Resmi `CodeIgniter\\Test\\TestResponse` & `DOMParser` Runtime View Render ve DOM Doğrulaması (`testing/response.html`)',
            $domFailures === [],
            $domFailures === [] ? 'HTML & Vue 3 Dual-Engine şablonları, CSRF meta, tablo/form alanları (`see`, `seeElement`, `seeLink`, `seeInField`, `seeXPath`) doğrulandı' : implode(' | ', $domFailures)
        );

        // 15. Live database schema, model column integrity & ONLY_FULL_GROUP_BY check
        $sqlAuditFailures = Ci4AuditManifestValidationLibrary::auditDatabaseModelsAndColumns($modulesDir, $modules);
        $this->record(
            '15. Canlı DB Şeması, Model Sütun Bütünlüğü, `initialize()` & `ONLY_FULL_GROUP_BY` SQL Denetimi (`models/model.html`, `database/query_builder.html`)',
            $sqlAuditFailures === [],
            $sqlAuditFailures === [] ? 'Tüm Model tablo/PK/allowedFields/sütun referansları canlı DB şemasıyla ve ONLY_FULL_GROUP_BY moduyla %100 uyumlu' : implode(' | ', array_slice($sqlAuditFailures, 0, 5))
        );

        // 16. View include scope check (`outgoing/views.html`, `outgoing/view_layouts.html`)
        $scopeFailures = Ci4AuditManifestValidationLibrary::auditViewIncludeScopes($modulesDir);
        $this->record(
            '16. View `$this->include()` Kapsam Denetimi (partial içinde tanımlanıp çağıran view\'da kullanılan değişken)',
            $scopeFailures === [],
            $scopeFailures === [] ? 'Hiçbir view, include ettiği partial içinde tanımlanan bir değişkeni kendi kapsamında kullanmıyor' : implode(' | ', array_slice($scopeFailures, 0, 5))
        );

        // 17. Official CI4 Validation Architecture Audit (`libraries/validation.html`, `general/configuration.html#registrars`)
        [$valFailures, $valFiles] = Ci4AuditManifestValidationLibrary::auditValidationStandards($modulesDir, $modules);
        $this->record(
            '17. Resmi CI4 Validation & Biblio Altın Standart Mimarisi (`final class`, Sıfır Trait, Tam PHPDoc, `%100` İngilizce Yorum, Yapısal `[\'rules\' => ...]` Dizisi, TR/EN Dil & DB `VARCHAR` Uyumu)',
            $valFailures === [],
            $valFailures === [] ? count($valFiles) . ' Validation sınıfı (`final class`), PHPDoc, TR/EN çevirileri ve DB VARCHAR sınırları %100 Biblio & resmi kılavuz uyumlu' : implode(' | ', array_slice($valFailures, 0, 5))
        );

        // 18. Biblio Gold Standard CRUD Anatomy Lock (POST+Session Forms, csrf_field(), $this->render(), Model Query Encapsulation)
        $crudAnatomyFailures = Ci4AuditBackendLayersLibrary::auditCrudAnatomyStandards($modulesDir, $modules);
        $this->record(
            '18. Biblio CRUD Anatomi Kilidi (`POST + Session` Formlar, `csrf_field()`, `$this->render()` & Model Sorgu Kapsüllemesi)',
            $crudAnatomyFailures === [],
            $crudAnatomyFailures === [] ? '0 method="get" form, 0 eksik csrf_field(), 0 return view(), 0 Controller içi ham Model->db->table() sorgusu' : implode(' | ', array_slice($crudAnatomyFailures, 0, 5))
        );

        // 19. Biblio Gold Standard Language Files Lock (Language/{tr,en,de}/*.php — outgoing/localization.html)
        [$langAuditFailures, $totalLangFiles] = Ci4AuditBackendLayersLibrary::auditLanguageFilesStandards($modulesDir, $modules);
        $this->record(
            '19. Biblio Altın Standart Dil Dosyaları Kilidi (`Language/{tr,en,de}/*.php` — `strict_types`, PHPDoc, TR/EN/DE Anahtar & Sıra Eşitliği, `registrar` Ayırımı)',
            $langAuditFailures === [],
            $langAuditFailures === [] ? "{$totalLangFiles} dil dosyası (" . (int) ($totalLangFiles / 3) . ' TR/EN/DE üçlüsü) %100 Biblio standardında doğrulandı' : implode(' | ', array_slice($langAuditFailures, 0, 5))
        );

        // 20. Biblio Gold Standard Libraries, Services, Handlers & Filters Lock (app/Modules/*/{Libraries,Services,Handlers,Filters})
        [$libAuditFailures, $totalLibFiles] = Ci4AuditBackendLayersLibrary::auditLibrariesStandards($modulesDir, $modules);
        $this->record(
            '20. Biblio Altın Standart Libraries, Services, Handlers & Filters Kilidi (`final class`, `strict_types`, Tam PHPDoc `@param`/`@return`, `%100` İngilizce Yorum, `<780` Satır, `.htaccess` Güvenliği)',
            $libAuditFailures === [],
            $libAuditFailures === [] ? "{$totalLibFiles} Library/Service/Handler/Filter dosyası %100 Biblio standardında doğrulandı" : implode(' | ', array_slice($libAuditFailures, 0, 5))
        );

        // 21. Biblio Gold Standard Standalone Models Lock (app/Modules/*/Models/ — Zero Traits)
        [$modelAuditFailures, $totalModelFiles] = Ci4AuditBackendLayersLibrary::auditModelsStandards($modulesDir, $modules);
        $this->record(
            '21. Biblio Altın Standart Bağımsız `Models/` Kilidi (`final class`, Sıfır Trait, `$protectFields = true`, `strict_types`, Tam PHPDoc `@param`/`@return`, `%100` İngilizce Yorum, `<780` Satır)',
            $modelAuditFailures === [],
            $modelAuditFailures === [] ? "{$totalModelFiles} bağımsız Model sınıfı (`final class`, 0 Trait) %100 Biblio & resmi CI4 Model standardında doğrulandı" : implode(' | ', array_slice($modelAuditFailures, 0, 5))
        );

        // 22. Biblio Gold Standard Database Directory Lock (Migrations/*.php, Seeds/*.php)
        [$dbDirFailures, $dbDirStats] = Ci4AuditDatabaseAndMvcLibrary::auditDatabaseDirectoryStandards($modulesDir, $modules);
        $this->record(
            '22. Biblio Altın Standart `Database/` Kilidi (`Migrations/` & `Seeds/` Saf Forge DDL, `final class`, Sıfır Trait, `: void`, Tam PHPDoc, `%100` İngilizce Yorum)',
            $dbDirFailures === [],
            $dbDirFailures === [] ? "{$dbDirStats['migrations']} Migration ve {$dbDirStats['seeders']} Seeder %100 Biblio & resmi CI4 dbmgmt standardında doğrulandı" : implode(' | ', array_slice($dbDirFailures, 0, 5))
        );

        // 23. Biblio Gold Standard Standalone Controllers/, Views/, Frontend/, Entities/ & Commands/ Lock
        [$ctrlViewFailures, $ctrlViewStats] = Ci4AuditDatabaseAndMvcLibrary::auditControllersViewsEntitiesCommandsStandards($modulesDir, $modules);
        $ctrlViewFailures                   = array_merge(
            $ctrlViewFailures,
            Ci4AuditSecurityAndParityLibrary::auditViewsAndFrontendParity($modulesDir, $modules)
        );
        $this->record(
            '23. Biblio Altın Standart Bağımsız `Controllers/`, `Views/`, `Frontend/`, `Entities/` & `Commands/` Kilidi (`final class`, Sıfır Trait, Sıfır `partials/`, `initController`, Tam PHPDoc/JSDoc, `%100` İngilizce Yorum, `<780` Satır)',
            $ctrlViewFailures === [],
            $ctrlViewFailures === [] ? "{$ctrlViewStats['controllers']} Controller, {$ctrlViewStats['views']} View, {$ctrlViewStats['frontend']} Vue/JS, {$ctrlViewStats['entities']} Entity ve {$ctrlViewStats['commands']} Command %100 Biblio & resmi CI4 standardında doğrulandı" : implode(' | ', array_slice($ctrlViewFailures, 0, 5))
        );

        CLI::write('--------------------------------------------------------------------------', 'cyan');
        if ($this->failed === 0) {
            CLI::write(" SONUÇ: {$this->passed}/{$this->passed} TÜM RESMİ CI4 KILAVUZ KONTROLLERİ GEÇTİ!", 'green');

            return EXIT_SUCCESS;
        }

        CLI::write(" SONUÇ: {$this->passed} geçti, {$this->failed} başarısız.", 'red');

        return EXIT_ERROR;
    }

    /**
     * Prints one check result and updates the pass/fail counters.
     *
     * @param string $label  Check description
     * @param bool   $ok     Whether the check passed
     * @param string $detail Optional detail printed after the label
     *
     * @return void
     */
    private function record(string $label, bool $ok, string $detail = ''): void
    {
        if ($ok) {
            $this->passed++;
            CLI::write(' [PASS] ' . $label . ($detail !== '' ? " — {$detail}" : ''), 'green');
        } else {
            $this->failed++;
            CLI::write(' [FAIL] ' . $label . ($detail !== '' ? " — {$detail}" : ''), 'red');
        }
    }

    /**
     * Returns PHP source without comments, so checks do not match text inside comments.
     *
     * @param string $src PHP source code
     *
     * @return string PHP source code without comments
     */
    private function stripComments(string $src): string
    {
        return Ci4AuditManifestValidationLibrary::stripComments($src);
    }
}
