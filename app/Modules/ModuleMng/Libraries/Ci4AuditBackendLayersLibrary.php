<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * Ci4AuditBackendLayersLibrary
 *
 * Helper audit library for `php spark ci4:audit` (`Ci4GuideAudit`) covering:
 * - Check #18: Biblio Gold Standard CRUD anatomy (`auditCrudAnatomyStandards`)
 * - Check #19: `Language/{tr,en,de}/*.php` localization parity (`auditLanguageFilesStandards`)
 * - Check #20: `Libraries/`, `Services/`, `Handlers/`, and `Filters/` Gold Standard (`auditLibrariesStandards`)
 * - Check #21: Standalone `Models/` Gold Standard (`auditModelsStandards`)
 */
final class Ci4AuditBackendLayersLibrary
{
    /**
     * Audits all module Controllers and Views against the Biblio Gold Standard CRUD anatomy rules:
     * - Zero `return view(...)` in Controllers/Traits (`$this->render()` is mandatory)
     * - Zero `$this->*Model->db->table(...)` raw query builder calls in Controllers/Traits
     * - Zero `method="get"` HTML forms in Views/Partials (`method="post"` + Session is mandatory)
     * - Mandatory `csrf_field()` and zero nested `<form>` tags in standard `method="post"` HTML forms
     *
     * @param string       $modulesDir Absolute path of `app/Modules`
     * @param list<string> $modules    Discovered module directory names
     *
     * @return list<string> List of detected CRUD anatomy violations
     */
    public static function auditCrudAnatomyStandards(string $modulesDir, array $modules): array
    {
        $failures = [];

        foreach ($modules as $mod) {
            $modPath = $modulesDir . '/' . $mod;
            $it      = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modPath, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (! $f->isFile() || $f->getExtension() !== 'php') {
                    continue;
                }
                $path = str_replace('\\', '/', $f->getPathname());
                $rel  = substr($path, strlen(str_replace('\\', '/', $modulesDir)) + 1);
                $src  = (string) file_get_contents($path);
                $code = Ci4AuditManifestValidationLibrary::stripComments($src);

                if (str_contains($rel, '/Controllers/')) {
                    if ($rel !== 'ThemeMng/Controllers/WebBaseController.php' && preg_match('/\breturn\s+view\s*\(/i', $code)) {
                        $failures[] = "{$rel} (return view() yasak; \$this->render() kullanılmalı)";
                    }
                    if (preg_match('/->db->table\s*\(/i', $code)) {
                        $failures[] = "{$rel} (Controller içinde \$this->*Model->db->table() yasak; sorgu Model metoduna taşınmalı)";
                    }
                    if (preg_match('/(?:Database::connect\s*\(\s*\)|db_connect\s*\(\s*\)|\$db)\s*->\s*table\s*\(/i', $code)) {
                        $failures[] = "{$rel} (Controller içinde doğrudan \$db->table() yasak; sorgu Model içine taşınmalı)";
                    }
                }

                if (str_contains($rel, '/Models/') && ! str_contains($rel, '/Traits/')) {
                    if (preg_match('/\$validationRules\b/', $code)) {
                        $failures[] = "{$rel} (Model içinde \$validationRules yasak; Validation/*Validation.php sınıfı kullanılmalı)";
                    }
                    if (preg_match('/function\s+updateAll\b.*?(?:->whereIn\s*\([^)]+\)\s*->set|->builder\s*\(\s*\)\s*->whereIn)/is', $code)) {
                        $failures[] = "{$rel} (updateAll() içinde builder/whereIn->set->update() yasak; \$allowedFields ve Audit Trail için \$this->update(\$ids, \$data) kullanılmalı)";
                    }
                }

                if (str_contains($rel, '/Views/')) {
                    if (str_contains($rel, '/list/') && preg_match('/\blocation\.reload\s*\(/i', $src)) {
                        $failures[] = "{$rel} (Liste görünümlerinde location.reload() yasak; AGENTS.md Kural 9 gereği Alpine.js / canlı AJAX kullanılmalı)";
                    }
                    if (preg_match('/<form\b[^>]*\bmethod\s*=\s*[\'"]get[\'"]/i', $src)) {
                        $failures[] = "{$rel} (method=\"get\" form yasak; POST + Session kullanılmalı)";
                    }
                    if (preg_match('/<a\b[^>]*\bhref\s*=\s*[\'"][^\'"]*\?(?:authorId|categoryId|search|status|page|limit)=/i', $src)) {
                        $failures[] = "{$rel} (Sorgu parametreli ?param= iç filtre linki yasak; /bibliobook/authorId/13 gibi temiz CI4 segment rotası kullanılmalı)";
                    }
                    if (preg_match_all('/<form\b[^>]*>(.*?)<\/form>/is', $src, $formMatches)) {
                        foreach ($formMatches[0] as $idx => $fullForm) {
                            $innerHtml = $formMatches[1][$idx];
                            $openTag   = (string) strtok($fullForm, '>');
                            if (preg_match('/<form\b/i', $innerHtml)) {
                                $failures[] = "{$rel} (İç içe <form> etiketi yasak)";
                            }
                            $isPostForm = (bool) preg_match('/\bmethod\s*=\s*[\'"]post[\'"]/i', $openTag);
                            $isAjaxForm = str_contains($openTag, '@submit.prevent') || str_contains($openTag, 'x-on:submit.prevent');
                            if ($isPostForm && ! $isAjaxForm && ! str_contains($innerHtml, 'csrf_field()')) {
                                $failures[] = "{$rel} (method=\"post\" form içinde csrf_field() eksik)";
                            }
                        }
                    }
                }
            }
        }

        return $failures;
    }

    /**
     * Audits all module `Language/{tr,en,de}/*.php` files against the Biblio Gold Standard rules:
     * - Matching `tr/*.php`, `en/*.php`, and `de/*.php` file triplets across all modules
     * - LF (`\n`) line endings, `declare(strict_types=1);`, and canonical Biblio file-level PHPDoc header
     * - 100% English comments (zero Turkish characters in `T_COMMENT` / `T_DOC_COMMENT`) and `tr`/`en`/`de` inline comment parity
     * - 100% recursive key parity, exact recursive key-order parity, non-empty strings, and `{0}`/`{field}` placeholder parity
     * - Separation of `'manifest'` vs `'registrar'` (`Registrar.php` uses `registrar.*`, ordered `*_access` -> `*_view` -> `*_action`)
     *
     * @param string       $modulesDir Absolute path of `app/Modules`
     * @param list<string> $modules    Discovered module directory names
     *
     * @return array{0: list<string>, 1: int} Tuple of `[failures, totalLangFiles]`
     */
    public static function auditLanguageFilesStandards(string $modulesDir, array $modules): array
    {
        $failures       = [];
        $totalLangFiles = 0;

        foreach ($modules as $mod) {
            $langDir = $modulesDir . '/' . $mod . '/Language';
            if (! is_dir($langDir)) {
                $failures[] = "{$mod}: Language/ klasörü eksik";
                continue;
            }

            $trFiles = array_map('basename', glob($langDir . '/tr/*.php') ?: []);
            $enFiles = array_map('basename', glob($langDir . '/en/*.php') ?: []);
            $deFiles = array_map('basename', glob($langDir . '/de/*.php') ?: []);
            if ($trFiles !== $enFiles || $trFiles !== $deFiles) {
                $failures[] = "{$mod}: Language/tr, Language/en ve Language/de dosya listesi eşleşmiyor";
                continue;
            }

            $regFile = $modulesDir . '/' . $mod . '/Config/Registrar.php';
            if (is_file($regFile)) {
                $regSrc = (string) file_get_contents($regFile);
                if (str_contains($regSrc, 'manifest.perm_')) {
                    $failures[] = "{$mod}: Config/Registrar.php içinde manifest.perm_* yerine registrar.* kullanılmalı";
                }
            }

            foreach ($trFiles as $f) {
                $bundle = pathinfo($f, PATHINFO_FILENAME);
                $paths  = [
                    'tr' => $langDir . '/tr/' . $f,
                    'en' => $langDir . '/en/' . $f,
                    'de' => $langDir . '/de/' . $f,
                ];
                $labels = [
                    'tr' => 'Turkish - tr',
                    'en' => 'English - en',
                    'de' => 'German - de',
                ];

                $inlineComments = ['tr' => [], 'en' => [], 'de' => []];
                foreach ($paths as $loc => $p) {
                    $totalLangFiles++;
                    $src   = (string) file_get_contents($p);
                    $label = $labels[$loc];

                    if (str_contains($src, "\r\n")) {
                        $failures[] = "{$mod}/Language/{$loc}/{$f}: CRLF yerine LF satır sonu kullanılmalı";
                    }
                    if (! str_contains($src, 'declare(strict_types=1);')) {
                        $failures[] = "{$mod}/Language/{$loc}/{$f}: declare(strict_types=1); eksik";
                    }
                    $expectedDoc = "#^<\\?php\n\ndeclare\\(strict_types=1\\);\n\n/\\*\\*\n \\* {$mod} Module — .+ Language File \\({$label}\\)\n \\*\n \\* Shared by `lang\\('{$bundle}\\.xxx'\\)` \\(PHP / HTML\\) and `useI18n\\(\\)\\.t\\('{$bundle}\\.xxx'\\)` \\(Vue 3 SPA\\)\\.\n \\*/\nreturn \\[\n#";
                    if (! preg_match($expectedDoc, $src)) {
                        $failures[] = "{$mod}/Language/{$loc}/{$f}: Biblio standart dosya PHPDoc başlığı eksik veya uyumsuz";
                    }

                    $tokens = token_get_all($src);
                    foreach ($tokens as $t) {
                        if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                            if (preg_match('/[çğıöşüÇĞİÖŞÜ]/u', $t[1])) {
                                $failures[] = "{$mod}/Language/{$loc}/{$f}: Yorum satırında Türkçe karakter bulundu (satır {$t[2]})";
                            }
                            if ($t[0] === T_COMMENT) {
                                $inlineComments[$loc][] = trim($t[1]);
                            }
                        }
                    }

                    foreach (self::findDuplicateArrayKeys($tokens) as $dup) {
                        $failures[] = "{$mod}/Language/{$loc}/{$f}: Çift tanımlı dizi anahtarı '{$dup['key']}' (satır {$dup['line']}, önceki satır {$dup['prevLine']})";
                    }
                }

                if ($inlineComments['tr'] !== $inlineComments['en'] || $inlineComments['tr'] !== $inlineComments['de']) {
                    $failures[] = "{$mod}/Language/{tr,en,de}/{$f}: Satır içi bölüm yorumları (// ...) birebir aynı olmalı";
                }

                $trArr  = include $paths['tr'];
                $enArr  = include $paths['en'];
                $deArr  = include $paths['de'];
                $trFlat = self::flattenLangKeys((array) $trArr);
                $enFlat = self::flattenLangKeys((array) $enArr);
                $deFlat = self::flattenLangKeys((array) $deArr);

                if (array_keys($trFlat) !== array_keys($enFlat) || array_keys($trFlat) !== array_keys($deFlat)) {
                    $failures[] = "{$mod}/Language/{tr,en,de}/{$f}: TR, EN ve DE anahtar listesi veya anahtar sırası eşleşmiyor";
                }

                foreach ($trFlat as $k => $tv) {
                    $ev = $enFlat[$k] ?? null;
                    $dv = $deFlat[$k] ?? null;
                    if (! is_string($tv) || trim($tv) === '') {
                        $failures[] = "{$mod}/Language/tr/{$f}: '{$k}' anahtarı boş veya string değil";
                    }
                    if (! is_string($ev) || trim($ev) === '') {
                        $failures[] = "{$mod}/Language/en/{$f}: '{$k}' anahtarı boş veya string değil";
                    }
                    if (! is_string($dv) || trim($dv) === '') {
                        $failures[] = "{$mod}/Language/de/{$f}: '{$k}' anahtarı boş veya string değil";
                    }
                    if (is_string($tv) && is_string($ev) && is_string($dv)) {
                        preg_match_all('/\{[a-zA-Z0-9_]+\}/', $tv, $tm);
                        preg_match_all('/\{[a-zA-Z0-9_]+\}/', $ev, $em);
                        preg_match_all('/\{[a-zA-Z0-9_]+\}/', $dv, $dm);
                        $tp = $tm[0];
                        $ep = $em[0];
                        $dp = $dm[0];
                        sort($tp);
                        sort($ep);
                        sort($dp);
                        if ($tp !== $ep || $tp !== $dp) {
                            $failures[] = "{$mod}/Language/{tr,en,de}/{$f}: '{$k}' yer tutucu ({...}) uyumsuzluğu";
                        }
                    }
                }

                if (isset($trArr['registrar']) && is_array($trArr['registrar'])) {
                    $byScope = [];
                    foreach (array_keys($trArr['registrar']) as $rk) {
                        if (preg_match('/^(.+)_(access|view|action)$/', (string) $rk, $rm)) {
                            $byScope[$rm[1]][] = $rm[2];
                        }
                    }
                    foreach ($byScope as $sc => $acts) {
                        if (count($acts) === 3 && $acts !== ['access', 'view', 'action']) {
                            $failures[] = "{$mod}/Language/{tr,en,de}/{$f}: registrar '{$sc}_*' sırası access->view->action olmalı";
                        }
                    }
                }
            }
        }

        return [$failures, $totalLangFiles];
    }

    /**
     * Recursively flattens a nested language array into dot-notated key paths while preserving insertion order.
     *
     * @param array<int|string, mixed> $arr    Language array
     * @param string                   $prefix Dot-notated key prefix
     *
     * @return array<string, mixed>
     */
    private static function flattenLangKeys(array $arr, string $prefix = ''): array
    {
        $out = [];
        foreach ($arr as $k => $v) {
            $key = $prefix === '' ? (string) $k : $prefix . '.' . $k;
            if (is_array($v)) {
                $out += self::flattenLangKeys($v, $key);
            } else {
                $out[$key] = $v;
            }
        }

        return $out;
    }

    /**
     * Detects duplicate string keys within the same PHP array literal depth so silent overwrites are caught.
     *
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens Output of `token_get_all()`
     *
     * @return list<array{key: string, line: int, prevLine: int}>
     */
    private static function findDuplicateArrayKeys(array $tokens): array
    {
        $duplicates = [];
        $stack      = [[]];
        $depth      = 0;
        $count      = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if ($token === '[') {
                $depth++;
                $stack[$depth] = [];
                continue;
            }
            if ($token === ']') {
                unset($stack[$depth]);
                $depth = max(0, $depth - 1);
                continue;
            }
            if (! is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                continue;
            }

            $next = $i + 1;
            while ($next < $count && is_array($tokens[$next]) && $tokens[$next][0] === T_WHITESPACE) {
                $next++;
            }
            if ($next >= $count || ! is_array($tokens[$next]) || $tokens[$next][0] !== T_DOUBLE_ARROW) {
                continue;
            }

            $key = trim($token[1], "'\"");
            if (isset($stack[$depth][$key])) {
                $duplicates[] = [
                    'key'      => $key,
                    'line'     => $token[2],
                    'prevLine' => $stack[$depth][$key],
                ];
            } else {
                $stack[$depth][$key] = $token[2];
            }
        }

        return $duplicates;
    }

    /**
     * Audits all module `Libraries/`, `Services/`, `Handlers/`, and `Filters/` classes and traits
     * against the Biblio Gold Standard rules:
     * - LF (`\n`) line endings, `declare(strict_types=1);`, `< 780` lines and `< 44,500` bytes
     * - Every concrete class is `final class`
     * - Complete class/trait, constant, and method PHPDoc (`@param` and `@return`)
     * - 100% English comments (`T_COMMENT` / `T_DOC_COMMENT` contain zero Turkish characters)
     * - Zero inline `style="..."` CSS attributes in rendered HTML
     * - Upload storage libraries (`*ImageStorage.php`, `*AttachmentStorage.php`) create defense-in-depth `.htaccess`
     *
     * @param string       $modulesDir Absolute path of `app/Modules`
     * @param list<string> $modules    Discovered module directory names
     *
     * @return array{0: list<string>, 1: int} Tuple of `[failures, totalLibFiles]`
     */
    public static function auditLibrariesStandards(string $modulesDir, array $modules): array
    {
        $failures      = [];
        $totalLibFiles = 0;
        $subDirs       = ['Libraries', 'Services', 'Handlers', 'Filters'];

        foreach ($modules as $mod) {
            foreach ($subDirs as $subDir) {
                $targetDir = $modulesDir . '/' . $mod . '/' . $subDir;
                if (! is_dir($targetDir)) {
                    continue;
                }
                if (is_dir($targetDir . '/Traits')) {
                    $failures[] = "{$mod}/{$subDir}/Traits: Biblio sıfır-Trait standardı gereği Traits/ klasörü yasaktır";
                }

                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($targetDir));
                foreach ($it as $f) {
                    if (! $f->isFile() || $f->getExtension() !== 'php') {
                        continue;
                    }

                    $totalLibFiles++;
                    $absPath   = str_replace('\\', '/', $f->getPathname());
                    $relPath   = substr($absPath, strlen(str_replace('\\', '/', $modulesDir)) + 1);
                    $src       = (string) file_get_contents($absPath);
                    $lineCount = substr_count($src, "\n") + 1;
                    $byteSize  = strlen($src);

                    if (str_contains($src, "\r\n")) {
                        $failures[] = "{$relPath}: CRLF yerine LF satır sonu kullanılmalı";
                    }
                    if (! str_contains($src, 'declare(strict_types=1);')) {
                        $failures[] = "{$relPath}: declare(strict_types=1); eksik";
                    }
                    if ($lineCount >= 780 || $byteSize >= 44500) {
                        $failures[] = "{$relPath}: Dosya boyutu sınırı aşıldı ({$lineCount} satır, {$byteSize} byte — limit: <780 satır / <44500 byte)";
                    }

                    $codeOnly = Ci4AuditManifestValidationLibrary::stripComments($src);
                    if (preg_match('/^\s*trait\s+([A-Za-z0-9_]+)/m', $codeOnly, $tm)) {
                        $failures[] = "{$relPath}: Trait ('{$tm[1]}') kullanımı yasaktır; bağımsız final class kullanılmalı";
                    }
                    if (preg_match('/^\s*class\s+([A-Za-z0-9_]+)/m', $codeOnly, $cm)) {
                        $failures[] = "{$relPath}: '{$cm[1]}' sınıfı 'final class' olarak tanımlanmalı";
                    }
                    if (preg_match('/\bstyle\s*=\s*[\'"][^\'"]+[\'"]/i', $codeOnly)) {
                        $failures[] = "{$relPath}: Render edilen HTML içinde inline style=\"...\" kullanılmamalı (Tailwind sınıfları kullanılmalı)";
                    }
                    if (str_ends_with($relPath, 'Storage.php') && ! str_contains($src, '.htaccess')) {
                        $failures[] = "{$relPath}: Dosya yükleme kütüphanesinde .htaccess betik koruma kontrolü eksik";
                    }

                    foreach (token_get_all($src) as $t) {
                        if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                            if (preg_match('/[çğıöşüÇĞİÖŞÜ]/u', $t[1])) {
                                $failures[] = "{$relPath}: Yorum/PHPDoc içinde Türkçe karakter bulundu (satır {$t[2]})";
                                break;
                            }
                        }
                    }

                    if (preg_match('/^\s*namespace\s+([^;]+);/m', $src, $nsM)
                        && preg_match('/^\s*(?:final\s+|abstract\s+)?(class|trait)\s+([A-Za-z0-9_]+)/m', $src, $typeM)
                    ) {
                        $fqcn = trim($nsM[1]) . '\\' . trim($typeM[2]);
                        if (class_exists($fqcn) || trait_exists($fqcn)) {
                            $ref = new \ReflectionClass($fqcn);
                            if ($ref->getTraitNames() !== []) {
                                $failures[] = "{$relPath}: Sınıflarda Trait kullanımı yasaktır (" . implode(', ', $ref->getTraitNames()) . ')';
                            }
                            if ($ref->getDocComment() === false) {
                                $failures[] = "{$relPath}: Sınıf/Trait PHPDoc bloğu eksik";
                            }

                            foreach ($ref->getReflectionConstants() as $rc) {
                                if ($rc->getDeclaringClass()->getName() !== $ref->getName()) {
                                    continue;
                                }
                                $cDoc = $rc->getDocComment();
                                if ($cDoc === false || ! str_contains($cDoc, '@var')) {
                                    $failures[] = "{$relPath}: '{$rc->getName()}' sabiti için @var içeren PHPDoc eksik";
                                }
                            }
                            foreach ($ref->getProperties() as $rpProp) {
                                if ($rpProp->getDeclaringClass()->getName() !== $ref->getName()) {
                                    continue;
                                }
                                $pDoc = $rpProp->getDocComment();
                                if ($pDoc === false || ! str_contains($pDoc, '@var')) {
                                    $failures[] = "{$relPath}: '\${$rpProp->getName()}' özelliği için @var içeren PHPDoc eksik";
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
                                if ($rm->getName() !== '__construct' && ! str_contains($doc, '@return')) {
                                    $failures[] = "{$relPath}::{$rm->getName()}(): PHPDoc içinde @return etiketi eksik";
                                }
                                foreach ($rm->getParameters() as $rp) {
                                    if (! preg_match('/@param\s+.+?\s+&?\$' . preg_quote($rp->getName(), '/') . '\b/', $doc)) {
                                        $failures[] = "{$relPath}::{$rm->getName()}(): '\${$rp->getName()}' parametresi için @param etiketi eksik";
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        return [$failures, $totalLibFiles];
    }

    /**
     * Check #21: Enforces the Biblio Gold Standard across all module `Models/` files:
     * - LF line endings, `declare(strict_types=1);`, `< 780` lines and `< 44,500` bytes
     * - Standalone `final class` Models with zero traits (`AGENTS.md` §Canonical Reference Modules:
     *   zero `Models/Traits/` directories and `$ref->getTraitNames() === []`)
     * - `$protectFields = true` on all concrete Model classes
     * - Complete class PHPDoc and method PHPDoc (`@param` and `@return`)
     * - 100% English comments (`AGENTS.md` §0.7 — zero Turkish characters in comments/PHPDoc)
     *
     * @param string       $modulesDir Absolute path to `app/Modules`
     * @param list<string> $modules    Active module directory names
     * @return array{0: list<string>, 1: int} `[failures, totalModelFiles]`
     */
    public static function auditModelsStandards(string $modulesDir, array $modules): array
    {
        $failures        = [];
        $totalModelFiles = 0;

        foreach ($modules as $mod) {
            $modDir    = $modulesDir . '/' . $mod;
            $modelsDir = $modDir . '/Models';
            $modCfg    = is_file($modDir . '/Config/Module.php') ? (array) (include $modDir . '/Config/Module.php') : [];
            $modTables = array_values(array_filter((array) ($modCfg['tables'] ?? []), 'is_string'));

            if (! is_dir($modelsDir)) {
                if ($modTables !== []) {
                    $failures[] = "{$mod}/Models: Config/Module.php içinde tablosu olan modülde Models/ klasörü ve en az 1 Model sınıfı zorunludur";
                }
                continue;
            }

            if (is_dir($modelsDir . '/Traits')) {
                $failures[] = "{$mod}/Models/Traits: Biblio Model standardında Models/Traits/ klasörü yasaktır (tüm Model sınıfları sıfır Trait ile bağımsız final class olmalı)";
            }

            $modModelCount = 0;
            $it            = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($modelsDir, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($it as $fileInfo) {
                if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
                    continue;
                }

                $modModelCount++;
                $totalModelFiles++;
                $absPath   = $fileInfo->getPathname();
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
                    $failures[] = "{$relPath}: Dosya boyutu sınırı aşıldı ({$lineCount} satır, {$byteSize} byte — limit: <780 satır / <44500 byte)";
                }

                $codeOnly = Ci4AuditManifestValidationLibrary::stripComments($src);
                if (preg_match('/^\s*trait\s+([A-Za-z0-9_]+)/m', $codeOnly, $tm)) {
                    $failures[] = "{$relPath}: Models/ altında trait ('{$tm[1]}') kullanımı yasaktır";
                }
                if (preg_match('/^\s*class\s+([A-Za-z0-9_]+)/m', $codeOnly, $cm)) {
                    $failures[] = "{$relPath}: '{$cm[1]}' modeli 'final class' olarak tanımlanmalı";
                }
                if (! preg_match('/\$protectFields\s*=\s*true\s*;/', $codeOnly)) {
                    $failures[] = "{$relPath}: Model içinde '\$protectFields = true;' açıkça tanımlanmalı";
                }
                if ($fileInfo->getFilename() !== 'UserModel.php') {
                    foreach (['table', 'primaryKey', 'useAutoIncrement', 'returnType', 'useSoftDeletes', 'allowedFields', 'useTimestamps'] as $reqProp) {
                        if (! preg_match('/protected\s+\$' . $reqProp . '\s*=/', $codeOnly)) {
                            $failures[] = "{$relPath}: Biblio Model standardı gereği 'protected \${$reqProp}' özelliği açıkça tanımlanmalı";
                        }
                    }
                }
                if (preg_match('/protected\s+\$(?:useTimestamps|useSoftDeletes)\s*=\s*true\s*;/', $codeOnly)
                    && ! preg_match('/protected\s+\$dateFormat\s*=\s*[\'"]datetime[\'"]\s*;/', $codeOnly)
                ) {
                    $failures[] = "{$relPath}: \$useTimestamps = true veya \$useSoftDeletes = true olan Model sınıflarında 'protected \$dateFormat = \\'datetime\\';' açıkça tanımlanmalı";
                }
                if (preg_match('/protected\s+\$useSoftDeletes\s*=\s*false\s*;/', $codeOnly)
                    && preg_match('/protected\s+\$deletedField\s*=/', $codeOnly)
                ) {
                    $failures[] = "{$relPath}: \$useSoftDeletes = false olan Model sınıflarında gereksiz 'protected \$deletedField' tanımlanmamalı";
                }
                if (preg_match('/->table\s*\(/', $codeOnly)) {
                    $failures[] = "{$relPath}: Model içinde '\$this->db->table()' / '\$db->table()' yerine resmi CI4 '\$this->builder()' metodu kullanılmalı (models/model.html#working-with-query-builder)";
                }
                if (preg_match('/->trans(?:Start|Complete)\s*\(/', $codeOnly)) {
                    $failures[] = "{$relPath}: Model içinde transStart()/transComplete() yerine açık transBegin()/transCommit()/transRollback() kullanılmalı";
                }
                if (str_contains($codeOnly, 'syncModuleSetup')) {
                    $failures[] = "{$relPath}: Model içinde çalışma zamanı 'syncModuleSetup()' çağrısı yasaktır; şema yönetimi Migrations/ ve Seeds/ içinde kalmalıdır";
                }
                if (! in_array($mod, ['Rx', 'Yxl'], true) && $fileInfo->getFilename() !== 'MenuModel.php' && str_contains($codeOnly, 'fieldExists(')) {
                    $failures[] = "{$relPath}: Model içinde çalışma zamanı fieldExists() (SHOW COLUMNS) yasaktır; şema Migrations/ ile garanti edilmelidir";
                }
                if (preg_match('/\$(?:rxHasIpColumn|yxlHasIpColumn|hasIpColumn)\b/', $codeOnly)) {
                    $failures[] = "{$relPath}: Eski \$hasIpColumn statik önbellek özelliği kaldırılmalı";
                }
                foreach (['beforeInsert', 'afterInsert', 'beforeUpdate', 'afterUpdate', 'beforeDelete', 'afterDelete', 'beforeFind', 'afterFind'] as $cbProp) {
                    if (preg_match('/protected\s+\$' . $cbProp . '\s*=\s*\[([^\]]*)\]/', $codeOnly, $cbm)) {
                        if (preg_match_all('/[\'"]([^\'"]+)[\'"]/', $cbm[1], $fnm)) {
                            foreach ($fnm[1] as $cbFn) {
                                if (! preg_match('/function\s+' . preg_quote($cbFn, '/') . '\s*\(/', $codeOnly)) {
                                    $failures[] = "{$relPath}: '\${$cbProp}' içinde tanımlanan '{$cbFn}()' callback metodu sınıfta bulunamadı";
                                }
                            }
                        }
                    }
                }

                foreach (token_get_all($src) as $t) {
                    if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                        if (preg_match('/[çğıöşüÇĞİÖŞÜ]/u', $t[1])) {
                            $failures[] = "{$relPath}: Yorum/PHPDoc içinde Türkçe karakter bulundu (satır {$t[2]})";
                            break;
                        }
                    }
                }

                if (preg_match('/^\s*namespace\s+([^;]+);/m', $src, $nsM)
                    && preg_match('/^\s*(?:final\s+|abstract\s+)?(class|trait)\s+([A-Za-z0-9_]+)/m', $src, $typeM)
                ) {
                    $fqcn = trim($nsM[1]) . '\\' . trim($typeM[2]);
                    if (class_exists($fqcn) || trait_exists($fqcn)) {
                        $ref = new \ReflectionClass($fqcn);
                        if (! $ref->isFinal()) {
                            $failures[] = "{$relPath}: Biblio Model standardı gereği 'final class' olmalı";
                        }
                        if ($ref->getTraitNames() !== []) {
                            $failures[] = "{$relPath}: Biblio Model standardı gereği Model sınıflarında Trait kullanımı yasaktır (" . implode(', ', $ref->getTraitNames()) . ')';
                        }
                        if ($ref->getDocComment() === false) {
                            $failures[] = "{$relPath}: Sınıf PHPDoc bloğu eksik";
                        }

                        $usesMap = [];
                        if (preg_match_all('/^use\s+([^\s;]+)(?:\s+as\s+([^\s;]+))?;/m', $codeOnly, $um, PREG_SET_ORDER)) {
                            foreach ($um as $u) {
                                $uFqcn           = trim($u[1]);
                                $uAlias          = isset($u[2]) && $u[2] !== '' ? trim($u[2]) : basename(str_replace('\\', '/', $uFqcn));
                                $usesMap[$uAlias] = $uFqcn;
                            }
                        }
                        if (preg_match_all('/\b([A-Z][A-Za-z0-9_]*)::([a-zA-Z_][A-Za-z0-9_]*)\s*\(/', $codeOnly, $sm, PREG_SET_ORDER)) {
                            foreach ($sm as $call) {
                                $cCls  = $call[1];
                                $cMeth = $call[2];
                                if (in_array($cCls, ['self', 'static', 'parent'], true)) {
                                    continue;
                                }
                                $targetFqcn = $usesMap[$cCls] ?? (trim($nsM[1]) . '\\' . $cCls);
                                if (str_starts_with($targetFqcn, 'Modules\\') && class_exists($targetFqcn) && ! method_exists($targetFqcn, $cMeth)) {
                                    $failures[] = "{$relPath}: Var olmayan '{$targetFqcn}::{$cMeth}()' statik metoduna çağrı bulundu";
                                }
                            }
                        }

                        if (! in_array($mod, ['Rx', 'Yxl'], true)) {
                            foreach ($ref->getReflectionConstants() as $rc) {
                                if ($rc->getDeclaringClass()->getName() !== $fqcn) {
                                    continue;
                                }
                                $cDoc = (string) $rc->getDocComment();
                                if ($cDoc === '' || ! str_contains($cDoc, '@var')) {
                                    $failures[] = "{$relPath}::{$rc->getName()}: Sabit PHPDoc içinde @var etiketi eksik";
                                }
                            }
                        }

                        $modelLifecycleHooks = [
                            'initialize', 'shouldUpdate', 'validateID',
                            'doFind', 'doFindAll', 'doFirst', 'doInsert', 'doUpdate',
                            'doDelete', 'doPurgeDeleted', 'doOnlyDeleted', 'doReplace', 'doErrors',
                        ];

                        $normFile        = strtolower(str_replace('\\', '/', (string) realpath($absPath)));
                        $declaredMethods = 0;
                        foreach ($ref->getMethods() as $rm) {
                            $mFile = $rm->getFileName() ? strtolower(str_replace('\\', '/', (string) realpath($rm->getFileName()))) : '';
                            if ($mFile !== $normFile) {
                                continue;
                            }
                            $declaredMethods++;
                            if (($rm->isPrivate() || $rm->isProtected())
                                && ! in_array($rm->getName(), $modelLifecycleHooks, true)
                                && ! preg_match('/(\$this->|(?:self|static)::|[\'"])' . preg_quote($rm->getName(), '/') . '\b/', $codeOnly)
                            ) {
                                $failures[] = "{$relPath}::{$rm->getName()}(): Final Model içinde hiç çağrılmayan ölü private/protected metot (DOC-04)";
                            }
                            if ($rm->getName() !== '__construct' && $rm->getReturnType() === null) {
                                $failures[] = "{$relPath}::{$rm->getName()}(): Metot dönüş tipi (return type) eksik";
                            }
                            $doc = $rm->getDocComment();
                            if ($doc === false) {
                                $failures[] = "{$relPath}::{$rm->getName()}(): Metot PHPDoc bloğu eksik";
                                continue;
                            }
                            if ($rm->getName() !== '__construct' && ! str_contains($doc, '@return')) {
                                $failures[] = "{$relPath}::{$rm->getName()}(): PHPDoc içinde @return etiketi eksik";
                            }
                            foreach ($rm->getParameters() as $rp) {
                                if (! preg_match('/@param\s+[^\n]*\$' . preg_quote($rp->getName(), '/') . '\b/', $doc)) {
                                    $failures[] = "{$relPath}::{$rm->getName()}(): '\${$rp->getName()}' parametresi için @param etiketi eksik";
                                }
                            }
                        }
                        if ($declaredMethods === 0) {
                            $failures[] = "{$relPath}: İçi boş (0 metotlu) taslak Model yasaktır; ilgili sorgu metotları Model içinde kapsüllenmeli";
                        }
                    }
                }
            }

            if ($modModelCount === 0) {
                $failures[] = "{$mod}/Models: Gerçek Model sınıfı içermeyen boş Models/ klasörü bulunmamalı (AGENTS.md §0.2)";
            }
        }

        return [$failures, $totalModelFiles];
    }
}
