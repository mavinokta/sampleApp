<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * Ci4AuditDatabaseAndMvcLibrary
 *
 * Helper audit library for `php spark ci4:audit` (`Ci4GuideAudit`) covering:
 * - Check #22: `Database/` directory standards (`schema.sql`, `Migrations/*.php`, `Seeds/*.php`)
 * - Check #23: `Controllers/`, `Views/`, `Frontend/`, `Entities/`, and `Commands/` Gold Standard checks
 */
final class Ci4AuditDatabaseAndMvcLibrary
{
    /**
     * Check #22: Enforces the Official CI4 & Biblio Gold Standard across all module `Database/` directories
     * (`Database/Migrations/*.php`, `Database/Seeds/*.php`):
     * - Modules with non-empty `tables` in `Config/Module.php` must define `Database/Migrations/*.php`
     * - Zero `Database/install.sql` files and zero `Database/schema.sql` files
     * - `Migrations/*.php` & `Seeds/*.php`: LF line endings, `declare(strict_types=1);`, `< 780` lines / `< 44,500` bytes,
     *   standalone `final class` extending `Migration` or `Seeder` with zero traits, `: void` return types on
     *   `up()`/`down()`/`run()`, complete class & method PHPDoc (`@param`, `@return`), and 100% English comments.
     *
     * @param string       $modulesDir Absolute path to `app/Modules`
     * @param list<string> $modules    Active module directory names
     *
     * @return array{0: list<string>, 1: array{migrations: int, seeders: int}}
     */
    public static function auditDatabaseDirectoryStandards(string $modulesDir, array $modules): array
    {
        $failures = [];
        $stats    = ['migrations' => 0, 'seeders' => 0];

        foreach ($modules as $mod) {
            $modDir    = $modulesDir . '/' . $mod;
            $dbDir     = $modDir . '/Database';
            $modCfg    = is_file($modDir . '/Config/Module.php') ? (array) (include $modDir . '/Config/Module.php') : [];
            $modTables = array_values(array_filter((array) ($modCfg['tables'] ?? []), 'is_string'));

            if ($modTables === []) {
                if (is_dir($dbDir)) {
                    $failures[] = "{$mod}/Database: Tablosu olmayan modülde Database/ klasörü bulunmamalı";
                }
                continue;
            }

            if (is_file($dbDir . '/install.sql')) {
                $failures[] = "{$mod}/Database/install.sql: Eski install.sql dosyası yasaktır; yalnızca saf CI4 Migrations/ + Seeds/ kullanılmalı";
            }

            if (is_file($dbDir . '/schema.sql')) {
                $failures[] = "{$mod}/Database/schema.sql: Saf CI4 standardında ölü schema.sql dosyası kaldırılmalı; yalnızca Migrations/ + Seeds/ kullanılmalı";
            }

            // Validate Database/Migrations/*.php and Database/Seeds/*.php
            $migFiles  = glob($dbDir . '/Migrations/*.php') ?: [];
            $seedFiles = glob($dbDir . '/Seeds/*.php') ?: [];

            if ($migFiles === []) {
                $failures[] = "{$mod}/Database/Migrations: Tablosu olan modülde en az bir resmi CI4 Migration sınıfı zorunludur";
            } else {
                $allMigCode = '';
                foreach ($migFiles as $mf) {
                    $allMigCode .= (string) file_get_contents($mf);
                }
                foreach ($modTables as $tblName) {
                    if (! preg_match('/createTable\s*\(\s*[\'"]' . preg_quote($tblName, '/') . '[\'"]/', $allMigCode)) {
                        $failures[] = "{$mod}/Database/Migrations: Config/Module.php içinde tanımlı '{$tblName}' tablosu için createTable('{$tblName}') eksik";
                    }
                }

                // Cross-check every Model's $primaryKey and $allowedFields against Migrations
                foreach (glob($modDir . '/Models/*.php') ?: [] as $modelFile) {
                    $mSrc = (string) file_get_contents($modelFile);
                    if (preg_match('/^\s*namespace\s+([^;]+);/m', $mSrc, $mNs)
                        && preg_match('/^\s*final\s+class\s+([A-Za-z0-9_]+)\s+extends\s+Model\b/m', $mSrc, $mCl)
                    ) {
                        $mFqcn = trim($mNs[1]) . '\\' . trim($mCl[1]);
                        if (class_exists($mFqcn)) {
                            $mRef  = new \ReflectionClass($mFqcn);
                            $mInst = new $mFqcn();
                            $tProp = $mRef->getProperty('table');
                            $mTbl  = (string) $tProp->getValue($mInst);

                            if (! in_array($mTbl, $modTables, true)) {
                                continue;
                            }

                            $pProp = $mRef->getProperty('primaryKey');
                            $mPk   = (string) $pProp->getValue($mInst);

                            $aProp = $mRef->getProperty('allowedFields');
                            $mCols = array_values(array_filter(array_merge([$mPk], (array) $aProp->getValue($mInst)), 'is_string'));

                            foreach ($mCols as $colName) {
                                if (! preg_match('/[\'"]' . preg_quote($colName, '/') . '[\'"]\s*=>/', $allMigCode)) {
                                    $failures[] = "{$mod}/Database/Migrations: {$mCl[1]} modelindeki '{$mTbl}.{$colName}' sütunu Migration dosyalarında eksik";
                                }
                            }
                        }
                    }
                }
            }

            if (! empty($modCfg['seeder']) && is_string($modCfg['seeder']) && ! class_exists($modCfg['seeder'])) {
                $failures[] = "{$mod}/Config/Module.php: Tanımlı seeder sınıfı ('{$modCfg['seeder']}') bulunamadı";
            }

            foreach (['migration' => $migFiles, 'seeder' => $seedFiles] as $kind => $phpFiles) {
                foreach ($phpFiles as $absPath) {
                    if ($kind === 'migration') {
                        $stats['migrations']++;
                    } else {
                        $stats['seeders']++;
                    }

                    $relPath   = substr(str_replace('\\', '/', $absPath), strlen(str_replace('\\', '/', $modulesDir)) + 1);
                    $src       = (string) file_get_contents($absPath);
                    $lineCount = substr_count($src, "\n") + 1;
                    $byteSize  = strlen($src);

                    if (str_contains($src, "\r")) {
                        $failures[] = "{$relPath}: CRLF satır sonu bulundu (yalnızca LF olmalı)";
                    }
                    if (! preg_match('/declare\s*\(\s*strict_types\s*=\s*1\s*\)\s*;/', $src)) {
                        $failures[] = "{$relPath}: declare(strict_types=1); eksik";
                    }
                    if ($lineCount >= 780 || $byteSize >= 44500) {
                        $failures[] = "{$relPath}: Dosya boyutu sınırı aşıldı ({$lineCount} satır, {$byteSize} byte)";
                    }

                    foreach (token_get_all($src) as $t) {
                        if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                            if (preg_match('/[çğıöşüÇĞİÖŞÜ]/u', $t[1])) {
                                $failures[] = "{$relPath}: Yorum/PHPDoc içinde Türkçe karakter bulundu (satır {$t[2]})";
                                break;
                            }
                        }
                    }

                    $codeOnly = Ci4AuditManifestValidationLibrary::stripComments($src);
                    if (preg_match('/^\s*trait\s+([A-Za-z0-9_]+)/m', $codeOnly, $tm)) {
                        $failures[] = "{$relPath}: Trait ('{$tm[1]}') kullanımı yasaktır; bağımsız final class kullanılmalı";
                    }
                    if (preg_match('/^\s*class\s+([A-Za-z0-9_]+)/m', $codeOnly, $cm)) {
                        $failures[] = "{$relPath}: '{$cm[1]}' sınıfı 'final class' olarak tanımlanmalı";
                    }
                    if ($kind === 'migration' && preg_match('/->(insert|insertBatch|update|delete|truncate)\s*\(/i', $codeOnly, $dmlMigM)) {
                        $failures[] = "{$relPath}: Migration yalnızca saf Forge DDL içermeli; '->{$dmlMigM[1]}()' veri işlemi Seeds/ içine taşınmalı";
                    }
                    if ($kind === 'migration' && in_array($mod, ModuleManager::REQUIRED_CORE_MODULES, true)) {
                        if (str_contains($codeOnly, 'modifyColumn(') || str_contains($codeOnly, 'addColumn(')) {
                            if (preg_match_all('/[\'"]type[\'"]\s*=>\s*[\'"][A-Za-z]+[\'"][^\]]*/s', $codeOnly, $colDefs)) {
                                foreach ($colDefs[0] as $colBlock) {
                                    if (! str_contains($colBlock, 'auto_increment') && ! preg_match('/[\'"]null[\'"]\s*=>/', $colBlock)) {
                                        $failures[] = "{$relPath}: modifyColumn()/addColumn() sütun tanımında açık 'null' => true|false zorunludur (forge.md)";
                                        break;
                                    }
                                }
                            }
                        }
                        if (preg_match('/addForeignKey\s*\([^;]*,\s*[\'"][^\'"]+[\'"]\s*\)/', $codeOnly)) {
                            $failures[] = "{$relPath}: addForeignKey() 6. parametresi SQLite3 uyumluluğu için sabit metin olmamalı (DBDriver === 'SQLite3' ? '' : '...')";
                        }
                    }

                    if (preg_match('/^\s*namespace\s+([^;]+);/m', $src, $nsM)
                        && preg_match('/^\s*(?:final\s+)?class\s+([A-Za-z0-9_]+)/m', $src, $clM)
                    ) {
                        $fqcn = trim($nsM[1]) . '\\' . trim($clM[1]);
                        if (! class_exists($fqcn)) {
                            require_once $absPath;
                        }
                        if (class_exists($fqcn)) {
                            $ref = new \ReflectionClass($fqcn);
                            if (! $ref->isFinal()) {
                                $failures[] = "{$relPath}: 'final class' olmalı";
                            }
                            if ($ref->getTraitNames() !== []) {
                                $failures[] = "{$relPath}: Trait kullanımı yasaktır";
                            }
                            if ($ref->getDocComment() === false) {
                                $failures[] = "{$relPath}: Sınıf PHPDoc bloğu eksik";
                            }

                            $requiredMethods = $kind === 'migration' ? ['up', 'down'] : ['run'];
                            foreach ($requiredMethods as $reqM) {
                                if (! $ref->hasMethod($reqM)) {
                                    $failures[] = "{$relPath}: '{$reqM}()' metodu eksik";
                                    continue;
                                }
                                $rm  = $ref->getMethod($reqM);
                                $rt  = $rm->getReturnType();
                                $rtn = $rt instanceof \ReflectionNamedType ? $rt->getName() : '';
                                if ($rtn !== 'void') {
                                    $failures[] = "{$relPath}::{$reqM}(): Dönüş tipi ': void' olmalı";
                                }
                            }

                            $normFile = strtolower(str_replace('\\', '/', (string) realpath($absPath)));
                            foreach ($ref->getMethods() as $rm) {
                                $mFile = $rm->getFileName() ? strtolower(str_replace('\\', '/', (string) realpath($rm->getFileName()))) : '';
                                if ($mFile !== $normFile) {
                                    continue;
                                }
                                $doc = $rm->getDocComment();
                                if ($doc === false) {
                                    $failures[] = "{$relPath}::{$rm->getName()}(): Metot PHPDoc bloğu eksik";
                                    continue;
                                }
                                if (! str_contains($doc, '@return')) {
                                    $failures[] = "{$relPath}::{$rm->getName()}(): PHPDoc içinde @return etiketi eksik";
                                }
                                foreach ($rm->getParameters() as $rp) {
                                    if (! preg_match('/@param\s+[^\n]*\$' . preg_quote($rp->getName(), '/') . '\b/', $doc)) {
                                        $failures[] = "{$relPath}::{$rm->getName()}(): '\${$rp->getName()}' parametresi için @param etiketi eksik";
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        return [$failures, $stats];
    }

    /**
     * Check #23: Enforces the Biblio Gold Standard across all module `Controllers/`, `Views/`, `Entities/` and `Commands/`:
     * - `Controllers/` (all PHP files): standalone `final class` extending `Modules\ThemeMng\Controllers\WebBaseController`
     *   (or `CodeIgniter\Controller` for stateless `/api/v1/*`, plus `abstract class WebBaseController extends CodeIgniter\Controller`), zero Traits,
     *   `declare(strict_types=1);`, LF line endings, `< 780` lines / `< 44,500` bytes, `initController()` lifecycle
     *   (never `__construct`), complete class & method PHPDoc (`@param`, `@return`), zero unused private/protected
     *   properties or methods, and 100% English comments.
     * - `Views/` (all PHP files): zero screen `partials/` directories, LF line endings, `< 780` lines / `< 44,500` bytes,
     *   and 100% English comments (`<!-- -->` and PHP comments).
     * - `Entities/` & `Commands/`: `final class`, `declare(strict_types=1);`, and 100% English comments.
     *
     * @param string       $modulesDir Absolute path to `app/Modules`
     * @param list<string> $modules    Active module directory names
     *
     * @return array{0: list<string>, 1: array{controllers: int, views: int, frontend: int, entities: int, commands: int}}
     */
    public static function auditControllersViewsEntitiesCommandsStandards(string $modulesDir, array $modules): array
    {
        $failures = [];
        $stats    = ['controllers' => 0, 'views' => 0, 'frontend' => 0, 'entities' => 0, 'commands' => 0];
        $trWordRe = '/[çğıöşüÇĞİÖŞÜ]|\b(için|olarak|tarafından|olan|veya|ancak|sadece|yalnızca|kontrol|işlem|döner|kullanılır|getirir|günceller|siler|ekler|bulunamadı|listesi)\b/u';

        foreach ($modules as $mod) {
            $modDir = $modulesDir . '/' . $mod;

            // 1. Audit Controllers/
            if (is_dir($modDir . '/Controllers/Traits')) {
                $failures[] = "{$mod}/Controllers/Traits: Biblio standardı gereği Controllers/Traits klasörü yasaktır";
            }
            $ctrlDir = $modDir . '/Controllers';
            if (is_dir($ctrlDir)) {
                $cIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($ctrlDir, \FilesystemIterator::SKIP_DOTS));
                foreach ($cIt as $cf) {
                    if ($cf->getExtension() !== 'php') {
                        continue;
                    }
                    $absPath = str_replace('\\', '/', $cf->getPathname());
                    $relPath = substr($absPath, strlen(str_replace('\\', '/', $modulesDir)) + 1);
                    $stats['controllers']++;

                    $src   = (string) file_get_contents($absPath);
                    $lines = substr_count(rtrim($src, "\n"), "\n") + 1;
                    $bytes = strlen($src);

                    if (str_contains($src, "\r")) {
                        $failures[] = "{$relPath}: CRLF satır sonu bulundu (yalnızca LF olmalı)";
                    }
                    if (! preg_match('/^<\?php\s+declare\(strict_types=1\);/s', $src)) {
                        $failures[] = "{$relPath}: 'declare(strict_types=1);' eksik";
                    }
                    if ($lines >= 780 || $bytes >= 44500) {
                        $failures[] = "{$relPath}: Boyut sınırı aşıldı ({$lines} satır, {$bytes} bayt — maksimum <780 satır / <44,500 bayt)";
                    }
                    foreach (token_get_all($src) as $tok) {
                        if (is_array($tok) && in_array($tok[0], [T_COMMENT, T_DOC_COMMENT], true) && preg_match($trWordRe, $tok[1])) {
                            $failures[] = "{$relPath} (satır {$tok[2]}): Türkçe yorum bulundu (AGENTS.md §0.7)";
                            break;
                        }
                    }

                    $codeOnly = Ci4AuditManifestValidationLibrary::stripComments($src);
                    if (preg_match('/->(select|where|orWhere|whereIn|whereNotIn|like|orLike|join|orderBy|groupBy|countAllResults)\s*\(/', $codeOnly, $qbM)) {
                        $failures[] = "{$relPath}: Controller içinde doğrudan Query Builder ('->{$qbM[1]}()') kullanımı yasaktır; sorgu Model sınıfına taşınmalı";
                    }
                    if (preg_match('/\bdb_connect\s*\(/', $codeOnly)) {
                        $failures[] = "{$relPath}: Controller içinde 'db_connect()' kullanımı yasaktır; Model üzerinden işlem yapılmalı";
                    }
                    $failures = array_merge(
                        $failures,
                        Ci4AuditCoreChecksLibrary::auditCoreControllerStandards($mod, $relPath, $src, $codeOnly)
                    );
                    if (preg_match('/^\s*namespace\s+([^;]+);/m', $src, $nsM)
                        && preg_match('/^\s*(?:(?:final|abstract)\s+)?class\s+([A-Za-z0-9_]+)/m', $src, $clM)
                    ) {
                        $fqcn          = trim($nsM[1]) . '\\' . trim($clM[1]);
                        $isWebBaseCtrl = $relPath === 'ThemeMng/Controllers/WebBaseController.php';
                        if (class_exists($fqcn)) {
                            $ref = new \ReflectionClass($fqcn);
                            if ($isWebBaseCtrl) {
                                if (! $ref->isAbstract()) {
                                    $failures[] = "{$relPath}: 'abstract class' olmalı";
                                }
                            } elseif (! $ref->isFinal()) {
                                $failures[] = "{$relPath}: 'final class' olmalı";
                            }
                            if ($ref->getTraitNames() !== []) {
                                $failures[] = "{$relPath}: Controller sınıflarında Trait kullanımı yasaktır";
                            }
                            $parentName    = $ref->getParentClass() ? $ref->getParentClass()->getName() : '';
                            $isTabProvider = str_contains($ref->getShortName(), 'Tab');
                            $isApiV1Ctrl   = str_contains($relPath, '/Controllers/Api/V1/');
                            if ($isWebBaseCtrl && $parentName !== 'CodeIgniter\\Controller') {
                                $failures[] = "{$relPath}: WebBaseController doğrudan 'CodeIgniter\\Controller' sınıfını genişletmeli (mevcut: {$parentName})";
                            } elseif ($isApiV1Ctrl && $parentName !== 'CodeIgniter\\Controller') {
                                $failures[] = "{$relPath}: Stateless API v1 denetleyicisi doğrudan 'CodeIgniter\\Controller' sınıfını genişletmeli (mevcut: {$parentName})";
                            } elseif (! $isWebBaseCtrl && ! $isApiV1Ctrl && ! $isTabProvider && $parentName !== 'Modules\\ThemeMng\\Controllers\\WebBaseController') {
                                $failures[] = "{$relPath}: Doğrudan 'Modules\\ThemeMng\\Controllers\\WebBaseController' sınıfını genişletmeli (mevcut: {$parentName})";
                            }
                            if ($ref->getDocComment() === false) {
                                $failures[] = "{$relPath}: Sınıf PHPDoc bloğu eksik";
                            }

                            $normFile = strtolower(str_replace('\\', '/', (string) realpath($absPath)));
                            foreach ($ref->getProperties() as $rp) {
                                if ($rp->getDeclaringClass()->getName() !== $fqcn) {
                                    continue;
                                }
                                $pName = $rp->getName();
                                if (in_array($pName, ['viewFolder', 'subViewFolder', 'helpers'], true)) {
                                    continue;
                                }
                                if (! preg_match('/\$this->' . preg_quote($pName, '/') . '\b/', $codeOnly)) {
                                    $failures[] = "{$relPath}: Kullanılmayan özellik '\${$pName}' (ölü kod)";
                                }
                            }

                            foreach ($ref->getMethods() as $rm) {
                                $mFile = $rm->getFileName() ? strtolower(str_replace('\\', '/', (string) realpath($rm->getFileName()))) : '';
                                if ($mFile !== $normFile) {
                                    continue;
                                }
                                $mName = $rm->getName();
                                if ($mName === '__construct') {
                                    $failures[] = "{$relPath}: '__construct()' yerine resmi CI4 'initController()' kullanılmalı";
                                }
                                if ($mName !== 'initController' && $rm->getReturnType() === null) {
                                    $failures[] = "{$relPath}::{$mName}(): Metot dönüş tipi (return type) eksik";
                                }
                                if (($rm->isPrivate() || $rm->isProtected()) && $mName !== 'initController' && ! $isWebBaseCtrl) {
                                    if (! preg_match('/\$this->' . preg_quote($mName, '/') . '\s*\(|self::' . preg_quote($mName, '/') . '\s*\(/', $codeOnly)) {
                                        $failures[] = "{$relPath}::{$mName}(): Hiç çağrılmayan private/protected metot (ölü kod)";
                                    }
                                }
                                $doc = $rm->getDocComment();
                                if ($doc === false) {
                                    $failures[] = "{$relPath}::{$mName}(): Metot PHPDoc bloğu eksik";
                                    continue;
                                }
                                if (! str_contains($doc, '@return')) {
                                    $failures[] = "{$relPath}::{$mName}(): PHPDoc içinde @return etiketi eksik";
                                }
                                foreach ($rm->getParameters() as $param) {
                                    if (! preg_match('/@param\s+[^\n]*\$' . preg_quote($param->getName(), '/') . '\b/', $doc)) {
                                        $failures[] = "{$relPath}::{$mName}(): '\${$param->getName()}' parametresi için @param etiketi eksik";
                                    }
                                }
                            }
                        }
                    }
                }
            }

            // 2. Audit Views/
            $viewsDir = $modDir . '/Views';
            if (is_dir($viewsDir)) {
                $vIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($viewsDir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
                foreach ($vIt as $vf) {
                    $absPath = str_replace('\\', '/', $vf->getPathname());
                    $relPath = substr($absPath, strlen(str_replace('\\', '/', $modulesDir)) + 1);
                    if ($vf->isDir()) {
                        if (strtolower($vf->getFilename()) === 'partials') {
                            $failures[] = "{$relPath}: Biblio View standardı gereği ekran partials/ klasörü yasaktır";
                        }
                        continue;
                    }
                    if ($vf->getExtension() !== 'php') {
                        continue;
                    }
                    $stats['views']++;
                    $src   = (string) file_get_contents($absPath);
                    $lines = substr_count(rtrim($src, "\n"), "\n") + 1;
                    $bytes = strlen($src);

                    if (str_contains($src, "\r")) {
                        $failures[] = "{$relPath}: CRLF satır sonu bulundu";
                    }
                    if ($lines >= 780 || $bytes >= 44500) {
                        $failures[] = "{$relPath}: Boyut sınırı aşıldı ({$lines} satır, {$bytes} bayt)";
                    }
                    if (str_contains($relPath, '/Views/errors/html/') || str_contains($relPath, '/Views/errors/cli/')) {
                        if (! preg_match('/\/\*\*.*?\@var\s+\\\\?CodeIgniter\\\\Debug\\\\ExceptionHandler\s+\$this.*?\*\//s', $src)) {
                            $failures[] = "{$relPath}: Hata şablonu PHPDoc başlığında '@var \\CodeIgniter\\Debug\\ExceptionHandler \$this' zorunludur";
                        }
                    } elseif (! preg_match('/\/\*\*.*?\@var\s+\\\\?CodeIgniter\\\\View\\\\View\s+\$this.*?\*\//s', $src)) {
                        $failures[] = "{$relPath}: Biblio View standardı gereği '@var \\CodeIgniter\\View\\View \$this' PHPDoc başlığı eksik";
                    }
                    if (preg_match('/\bextract\s*\(/', $src)) {
                        $failures[] = "{$relPath}: View içinde ham 'extract()' kullanımı yasaktır; değişkenler açıkça atanmalı";
                    }
                    if (preg_match('/^\s*<\?php\s*\/\*\*.*?\*\/\s*\?>\s*<\?=\s*\$this->extend/s', $src)) {
                        $failures[] = "{$relPath}: Biblio View standardı gereği \$this->extend() ilk satırda olmalı ve PHPDoc bloğu section('content') altında yer almalı";
                    }
                    if (preg_match('/<\?php\s+else\s*:\s*\?>\s*<\?=\s*\$this->include\([^)]+\\\\script[\'"]\)\s*\?>/s', $src)) {
                        $failures[] = "{$relPath}: Biblio View standardı gereği script.php dosyası HTML bloğunun sonunda (endif; öncesinde) dahil edilmeli";
                    }
                    if ($vf->getFilename() === 'index.php' && (str_contains($src, 'fetch(') || str_contains($src, 'new FormData'))) {
                        $failures[] = "{$relPath}: index.php içinde doğrudan 'fetch()' veya 'new FormData' çağrısı yasaktır; script.php içine taşınmalı";
                    }
                    if (! preg_match('/\/\*\*.*?(Called By|Included By|Hydrates|Provides)\s*:.*?\*\//is', $src)) {
                        $failures[] = "{$relPath}: Biblio View standardı gereği PHPDoc başlığında 'Called By:' / 'Included By:' / 'Hydrates:' / 'Provides:' etiketi eksik";
                    }
                    if (preg_match('/\$c\d+\b/', $src)) {
                        $failures[] = "{$relPath}: View içinde anlamsız '\$c1'..'\$c15' kısaltma değişkeni kullanımı yasaktır";
                    }
                    // Reject $cls* CSS dictionary variables in Views so TailwindAdmin utilities stay inline and readable.
                    if (preg_match('/\$cls[A-Z]\w*\s*=/', $src)) {
                        $failures[] = "{$relPath}: View içinde '\$cls*' CSS sözlük değişkeni kullanımı yasaktır; TailwindAdmin @utility sınıfları doğrudan eleman üzerinde yazılmalıdır";
                    }
                    if ($vf->getFilename() === 'script.php') {
                        $outsideScript = (string) preg_replace('/<script\b[^>]*>[\s\S]*?<\/script>/i', '', $src);
                        if (preg_match('/<(div|form|table|section|template|button|input|select|textarea)\b/i', $outsideScript)) {
                            $failures[] = "{$relPath}: script.php içinde HTML şablon etiketi bulundu; HTML işaretlemesi index.php içinde yer almalı";
                        }
                    }
                    $codeWithoutDoc = (string) preg_replace('/\/\*\*.*?\*\//s', '', $src);
                    if (preg_match_all('/\$this->include\([^\)]+\)/', $codeWithoutDoc, $incMatches)) {
                        foreach (array_count_values($incMatches[0]) as $incStmt => $incCount) {
                            if ($incCount > 1) {
                                $failures[] = "{$relPath}: Aynı \$this->include() ifadesi birden fazla kez çağrılmış ({$incStmt})";
                                break;
                            }
                        }
                    }
                    if (! str_contains($relPath, '/Views/errors/') && ! str_contains($relPath, '/Views/pager/') && preg_match_all('/[\\\\A-Za-z0-9_]+::[A-Za-z0-9_]+\(/', $codeWithoutDoc, $statMatches)) {
                        $layoutDataAllowedViews = [
                            'ThemeMng/Views/layout/tailwind.php',
                            'ThemeMng/Views/layout/head_assets.php',
                            'ThemeMng/Views/layout/alpine_script.php',
                            'ThemeMng/Views/layout/logo.php',
                            'UserMng/Views/auth/layout.php',
                        ];
                        foreach ($statMatches[0] as $statCall) {
                            if (str_contains($statCall, 'LayoutViewData::') && in_array($relPath, $layoutDataAllowedViews, true)) {
                                continue;
                            }
                            $failures[] = "{$relPath}: View içinde doğrudan statik sınıf/servis çağrısı yasaktır ({$statCall}); Controller veya View Cell üzerinden aktarılmalı";
                            break;
                        }
                    }
                    if ($vf->getFilename() === 'index.php' && ! str_contains($relPath, '/landing/') && preg_match_all('/x-data=(["\'])(.*?)\1/s', $src, $xdm)) {
                        foreach ($xdm[2] as $xdata) {
                            if (substr_count($xdata, "\n") >= 3 && (str_contains($xdata, 'function') || str_contains($xdata, 'get ') || preg_match('/\w+\s*\([^)]*\)\s*\{/', $xdata))) {
                                $failures[] = "{$relPath}: index.php içinde çok satırlı x-data metot/getter tanımı yasaktır; script.php içine taşınmalı";
                                break;
                            }
                        }
                    }
                    if (preg_match_all('/\bjson_encode\s*\(([^;]+)\)/', $src, $jm)) {
                        foreach ($jm[1] as $jArgs) {
                            if (! str_contains($jArgs, 'JSON_HEX_TAG') && ! str_contains($jArgs, 'JsonFlags') && ! str_contains($jArgs, 'jsonFlags')) {
                                $failures[] = "{$relPath}: json_encode() çağrısında JSON_HEX_TAG güvenlik bayrağı eksik";
                                break;
                            }
                        }
                    }
                    if (preg_match_all('/<!--(.*?)-->/s', $src, $hm)) {
                        foreach ($hm[1] as $hc) {
                            if (preg_match($trWordRe, $hc)) {
                                $failures[] = "{$relPath}: Türkçe HTML yorumu bulundu";
                                break;
                            }
                        }
                    }
                    foreach (token_get_all($src) as $tok) {
                        if (is_array($tok) && in_array($tok[0], [T_COMMENT, T_DOC_COMMENT], true) && preg_match($trWordRe, $tok[1])) {
                            $failures[] = "{$relPath} (satır {$tok[2]}): Türkçe PHP yorumu bulundu";
                            break;
                        }
                    }
                }
            }

            // 3. Audit Entities/ & Commands/
            foreach (['Entities' => 'entities', 'Commands' => 'commands'] as $subDir => $statKey) {
                foreach (glob($modDir . '/' . $subDir . '/*.php') ?: [] as $absFile) {
                    $absPath = str_replace('\\', '/', $absFile);
                    $relPath = substr($absPath, strlen(str_replace('\\', '/', $modulesDir)) + 1);
                    $stats[$statKey]++;
                    $src   = (string) file_get_contents($absPath);
                    $lines = substr_count(rtrim($src, "\n"), "\n") + 1;
                    $bytes = strlen($src);
                    if (str_contains($src, "\r")) {
                        $failures[] = "{$relPath}: CRLF satır sonu bulundu";
                    }
                    if (! preg_match('/^<\?php\s+declare\(strict_types=1\);/s', $src)) {
                        $failures[] = "{$relPath}: 'declare(strict_types=1);' eksik";
                    }
                    if ($lines >= 780 || $bytes >= 44500) {
                        $failures[] = "{$relPath}: Boyut sınırı aşıldı ({$lines} satır, {$bytes} bayt — maksimum <780 satır / <44,500 bayt)";
                    }
                    $codeOnly = Ci4AuditManifestValidationLibrary::stripComments($src);
                    if (! preg_match('/\bfinal\s+class\s+\w+/', $codeOnly)) {
                        $failures[] = "{$relPath}: 'final class' olarak tanımlanmalı";
                    }
                    foreach (token_get_all($src) as $tok) {
                        if (is_array($tok) && in_array($tok[0], [T_COMMENT, T_DOC_COMMENT], true) && preg_match($trWordRe, $tok[1])) {
                            $failures[] = "{$relPath} (satır {$tok[2]}): Türkçe yorum bulundu";
                            break;
                        }
                    }

                    if ($subDir === 'Commands') {
                        $failures = array_merge(
                            $failures,
                            Ci4AuditCoreChecksLibrary::auditCommandClassStandards($mod, $relPath, $src, $codeOnly)
                        );
                    }
                }
            }

            // 4. Audit Frontend/ (.vue and .js Biblio Gold Standard, JSDoc, English comments, no custom CSS/select-none/alert/confirm/Swal/console)
            $feDir = $modDir . '/Frontend';
            if (is_dir($feDir)) {
                foreach (['addtabs', 'components', 'composables'] as $forbiddenFeDir) {
                    if (is_dir($feDir . '/' . $forbiddenFeDir)) {
                        $failures[] = "{$mod}/Frontend/{$forbiddenFeDir}: Biblio Frontend standardı gereği yalnızca Frontend/views/ ve Frontend/utils/ klasörleri kullanılabilir";
                    }
                }
                $fIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($feDir, \FilesystemIterator::SKIP_DOTS));
                foreach ($fIt as $ff) {
                    $ext = $ff->getExtension();
                    if (! $ff->isFile() || ! in_array($ext, ['vue', 'js'], true)) {
                        continue;
                    }
                    $stats['frontend']++;
                    $absPath = str_replace('\\', '/', $ff->getPathname());
                    $relPath = substr($absPath, strlen(str_replace('\\', '/', $modulesDir)) + 1);
                    $src     = (string) file_get_contents($absPath);
                    $lines   = substr_count(rtrim($src, "\n"), "\n") + 1;
                    $bytes   = strlen($src);
                    if (str_contains($src, "\r")) {
                        $failures[] = "{$relPath}: CRLF satır sonu bulundu";
                    }
                    if ($lines >= 780 || $bytes >= 44500) {
                        $failures[] = "{$relPath}: Boyut sınırı aşıldı ({$lines} satır, {$bytes} bayt — maksimum <780 satır / <44,500 bayt)";
                    }
                    if ($ext === 'vue') {
                        if (preg_match('/<style\b/i', $src)) {
                            $failures[] = "{$relPath}: Vue bileşeninde <style> bloğu yasaktır (AGENTS.md Rule 10)";
                        }
                        if (preg_match('/(?:^|\s)style\s*=\s*["\']/', $src)) {
                            $failures[] = "{$relPath}: Vue bileşeninde satır içi style=\"...\" yasaktır (AGENTS.md Rule 10)";
                        }
                        if (preg_match('/\bselect-none\b/', $src)) {
                            $failures[] = "{$relPath}: 'select-none' sınıfı yasaktır (AGENTS.md Rule 11)";
                        }
                        if (preg_match('/<script\b[^>]*>([\s\S]*?)<\/script>/i', $src, $sm)) {
                            $jsPart = $sm[1];
                            if (! preg_match('/\/\*\*[\s\S]*?\*\//', $jsPart)) {
                                $failures[] = "{$relPath}: <script setup> içinde JSDoc başlık bloğu (/** ... */) eksik";
                            }
                        } else {
                            $jsPart = '';
                        }
                        if (preg_match_all('/<!--([\s\S]*?)-->/', $src, $hm)) {
                            foreach ($hm[1] as $hc) {
                                if (preg_match($trWordRe, $hc)) {
                                    $failures[] = "{$relPath}: Türkçe HTML yorumu bulundu (AGENTS.md §0.7)";
                                    break;
                                }
                            }
                        }
                    } else {
                        $jsPart = $src;
                        if (! preg_match('/\/\*\*[\s\S]*?\*\//', $jsPart)) {
                            $failures[] = "{$relPath}: JS dosyasında JSDoc bloğu (/** ... */) eksik";
                        }
                    }

                    if (preg_match_all('/\/\*[\s\S]*?\*\/|(?<!:)\/\/[^\n]*/', $jsPart, $cm)) {
                        foreach ($cm[0] as $cText) {
                            if (preg_match($trWordRe, $cText)) {
                                $failures[] = "{$relPath}: Türkçe JS/JSDoc yorumu bulundu (AGENTS.md §0.7)";
                                break;
                            }
                        }
                    }
                    $cleanJs = (string) preg_replace('/\/\*[\s\S]*?\*\/|(?<!:)\/\/[^\n]*/', '', $jsPart);
                    if (preg_match('/(?<![.\w])(?:window\.)?(?:alert|confirm)\s*\(/', $cleanJs)) {
                        $failures[] = "{$relPath}: Ham tarayıcı alert()/confirm() çağrısı yasaktır; Modal veya Toast kullanılmalı";
                    }
                    if (preg_match('/\bsweetalert2\b|\bSwal\./', $cleanJs)) {
                        $failures[] = "{$relPath}: SweetAlert2 (Swal) kullanımı yasaktır; standart Tailwind Modal/Toast kullanılmalı";
                    }
                    if (preg_match('/\bconsole\.(?:log|error|warn|debug)\s*\(/', $cleanJs)) {
                        $failures[] = "{$relPath}: Üretim kodunda console.log/error/warn/debug çağrısı yasaktır";
                    }
                }
            }
        }

        return [$failures, $stats];
    }
}
