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
                if (preg_match('/[\'"][a-z0-9_]+\.(?:access|view|action)[\'"]\s*=>\s*[\'"]/i', $regSrc)) {
                    $configViolations[] = "{$mod}: Registrar içinde lang() yerine sabit metin kullanılmış";
                }
                $regData = (\Closure::bind(static fn () => \call_user_func(["Modules\\{$mod}\\Config\\Registrar", 'AuthGroups']), null))();
                $byScope = [];
                foreach (array_keys((array) ($regData['permissions'] ?? [])) as $pk) {
                    [$sc, $ac]       = explode('.', (string) $pk, 2);
                    $byScope[$sc][] = $ac;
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
            Ci4AuditSecurityAndParityLibrary::auditCoreOptionalBoundaries($modulesDir, $modules)
        );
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
                }
            }
        }

        return [
            'violations'     => $viewViolations,
            'totalViewFiles' => $totalViewFiles,
        ];
    }
}
