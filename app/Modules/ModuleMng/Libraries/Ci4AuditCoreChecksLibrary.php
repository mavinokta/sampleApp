<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * Ci4AuditCoreChecksLibrary — Module Configuration & View Architecture Audit Helpers.
 *
 * Extracted from `Ci4GuideAudit` to keep the Spark command well below the file-size ceiling
 * while running Checks #9 (Module/Registrar Config) and #13 (Clean View Architecture).
 */
final class Ci4AuditCoreChecksLibrary
{
    /**
     * Audits Check #9: `Config/{Module,Registrar}.php`, Shield `AuthGroups` permissions,
     * tab handler classes, and Core-vs-Optional module boundaries.
     *
     * @param string       $modulesDir Absolute path to `app/Modules`
     * @param list<string> $modules    Discovered module directory names
     *
     * @return list<string> List of violation messages
     */
    public static function auditConfigAndRegistrars(string $modulesDir, array $modules): array
    {
        $configViolations = [];
        $expectedHeadKeys = ['key', 'name', 'isCore', 'title', 'description', 'installVersion', 'version', 'icon', 'color'];

        foreach ($modules as $mod) {
            $regFile = $modulesDir . '/' . $mod . '/Config/Registrar.php';
            $modFile = $modulesDir . '/' . $mod . '/Config/Module.php';
            if (! is_file($regFile)) {
                $configViolations[] = "{$mod}: Config/Registrar.php eksik";
            } else {
                $regSrc = (string) file_get_contents($regFile);
                if (! preg_match('/\bfinal\s+class\s+Registrar\b/', $regSrc)) {
                    $configViolations[] = "{$mod}: Registrar 'final class Registrar' olmalı";
                }
                $regCode = Ci4AuditManifestValidationLibrary::stripComments($regSrc);
                if (preg_match('/\blang\s*\(/i', $regCode)) {
                    $configViolations[] = "{$mod}: Config/Registrar.php içinde erken lang() çağrısı yasaktır; 'Bundle.registrar.anahtar' nokta sözdizimi kullanılmalıdır";
                }
                $regData = (\Closure::bind(static fn () => \call_user_func(["Modules\\{$mod}\\Config\\Registrar", 'AuthGroups']), null))();
                $byScope = [];
                foreach ((array) ($regData['permissions'] ?? []) as $pk => $pDesc) {
                    $pkStr   = (string) $pk;
                    $descStr = is_string($pDesc) ? trim($pDesc) : '';
                    if (! ModulePermissionMetaLibrary::isDeferredRegistrarKey($descStr)) {
                        $configViolations[] = "{$mod}: Registrar '{$pkStr}' açıklaması 'Bundle.registrar.anahtar' nokta sözdizimi olmalı";
                    } elseif (lang($descStr) === $descStr) {
                        $configViolations[] = "{$mod}: Registrar '{$pkStr}' dil anahtarı ('{$descStr}') dil dosyasında bulunamadı";
                    }
                    [$sc, $ac]      = explode('.', $pkStr, 2);
                    $byScope[$sc][] = $ac;
                }
                foreach ((array) ($regData['groups'] ?? []) as $gk => $gMeta) {
                    if (! is_array($gMeta)) {
                        continue;
                    }
                    foreach (['title', 'description'] as $gField) {
                        $gVal = is_string($gMeta[$gField] ?? null) ? trim($gMeta[$gField]) : '';
                        if (! ModulePermissionMetaLibrary::isDeferredRegistrarKey($gVal)) {
                            $configViolations[] = "{$mod}: Registrar groups['{$gk}']['{$gField}'] 'Bundle.registrar.anahtar' nokta sözdizimi olmalı";
                        } elseif (lang($gVal) === $gVal) {
                            $configViolations[] = "{$mod}: Registrar groups['{$gk}']['{$gField}'] dil anahtarı ('{$gVal}') dil dosyasında bulunamadı";
                        }
                    }
                }
                foreach ($byScope as $sc => $acts) {
                    if ($acts !== ['access', 'view', 'action']) {
                        $configViolations[] = "{$mod}: Registrar '{$sc}.*' izin sırası access->view->action olmalı";
                    }
                }
                $configViolations = array_merge(
                    $configViolations,
                    Ci4AuditSecurityAndParityLibrary::auditRegistrarFilterBindings($regSrc, $mod)
                );
            }

            if (is_dir($modulesDir . '/' . $mod . '/AddTabs')) {
                $configViolations[] = "{$mod}: Eski AddTabs/ klasörü yasak (Config/Module.php + Controllers/*Tab*Controller.php + Views/addtabs/* + Frontend/views/*Tab*.vue kullanılmalı)";
            }

            if (is_file($modFile)) {
                $modSrc  = (string) file_get_contents($modFile);
                $modData = include $modFile;
                if (array_slice(array_keys((array) $modData), 0, 9) !== $expectedHeadKeys) {
                    $configViolations[] = "{$mod}: Config/Module.php ilk 9 anahtar sırası (" . implode(',', $expectedHeadKeys) . ') olmalı';
                }
                if (isset($modData['auth']['permissions']) || isset($modData['auth']['matrix'])) {
                    $configViolations[] = "{$mod}: Config/Module.php içinde mükerrer auth.permissions/matrix olmamalı (Registrar kullanılmalı)";
                }
                if (! empty($modData['landing']['view']) && ! str_starts_with((string) $modData['landing']['view'], "Modules\\{$mod}\\Views\\")) {
                    $configViolations[] = "{$mod}: Config/Module.php landing.view PSR-4 namespace olmalı";
                }
                if (preg_match('/[\'"](?:seeder|handler)[\'"]\s*=>\s*[\'"]Modules\\\\/i', $modSrc)) {
                    $configViolations[] = "{$mod}: Config/Module.php içinde ::class yerine string sınıf adı kullanılmış";
                }
                if (preg_match('/^\s*[\'"]icon[\'"]\s*=>\s*[\'"](?!pi\s+pi-)([^\'"]+)[\'"]/m', $modSrc, $im)) {
                    $configViolations[] = "{$mod}: Config/Module.php üst 'icon' PrimeIcons ('pi pi-*') olmalı ('{$im[1]}')";
                }
                foreach (['dashboardTabs', 'profileTabs', 'usermngTabs', 'usermenuTabs'] as $tabGroupKey) {
                    foreach ((array) ($modData[$tabGroupKey] ?? []) as $tabDef) {
                        if (! is_array($tabDef)) {
                            continue;
                        }
                        $tHandler = (string) ($tabDef['handler'] ?? '');
                        if ($tHandler !== '' && (! class_exists($tHandler) || ! str_contains($tHandler, "\\Controllers\\") || ! str_ends_with($tHandler, 'Controller'))) {
                            $configViolations[] = "{$mod}: Config/Module.php {$tabGroupKey} handler '{$tHandler}' geçerli bir Controllers/*Tab*Controller sınıfı olmalı";
                        }
                        $tVue = (string) ($tabDef['vueComponent'] ?? '');
                        if ($tVue !== '' && ! is_file($modulesDir . '/' . $mod . '/Frontend/views/' . $tVue . '.vue')) {
                            $configViolations[] = "{$mod}: Config/Module.php {$tabGroupKey} vueComponent '{$tVue}.vue' Frontend/views/ altında bulunamadı";
                        }
                    }
                }
            }

            foreach (glob($modulesDir . '/' . $mod . '/Config/*.php') ?: [] as $cf) {
                $cfSrc = (string) file_get_contents($cf);
                if (! str_contains($cfSrc, 'declare(strict_types=1);')) {
                    $configViolations[] = $mod . '/Config/' . basename($cf) . ': declare(strict_types=1) eksik';
                }
            }
        }

        return array_merge(
            $configViolations,
            self::auditCrossModuleFilterCollisions($modules),
            self::auditDuplicateSeederRegistrations($modulesDir, $modules),
            self::auditRegistrarPropertyContracts($modulesDir, $modules),
            self::auditCoreRuntimeSecurityContracts($modulesDir),
            Ci4AuditSecurityAndParityLibrary::auditCoreOptionalBoundaries($modulesDir, $modules)
        );
    }

    /**
     * Prevents duplicate seeder execution when a module declares a seeder class in `Config/Module.php`
     * (`seeder` / `seeders`) AND also invokes the same seeder class inside `Config/Events.php` (`module.sql_synced`).
     *
     * @param string       $modulesDir Absolute path to `app/Modules`
     * @param list<string> $modules    Discovered module directory names
     *
     * @return list<string> List of duplicate-seeder violation messages
     */
    private static function auditDuplicateSeederRegistrations(string $modulesDir, array $modules): array
    {
        $failures = [];

        foreach ($modules as $mod) {
            $modFile    = $modulesDir . '/' . $mod . '/Config/Module.php';
            $eventsFile = $modulesDir . '/' . $mod . '/Config/Events.php';
            if (! is_file($modFile) || ! is_file($eventsFile)) {
                continue;
            }

            $modData = include $modFile;
            if (! is_array($modData)) {
                continue;
            }

            $declaredSeeders = [];
            if (! empty($modData['seeder']) && is_string($modData['seeder'])) {
                $declaredSeeders[] = $modData['seeder'];
            }
            foreach ((array) ($modData['seeders'] ?? []) as $seederClass) {
                if (is_string($seederClass) && $seederClass !== '') {
                    $declaredSeeders[] = $seederClass;
                }
            }
            if ($declaredSeeders === []) {
                continue;
            }

            $eventsCode = Ci4AuditManifestValidationLibrary::stripComments((string) file_get_contents($eventsFile));
            if (! str_contains($eventsCode, 'module.sql_synced')) {
                continue;
            }

            $modKey = (string) ($modData['key'] ?? strtolower($mod));
            if (preg_match('/\$moduleKey\s*===\s*[\'"]' . preg_quote($modKey, '/') . '[\'"][^\{]*\{\s*return\s*;/s', $eventsCode)) {
                continue;
            }

            foreach (array_unique($declaredSeeders) as $seederFqcn) {
                $parts     = explode('\\', ltrim($seederFqcn, '\\'));
                $shortName = (string) end($parts);
                if ($shortName === '') {
                    continue;
                }
                if (preg_match('/->call\s*\([^;\)]*' . preg_quote($shortName, '/') . '/i', $eventsCode)) {
                    $failures[] = "{$mod}: Çift seeder çalıştırması — '{$shortName}' hem Config/Module.php hem Config/Events.php (module.sql_synced) içinde çağrılıyor";
                }
            }
        }

        return $failures;
    }

    /**
     * Verifies every `Config/Registrar.php` method targets an existing Config class, returns only real properties,
     * avoids redundant scalar overrides identical to stock `app/Config/*` defaults, and avoids dead `setting('Site.*')`
     * lookups inside `Registrar::Auth()`.
     *
     * @param string       $modulesDir Absolute path to `app/Modules`
     * @param list<string> $modules    Discovered module directory names
     *
     * @return list<string> List of registrar contract violation messages
     */
    private static function auditRegistrarPropertyContracts(string $modulesDir, array $modules): array
    {
        $failures       = [];
        $configPrefixes = [
            'Config\\',
            'CodeIgniter\\Shield\\Config\\',
            'CodeIgniter\\Settings\\Config\\',
            'CodeIgniter\\Queue\\Config\\',
        ];

        foreach ($modules as $mod) {
            $regClass = "Modules\\{$mod}\\Config\\Registrar";
            if (! class_exists($regClass)) {
                continue;
            }

            $regRef = new \ReflectionClass($regClass);
            foreach ($regRef->getMethods(\ReflectionMethod::IS_PUBLIC | \ReflectionMethod::IS_STATIC) as $method) {
                $methodName = $method->getName();
                if (str_starts_with($methodName, '__')) {
                    continue;
                }

                $targetClass = null;
                foreach ($configPrefixes as $prefix) {
                    if (class_exists($prefix . $methodName)) {
                        $targetClass = $prefix . $methodName;
                        break;
                    }
                }
                if ($targetClass === null) {
                    $failures[] = "{$mod}: Registrar::{$methodName}() için hedef Config sınıfı bulunamadı";
                    continue;
                }

                $returned = $regClass::{$methodName}();
                if (! is_array($returned)) {
                    $failures[] = "{$mod}: Registrar::{$methodName}() dizi döndürmelidir";
                    continue;
                }

                $targetRef     = new \ReflectionClass($targetClass);
                $stockDefaults = $targetRef->getDefaultProperties();

                foreach ($returned as $propKey => $propVal) {
                    $propName = (string) $propKey;
                    if (! $targetRef->hasProperty($propName)) {
                        $failures[] = "{$mod}: Registrar::{$methodName}() tanımsız özellik döndürüyor ('{$propName}')";
                        continue;
                    }
                    if (
                        array_key_exists($propName, $stockDefaults)
                        && (is_scalar($propVal) || $propVal === null)
                        && $propVal === $stockDefaults[$propName]
                    ) {
                        $failures[] = "{$mod}: Registrar::{$methodName}() stok varsayılanla birebir aynı gereksiz değer döndürüyor ('{$propName}')";
                    }
                }
            }

            $regFile = $modulesDir . '/' . $mod . '/Config/Registrar.php';
            if (is_file($regFile) && method_exists($regClass, 'Auth')) {
                $regCode = Ci4AuditManifestValidationLibrary::stripComments((string) file_get_contents($regFile));
                if (preg_match('/function\s+Auth\s*\([^)]*\)[^{]*\{(.*?)\n    \}/s', $regCode, $authMatch)) {
                    if (preg_match('/setting\s*\(\s*[\'"]Site\./', $authMatch[1])) {
                        $failures[] = "{$mod}: Registrar::Auth() içinde gereksiz setting('Site.*') çağrısı yasak (resmi setting('Auth.*') kullanılmalı)";
                    }
                }
            }
        }

        return $failures;
    }

    /**
     * Verifies core runtime security contracts: official `Config\Routing::$override404`,
     * `$required` before/after security filter placement (`core_runtime`, `ip_guard`, `csp_guard`, `secureheaders`),
     * and subfolder-safe CSP `report-uri` (`site_url('csp-report')`) in `CspPolicyLibrary::configureNativeCsp()`.
     *
     * @param string $modulesDir Absolute path to `app/Modules`
     *
     * @return list<string> List of runtime security contract violation messages
     */
    private static function auditCoreRuntimeSecurityContracts(string $modulesDir): array
    {
        $failures = [];

        $routing     = config('Routing');
        $override404 = is_string($routing->override404 ?? null) ? trim($routing->override404) : '';
        if ($override404 === '' || ! str_contains($override404, '::')) {
            $failures[] = 'Routing::$override404 tanımlı değil (404 yanıtlarında $required[after] güvenlik başlıkları için zorunlu)';
        } else {
            [$cls404, $method404] = explode('::', $override404, 2);
            if (! class_exists($cls404) || ! method_exists($cls404, $method404)) {
                $failures[] = "Routing::\$override404 hedefi bulunamadı ('{$override404}')";
            }
        }

        $filters   = config('Filters');
        $reqBefore = (array) ($filters->required['before'] ?? []);
        $reqAfter  = (array) ($filters->required['after'] ?? []);

        foreach (['ip_guard', 'core_runtime', 'csp_guard'] as $reqFilter) {
            if (! in_array($reqFilter, $reqBefore, true)) {
                $failures[] = "Filters::\$required['before'] içinde '{$reqFilter}' eksik";
            }
        }
        $ipGuardIdx     = array_search('ip_guard', $reqBefore, true);
        $coreRuntimeIdx = array_search('core_runtime', $reqBefore, true);
        if ($ipGuardIdx !== false && $coreRuntimeIdx !== false && $ipGuardIdx > $coreRuntimeIdx) {
            $failures[] = "Filters::\$required['before'] içinde 'ip_guard' filtresi 'core_runtime' öncesinde yer almalıdır";
        }
        foreach (['secureheaders', 'csp_guard', 'ip_guard'] as $reqFilter) {
            if (! in_array($reqFilter, $reqAfter, true)) {
                $failures[] = "Filters::\$required['after'] içinde '{$reqFilter}' eksik";
            }
        }

        $cspLibFile = $modulesDir . '/SettingsMng/Libraries/CspPolicyLibrary.php';
        if (is_file($cspLibFile)) {
            $cspCode = Ci4AuditManifestValidationLibrary::stripComments((string) file_get_contents($cspLibFile));
            if (! preg_match('/setReportURI\s*\(\s*site_url\s*\(\s*[\'"]csp-report[\'"]\s*\)\s*\)/', $cspCode)) {
                $failures[] = "SettingsMng/Libraries/CspPolicyLibrary.php: configureNativeCsp() içinde alt-klasör güvenli setReportURI(site_url('csp-report')) eksik";
            }
        }

        return $failures;
    }

    /**
     * Prevents cross-module 2D array overwrites in `Config\Filters` (`globals`, `methods`,
     * and identical keys in `filters`) caused by CI4's shallow `BaseConfig::registerProperties()` merge.
     *
     * @param list<string> $modules Discovered module directory names
     *
     * @return list<string> List of collision violation messages
     */
    private static function auditCrossModuleFilterCollisions(array $modules): array
    {
        $failures       = [];
        $globalsOwners  = [];
        $methodOwners   = [];
        $filterOwners   = [];

        foreach ($modules as $mod) {
            $regClass = "Modules\\{$mod}\\Config\\Registrar";
            if (! class_exists($regClass) || ! method_exists($regClass, 'Filters')) {
                continue;
            }

            $filterData = (array) $regClass::Filters();
            if (! empty($filterData['globals'])) {
                $globalsOwners[] = $mod;
            }

            foreach (array_keys((array) ($filterData['methods'] ?? [])) as $httpMethod) {
                $methodOwners[(string) $httpMethod][] = $mod;
            }

            foreach (array_keys((array) ($filterData['filters'] ?? [])) as $filterAlias) {
                $filterOwners[(string) $filterAlias][] = $mod;
            }
        }

        if (count($globalsOwners) > 1) {
            $failures[] = 'Filters() globals çakışması (' . implode(', ', $globalsOwners) . '): Yalnızca SettingsMng globals tanımlayabilir';
        }
        foreach ($methodOwners as $methodKey => $owners) {
            if (count($owners) > 1) {
                $failures[] = "Filters() methods['{$methodKey}'] çakışması (" . implode(', ', $owners) . '): Modüller aynı HTTP method anahtarını paylaşamaz';
            }
        }
        foreach ($filterOwners as $aliasKey => $owners) {
            if (count($owners) > 1) {
                $failures[] = "Filters() filters['{$aliasKey}'] çakışması (" . implode(', ', $owners) . '): İkinci modül birincisini ezer; çoklu sınıf alias veya ayrı alias kullanılmalı';
            }
        }

        return $failures;
    }

    /**
     * Audits Check #13: PSR-4 view namespaces, `$this->include()`, `esc()`, and clean presentation logic.
     *
     * @param string       $modulesDir Absolute path to `app/Modules`
     * @param list<string> $modules    Discovered module directory names
     *
     * @return array{violations: list<string>, totalViewFiles: int}
     */
    public static function auditViewArchitecture(string $modulesDir, array $modules): array
    {
        $viewViolations = [];
        $totalViewFiles = 0;

        foreach ($modules as $mod) {
            $modPath = $modulesDir . '/' . $mod;
            $it      = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modPath));
            foreach ($it as $f) {
                if (! $f->isFile() || $f->getExtension() !== 'php') {
                    continue;
                }
                $path = str_replace('\\', '/', $f->getPathname());
                $rel  = substr($path, strlen(str_replace('\\', '/', $modulesDir)) + 1);
                if (! str_contains($rel, '/Views/')
                    || str_contains($rel, '/Views/errors/cli/')
                    || str_ends_with($rel, '/Views/errors/html/error_exception.php')
                ) {
                    continue;
                }
                $totalViewFiles++;
                $src  = (string) file_get_contents($path);
                $code = Ci4AuditManifestValidationLibrary::stripComments($src);

                $isHtmlErrorView = str_contains($rel, '/Views/errors/html/');
                if ($isHtmlErrorView) {
                    if (preg_match('/\$this->(?:include|setData|extend)\s*\(/', $code)) {
                        $viewViolations[] = "{$rel} (Hata şablonları ExceptionHandler bağlamında çalıştığı için \$this->include()/setData()/extend() yerine view() kullanılmalıdır)";
                    }
                } elseif (preg_match('/(?<!->)\bview\s*\(/', $code)) {
                    $viewViolations[] = "{$rel} (view() yerine \$this->include() kullanılmalı)";
                }
                if (preg_match('/\b(db_connect|Database::connect|file_get_contents|htmlspecialchars|extract|addslashes)\s*\(/', $code, $m)) {
                    $viewViolations[] = "{$rel} (View içinde {$m[1]}() çağrısı yasak)";
                }
                if (preg_match('/\b(new\s+\\\\?Modules\\\\\w+\\\\Models\\\\|\\\\?Modules\\\\\w+\\\\Controllers\\\\|BiblioImageStorage::|ProfileImageStorage::|service\s*\(\s*[\'"]request[\'"]\s*\)|ModuleManager::)/', $code, $m)) {
                    $viewViolations[] = "{$rel} (View içinde doğrudan Model/Controller/Storage/Request/ModuleManager çağrısı yasak: " . trim($m[0]) . ')';
                }
                if (basename($path) === 'content.php' && str_contains($code, 'id="app"')) {
                    $viewViolations[] = "{$rel} (content.php içinde mükerrer <div id=\"app\"> yasak; layout/tailwind.php zaten #app kapsayıcısını sağlar)";
                }
                if (preg_match_all('/\$c\d+\b/', $code, $cMatches)) {
                    foreach (array_unique($cMatches[0]) as $cVar) {
                        if (! preg_match('/' . preg_quote($cVar, '/') . '\s*=/', $code)) {
                            $viewViolations[] = "{$rel} (Tanımsız kısayol değişkeni: {$cVar})";
                        }
                    }
                }
                if (preg_match_all('/->(?:extend|include)\s*\(\s*[\'"]([^\'"]+)[\'"]/', $code, $nsMatches)) {
                    foreach ($nsMatches[1] as $viewArg) {
                        if (! str_contains($viewArg, '\\')) {
                            $viewViolations[] = "{$rel} (PSR-4 View namespace eksik: {$viewArg})";
                        }
                    }
                }
                if (preg_match('/\bstyle\s*=\s*[\'"][^\'"]+[\'"]/', $code)) {
                    $viewViolations[] = "{$rel} (Inline style=\"...\" yasak; Tailwind veya x-cloak kullanılmalı)";
                }
                if (preg_match('/\bselect-none\b/', $code)) {
                    $viewViolations[] = "{$rel} (select-none yasak; mavi metin seçimi tüm alanlarda açık olmalı)";
                }
                if (! str_contains($rel, '/Views/errors/') && preg_match('/\b(alert|confirm)\s*\(/', $code, $m)) {
                    $viewViolations[] = "{$rel} (Ham tarayıcı {$m[1]}() çağrısı yasak; Modal veya Toast kullanılmalı)";
                }
                if (! str_contains($rel, '/landing/') && preg_match('/section\(\s*[\'"]title[\'"]\s*\).*?-\s*(Farma-Web|Medlax)\b/i', $code, $m)) {
                    $viewViolations[] = "{$rel} (Sabit '- {$m[1]}' başlığı yasak; \$siteTitle kullanılmalı)";
                }
                if (! str_contains($rel, '/Views/pager/') && preg_match('/\$pager->links\s*\(\s*\)/', $code)) {
                    $viewViolations[] = "{$rel} (\$pager->links('default', 'tailwind') kullanılmalı)";
                }
                if (basename($path) === 'index.php' && ! str_contains($rel, '/landing/')) {
                    if (preg_match('/<script\b/i', $code)) {
                        $viewViolations[] = "{$rel} (index.php içinde <script> bloğu yasak; script.php veya x-data kullanılmalı)";
                    }
                }
                $secCount    = preg_match_all('/->section\s*\(/', $code);
                $endSecCount = preg_match_all('/->endSection\s*\(/', $code);
                if ($secCount !== $endSecCount) {
                    $viewViolations[] = "{$rel} (Dengesiz section/endSection: {$secCount} section vs {$endSecCount} endSection)";
                }
                if (! $isHtmlErrorView) {
                    $viewViolations = array_merge(
                        $viewViolations,
                        Ci4AuditSecurityAndParityLibrary::auditViewEscapingStandards($rel, $src)
                    );
                    if (in_array($mod, ['ThemeMng', 'UserMng', 'RoleMng', 'Profile', 'LegalMng', 'MenuMng', 'ModuleMng', 'SettingsMng'], true)
                        && preg_match('/<\?=\s*(site_url|base_url|url_to)\s*\(/', $code)
                    ) {
                        $viewViolations[] = "{$rel} (Çekirdek View içinde esc() olmadan ham site_url()/base_url()/url_to() çıktısı yasak — VW-03)";
                    }
                }
            }
        }

        return [
            'violations'     => $viewViolations,
            'totalViewFiles' => $totalViewFiles,
        ];
    }

    /**
     * Audits a module `Commands/*.php` class against Official CI4 `BaseCommand` contracts (`cli_commands.md`),
     * `DOC-01`/`DOC-04`/`DOC-06` hygiene, and core-module `$usage` / PHPDoc gates.
     *
     * @param string $mod      Module directory name
     * @param string $relPath  Module-relative file path
     * @param string $src      Raw PHP source
     * @param string $codeOnly Comment-stripped PHP source
     *
     * @return list<string>
     */
    public static function auditCommandClassStandards(string $mod, string $relPath, string $src, string $codeOnly): array
    {
        $failures = [];
        if (! preg_match('/^\s*namespace\s+([^;]+);/m', $src, $cNs) || ! preg_match('/^\s*final\s+class\s+([A-Za-z0-9_]+)/m', $src, $cCl)) {
            return $failures;
        }

        $cFqcn = trim($cNs[1]) . '\\' . trim($cCl[1]);
        if (! class_exists($cFqcn)) {
            return $failures;
        }

        $cRef   = new \ReflectionClass($cFqcn);
        $isCore = in_array($mod, ModuleManager::REQUIRED_CORE_MODULES, true);

        if (! $cRef->isSubclassOf(\CodeIgniter\CLI\BaseCommand::class)) {
            $failures[] = "{$relPath}: 'CodeIgniter\\CLI\\BaseCommand' sınıfını genişletmeli";
        }
        if ($cRef->getTraitNames() !== []) {
            $failures[] = "{$relPath}: Command sınıflarında Trait kullanımı yasaktır";
        }
        if ($cRef->getDocComment() === false) {
            $failures[] = "{$relPath}: Sınıf PHPDoc bloğu eksik";
        }

        $defaults = $cRef->getDefaultProperties();
        if (trim((string) ($defaults['group'] ?? '')) === '' || trim((string) ($defaults['name'] ?? '')) === '' || trim((string) ($defaults['description'] ?? '')) === '') {
            $failures[] = "{$relPath}: \$group, \$name ve \$description boş olamaz (cli_commands.md)";
        }
        if ($isCore && trim((string) ($defaults['usage'] ?? '')) === '') {
            $failures[] = "{$relPath}: Çekirdek Command sınıfında \$usage tanımlı olmalı (cli_commands.md)";
        }

        foreach ($cRef->getProperties() as $cp) {
            if ($cp->getDeclaringClass()->getName() !== $cFqcn) {
                continue;
            }
            $pName = $cp->getName();
            if (in_array($pName, ['arguments', 'options'], true) && ($defaults[$pName] ?? null) === []) {
                $failures[] = "{$relPath}: Üst sınıfta zaten boş olan '\${$pName} = []' tekrar tanımlanmamalı (DOC-06)";
            }
            if ($isCore && ($cp->getDocComment() === false || ! str_contains((string) $cp->getDocComment(), '@var'))) {
                $failures[] = "{$relPath}::\${$pName}: PHPDoc içinde @var etiketi eksik";
            }
        }

        foreach ($cRef->getMethods() as $cm) {
            if ($cm->getDeclaringClass()->getName() !== $cFqcn) {
                continue;
            }
            $mName = $cm->getName();
            if ($mName === '__construct') {
                $failures[] = "{$relPath}: BaseCommand::__construct() geçersiz kılınmamalı";
            }
            if ($mName === 'run') {
                $rt = $cm->getReturnType();
                if (! ($rt instanceof \ReflectionNamedType) || $rt->getName() !== 'int') {
                    $failures[] = "{$relPath}::run(): Dönüş tipi ': int' (EXIT_SUCCESS / EXIT_ERROR) olmalı";
                }
            }
            if (($cm->isPrivate() || $cm->isProtected()) && ! preg_match('/\$this->' . preg_quote($mName, '/') . '\s*\(|self::' . preg_quote($mName, '/') . '\s*\(/', $codeOnly)) {
                $failures[] = "{$relPath}::{$mName}(): Hiç çağrılmayan private/protected metot (ölü kod)";
            }
            if ($isCore) {
                $mDoc = $cm->getDocComment();
                if ($mDoc === false || ! str_contains($mDoc, '@return')) {
                    $failures[] = "{$relPath}::{$mName}(): Metot PHPDoc / @return eksik";
                }
                foreach ($cm->getParameters() as $mp) {
                    if ($mDoc !== false && ! preg_match('/@param\s+[^\n]*\$' . preg_quote($mp->getName(), '/') . '\b/', $mDoc)) {
                        $failures[] = "{$relPath}::{$mName}(): '\${$mp->getName()}' için @param eksik";
                    }
                }
            }
        }

        return $failures;
    }

    /**
     * Audits core module `Controllers/*.php` against safe JSON parsing, CWE-601 redirect safety,
     * `DOC-07` nested-ternary limits, and `DOC-01` constant/property `@var` docblocks.
     *
     * @param string $mod      Module directory name
     * @param string $relPath  Module-relative file path
     * @param string $src      Raw PHP source
     * @param string $codeOnly Comment-stripped PHP source
     *
     * @return list<string>
     */
    public static function auditCoreControllerStandards(string $mod, string $relPath, string $src, string $codeOnly): array
    {
        if (! in_array($mod, ModuleManager::REQUIRED_CORE_MODULES, true)) {
            return [];
        }

        $failures = [];
        if ($relPath !== 'ThemeMng/Controllers/WebBaseController.php' && str_contains($codeOnly, '->getJSON(')) {
            $failures[] = "{$relPath}: Ham \$this->request->getJSON() yasak; WebBaseController::readJsonOrPostPayload() kullanılmalı";
        }
        if (str_contains($codeOnly, 'redirect()->back(')) {
            $failures[] = "{$relPath}: CWE-601 riski nedeniyle ham redirect()->back() yasak; deterministik site_url() veya safeRedirectBack() kullanılmalı";
        }
        foreach (preg_split('/\R/', $codeOnly) ?: [] as $lnIdx => $line) {
            if (preg_match('/\?[^?:]+\:[^;]*\?[^?:]+\:/', $line)) {
                $failures[] = "{$relPath} (satır " . ($lnIdx + 1) . '): İç içe ternary zinciri yasaktır (DOC-07)';
                break;
            }
        }

        return $failures;
    }
}
