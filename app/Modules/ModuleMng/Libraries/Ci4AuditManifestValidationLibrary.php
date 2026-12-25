<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * Ci4AuditManifestValidationLibrary
 *
 * Helper audit library for `php spark ci4:audit` (`Ci4GuideAudit`) covering:
 * - Check #14: Runtime View & DOM verification (`auditRuntimeDomViews`)
 * - Check #15: Live database schema, Model column integrity & `ONLY_FULL_GROUP_BY` (`auditDatabaseModelsAndColumns`)
 * - Check #16: View `$this->include()` variable scope isolation (`auditViewIncludeScopes`)
 * - Check #17: Official CI4 Validation & Biblio Gold Standard architecture (`auditValidationStandards`)
 */
final class Ci4AuditManifestValidationLibrary
{
    /**
     * Returns PHP source without comments, so checks do not match text inside comments.
     *
     * @param string $src PHP source code
     *
     * @return string PHP source code without comments
     */
    public static function stripComments(string $src): string
    {
        $out = '';
        foreach (token_get_all($src) as $t) {
            if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $out .= is_array($t) ? $t[1] : $t;
        }

        return $out;
    }

    /**
     * Check #14: Executes runtime View rendering and DOM assertions using `TestResponse` and `DOMParser`.
     *
     * @param string $modulesDir Absolute path of `app/Modules`
     *
     * @return list<string> List of runtime DOM verification failures
     */
    public static function auditRuntimeDomViews(string $modulesDir): array
    {
        $domFailures   = [];
        $origRequest   = service('request');
        $session       = session();
        $hasPrevEngine = $session->has('frontend_engine');
        $prevEngine    = $session->get('frontend_engine');
        try {
            \Config\Services::injectMock('request', \Config\Services::incomingrequest(null, false));
            \Config\Services::resetSingle('security');

            $buildTestResponse = static function (string $viewName, array $data): \CodeIgniter\Test\TestResponse {
                $obLevel = ob_get_level();
                try {
                    $html = view($viewName, $data, ['saveData' => false]);
                } catch (\Throwable $e) {
                    while (ob_get_level() > $obLevel) {
                        ob_end_clean();
                    }
                    throw $e;
                }
                $resp = clone service('response');
                $resp->setStatusCode(200)->setBody($html);

                return new \CodeIgniter\Test\TestResponse($resp);
            };

            // 14a. Master Layout & Dashboard in HTML Mode
            session()->set('frontend_engine', 'html');
            $dashHtmlRes = $buildTestResponse('Modules\ThemeMng\Views\dashboard\main\index', [
                'frontendEngine' => 'html',
                'viewFolder'     => 'dashboard',
                'subViewFolder'  => 'main',
            ]);
            if (! $dashHtmlRes->isOK()
                || ! $dashHtmlRes->seeElement('#ci4-html-main')
                || ! $dashHtmlRes->seeXPath('//meta[@name="' . csrf_header() . '"]')
            ) {
                $domFailures[] = 'ThemeMng Dashboard (HTML mode) DOM/CSRF meta check failed';
            }

            // 14b. Master Layout & Dashboard in Vue 3 SPA Mode
            session()->set('frontend_engine', 'vue');
            $dashVueRes = $buildTestResponse('Modules\ThemeMng\Views\dashboard\main\index', [
                'frontendEngine' => 'vue',
                'viewFolder'     => 'dashboard',
                'subViewFolder'  => 'main',
            ]);
            if (! $dashVueRes->isOK()
                || ! $dashVueRes->seeElement('#app')
                || ! $dashVueRes->dontSeeElement('#ci4-html-main')
            ) {
                $domFailures[] = 'ThemeMng Dashboard (Vue SPA mode) dual-engine DOM isolation failed';
            }

            // 14c. Canonical CRUD Reference (`Biblio`) List & Form Views (`see`, `seeLink`, `seeInField`, `seeXPath`)
            if (is_dir($modulesDir . '/Biblio')) {
                session()->set('frontend_engine', 'html');
                $bookListRes = $buildTestResponse('Modules\Biblio\Views\bibliobook\list\index', [
                    'frontendEngine' => 'html',
                    'viewFolder'     => 'bibliobook',
                    'subViewFolder'  => 'list',
                    'books'          => [],
                    'authors'        => [],
                    'category'       => [],
                    'totalBooks'     => 0,
                ]);
                if (! $bookListRes->isOK()
                    || ! $bookListRes->see(lang('Book.list_title'), 'h1')
                    || ! $bookListRes->seeLink(lang('Book.add_new'))
                    || ! $bookListRes->seeXPath('//div[@x-data="bookListPage()"]')
                ) {
                    $domFailures[] = 'BiblioBook List (HTML mode) DOM assertion (see/seeLink/seeXPath) failed';
                }

                // Pass the same keys the controller passes (`BiblioBookController::edit()`), not the
                // view-internal variables: the view must derive `$bId`, `$bName`, ... from `$book` itself.
                $bookEditRes = $buildTestResponse('Modules\Biblio\Views\bibliobook\edit\index', [
                    'frontendEngine' => 'html',
                    'viewFolder'     => 'bibliobook',
                    'subViewFolder'  => 'edit',
                    'book'           => new \Modules\Biblio\Entities\BiblioBook([
                        'id'           => 1,
                        'name'         => 'CI4 Test Kitap',
                        'isbn'         => '9789750000001',
                        'is_active'    => 1,
                        'description'  => '',
                        'author_id'    => 0,
                        'category_id'  => null,
                        'publish_date' => '',
                        'editor'       => '',
                        'updated_at'   => '',
                        'image'        => '',
                    ]),
                    'authors'          => [],
                    'category'         => [],
                    'galleryImages'    => [],
                    'singingDayRanges' => [],
                    'activityLogs'     => [],
                ]);
                if (! $bookEditRes->isOK()
                    || ! $bookEditRes->seeInField('name', 'CI4 Test Kitap')
                    || ! $bookEditRes->seeInField('isbn', '9789750000001')
                    || ! $bookEditRes->seeXPath('//form[contains(@action, "/bibliobook/update/1")]')
                ) {
                    $domFailures[] = 'BiblioBook Edit (HTML mode) DOM assertion (seeInField/seeXPath) failed';
                }
            }

            // 14d. Error 404 View Render Check
            session()->set('frontend_engine', 'html');
            $err404Res = $buildTestResponse('Modules\ThemeMng\Views\errors\html\error_404', [
                'message' => 'Test 404 Not Found',
            ]);
            if (! $err404Res->isOK() || ! $err404Res->see('404')) {
                $domFailures[] = 'ThemeMng error_404 View DOM assertion failed';
            }

            // 14e. ModuleMng Main & Edit Workspace View Render Check
            session()->set('frontend_engine', 'html');
            $liveModules = array_values(ModuleManager::getInstalledModulesWithStatus());
            $liveTabs    = array_values(ModuleManager::getSettingsTabs());
            $modMngRes   = $buildTestResponse('Modules\ModuleMng\Views\modulemng\index', [
                'frontendEngine'     => 'html',
                'installedModules'   => $liveModules,
                'moduleSettingsTabs' => $liveTabs,
                'coreCount'          => count(array_filter($liveModules, static fn (array $m): bool => ! empty($m['isCore']))),
                'activeCount'        => count(array_filter($liveModules, static fn (array $m): bool => empty($m['isCore']) && ($m['installed'] ?? true) !== false && ! empty($m['enabled']))),
                'passiveCount'       => count(array_filter($liveModules, static fn (array $m): bool => empty($m['isCore']) && ($m['installed'] ?? true) !== false && empty($m['enabled']))),
                'uninstalledCount'   => count(array_filter($liveModules, static fn (array $m): bool => empty($m['isCore']) && ($m['installed'] ?? true) === false)),
            ]);
            if (! $modMngRes->isOK() || ! $modMngRes->see(lang('ModuleMng.title'), 'h1')) {
                $domFailures[] = 'ModuleMng View (HTML mode) DOM assertion failed';
            }
        } catch (\Throwable $e) {
            $domFailures[] = 'Exception during runtime View render: ' . $e->getMessage();
        } finally {
            if ($hasPrevEngine) {
                $session->set('frontend_engine', $prevEngine);
            } else {
                $session->remove('frontend_engine');
            }
            \Config\Services::injectMock('request', $origRequest);
            // Views share data through `$this->setData()` on the shared renderer; drop it so the
            // test data rendered here cannot leak into later renders in the same process.
            \Config\Services::resetSingle('renderer');
            \Config\Services::resetSingle('security');
        }

        return $domFailures;
    }

    /**
     * Finds views that use a variable which is only assigned inside a partial they include.
     *
     * CI4 renders every `$this->include()` in its own scope, so such a variable is undefined in the
     * including view ("Undefined variable" at runtime). Assignments of the `$x = $x ?? ...` / `$x ??= ...`
     * form only provide defaults for data passed by the controller and are not counted as definitions.
     *
     * @param string $modulesDir Absolute path of `app/Modules`
     *
     * @return list<string> One entry per `view <- partial: $variable` problem
     */
    public static function auditViewIncludeScopes(string $modulesDir): array
    {
        $assigned = static function (string $src): array {
            $vars = [];
            $toks = token_get_all($src);
            $n    = count($toks);
            for ($i = 0; $i < $n; $i++) {
                if (! is_array($toks[$i]) || $toks[$i][0] !== T_VARIABLE || $toks[$i][1] === '$this') {
                    continue;
                }
                $j = $i + 1;
                while ($j < $n && is_array($toks[$j]) && $toks[$j][0] === T_WHITESPACE) {
                    $j++;
                }
                if ($j < $n && $toks[$j] === '=') {
                    // `$x = $x ?? ...` is a default for controller data, not a definition
                    $k = $j + 1;
                    while ($k < $n && is_array($toks[$k]) && $toks[$k][0] === T_WHITESPACE) {
                        $k++;
                    }
                    if (! ($k < $n && is_array($toks[$k]) && $toks[$k][1] === $toks[$i][1])) {
                        $vars[$toks[$i][1]] = true;
                    }
                }
            }

            return $vars;
        };
        $resolve = static function (string $ref) use ($modulesDir): ?string {
            $ref = str_replace('\\\\', '\\', $ref);
            if (preg_match('/^Modules\\\\([^\\\\]+)\\\\(.+)$/', $ref, $m)) {
                $f = $modulesDir . '/' . $m[1] . '/' . str_replace('\\', '/', $m[2]) . '.php';

                return is_file($f) ? $f : null;
            }

            return null;
        };

        $failures = [];
        $views    = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modulesDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($views as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (! str_ends_with($path, '.php') || ! str_contains($path, '/Views/')) {
                continue;
            }
            $src = (string) file_get_contents($path);
            if (! preg_match_all("/\\\$this->(?:setData\\([^;]*?\\)->)?include\\(\\s*['\"]([^'\"]+)['\"]/s", $src, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $own = $assigned($src);
            foreach ($m[1] as [$ref, $offset]) {
                $partial = $resolve($ref);
                if ($partial === null) {
                    continue;
                }
                $after = substr($src, $offset);
                foreach (array_keys($assigned((string) file_get_contents($partial))) as $var) {
                    if (isset($own[$var])) {
                        continue;
                    }
                    // A hard use (not guarded by `??`) after the include
                    if (preg_match('/' . preg_quote($var, '/') . '\b(?!\s*\?\?)(?!\s*=[^=>])/', $after)) {
                        $failures[] = substr($path, strlen(str_replace('\\', '/', $modulesDir)) + 1) . " <- {$var}";
                    }
                }
            }
        }

        return array_values(array_unique($failures));
    }

    /**
     * Audits all module Models, Query Builder column references, and live MySQL schema compatibility.
     *
     * @param string       $modulesDir Absolute path of `app/Modules`
     * @param list<string> $modules    Discovered module directory names
     *
     * @return list<string> List of detected schema or model compliance failures
     */
    public static function auditDatabaseModelsAndColumns(string $modulesDir, array $modules): array
    {
        $failures = [];

        try {
            $db        = \Config\Database::connect();
            $tables    = $db->listTables();
            $allCols   = ['text' => true]; // 'text' alias used in LocationService::getCountries()
            $tableCols = [];

            foreach ($tables as $t) {
                $tableCols[$t] = [];
                foreach ($db->getFieldData($t) as $col) {
                    $allCols[$col->name]        = true;
                    $tableCols[$t][$col->name] = true;
                }
            }

            foreach ($modules as $mod) {
                $modPath = $modulesDir . '/' . $mod;
                $it      = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modPath));
                foreach ($it as $f) {
                    if (! $f->isFile() || $f->getExtension() !== 'php') {
                        continue;
                    }
                    $file = $f->getPathname();
                    $norm = str_replace('\\', '/', $file);
                    $rel  = str_replace(str_replace('\\', '/', ROOTPATH), '', $norm);

                    if (str_contains($rel, '/Migrations/')) {
                        $migClean = self::stripComments((string) file_get_contents($file));
                        if (str_contains($migClean, 'simpleQuery(') || str_contains($migClean, 'schema.sql') || preg_match('/\bALTER\s+TABLE\b/i', $migClean)) {
                            $failures[] = "{$rel}: Migration must use \$this->forge instead of simpleQuery/schema.sql/raw ALTER TABLE";
                        }
                        continue;
                    }

                    if (str_contains($rel, '/Views/') || str_contains($rel, '/Language/') || str_contains($rel, '/Seeds/') || str_contains($rel, '/Commands/')) {
                        continue;
                    }

                    $code      = (string) file_get_contents($file);
                    $cleanCode = self::stripComments($code);

                    // No runtime DDL inside Models or Model Traits
                    if (str_contains($rel, '/Models/') && preg_match('/\b(CREATE\s+TABLE|ALTER\s+TABLE|DROP\s+TABLE|RENAME\s+TABLE|TRUNCATE\s+TABLE)\b|->truncate\s*\(/i', $cleanCode, $ddlMatch)) {
                        $failures[] = "{$rel}: Model contains runtime DDL/TRUNCATE ({$ddlMatch[0]})";
                    }

                    // Every manual transBegin() must verify transStatus() or enable transException(true)
                    if (str_contains($cleanCode, '->transBegin(') && ! str_contains($cleanCode, '->transStatus(') && ! str_contains($cleanCode, '->transException(true)')) {
                        $failures[] = "{$rel}: Manual transBegin() without transStatus() or transException(true)";
                    }

                    // Model __construct() & Schema ($table, $primaryKey, $allowedFields) check
                    if (str_contains($rel, '/Models/') && ! str_contains($rel, '/Traits/') && preg_match('/namespace\s+([^;]+);/', $code, $nsMatch) && preg_match('/class\s+(\w+)\s+extends\s+Model\b/', $code, $clMatch)) {
                        if (preg_match('/function\s+__construct\s*\(/', $cleanCode)) {
                            $failures[] = "{$rel}: Model uses __construct() instead of initialize()";
                        }

                        $fqcn = trim($nsMatch[1]) . '\\' . trim($clMatch[1]);
                        if (class_exists($fqcn)) {
                            $ref = new \ReflectionClass($fqcn);
                            if (! $ref->isAbstract()) {
                                $inst    = new $fqcn();
                                $tblProp = $ref->getProperty('table');
                                $mTable  = (string) $tblProp->getValue($inst);

                                $pkProp = $ref->getProperty('primaryKey');
                                $mPk    = (string) $pkProp->getValue($inst);

                                $afProp   = $ref->getProperty('allowedFields');
                                $mAllowed = (array) $afProp->getValue($inst);

                                if (! isset($tableCols[$mTable])) {
                                    $failures[] = "{$fqcn}: table '{$mTable}' does not exist in DB";
                                } else {
                                    if (! isset($tableCols[$mTable][$mPk])) {
                                        $failures[] = "{$fqcn}: primaryKey '{$mPk}' does not exist in '{$mTable}'";
                                    }
                                    foreach ($mAllowed as $afCol) {
                                        if (! isset($tableCols[$mTable][$afCol])) {
                                            $failures[] = "{$fqcn}: allowedField '{$afCol}' does not exist in '{$mTable}'";
                                        }
                                    }
                                }
                            }
                        }
                    }

                    // Scan literal column names in Query Builder calls against live DB columns
                    foreach (explode("\n", $code) as $idx => $line) {
                        $ln = $idx + 1;
                        if (preg_match_all('/->(where|orWhere|whereIn|orWhereIn|whereNotIn|like|orLike|notLike|orNotLike|orderBy|groupBy|selectMax|selectMin)\s*\(\s*[\'"]([a-zA-Z0-9_.\s!=<>]+)[\'"]/', $line, $matches, PREG_SET_ORDER)) {
                            foreach ($matches as $m) {
                                $rawCol = trim($m[2]);
                                $clean  = trim((string) preg_replace('/\s+(!=|<>|>=|<=|>|<|IS NULL|IS NOT NULL|ASC|DESC|RANDOM).*$/i', '', $rawCol));
                                if ($clean === '' || str_ends_with($clean, '.') || str_contains($clean, '(') || str_contains($clean, ',')) {
                                    continue;
                                }
                                if (str_contains($clean, '.')) {
                                    [$tblOrAlias, $colName] = explode('.', $clean, 2);
                                    if ($colName === '*' || $colName === '') {
                                        continue;
                                    }
                                    if (isset($tableCols[$tblOrAlias]) && ! isset($tableCols[$tblOrAlias][$colName])) {
                                        $failures[] = "{$rel}:{$ln} invalid column '{$tblOrAlias}.{$colName}'";
                                    } elseif (! isset($tableCols[$tblOrAlias]) && ! isset($allCols[$colName])) {
                                        $failures[] = "{$rel}:{$ln} unknown column '{$clean}'";
                                    }
                                } elseif (! isset($allCols[$clean])) {
                                    $failures[] = "{$rel}:{$ln} unknown column '{$clean}'";
                                }
                            }
                        }
                    }
                }
            }

            // Runtime ONLY_FULL_GROUP_BY verification
            $db->query("SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
            if (class_exists(\Modules\Rx\Models\RxUrunModel::class)) {
                (new \Modules\Rx\Models\RxUrunModel())->getUrunAllLike(['name' => 'a', 'barcode' => '869'], [], 'name ASC', 5, 0);
                (new \Modules\Rx\Models\RxSalePriceModel())->searchProducts('parol', 1);
                (new \Modules\Rx\Models\RxBiodermaKartModel())->getKartAllLike(['rxbiodermakart.card_no' => '1'], [], null, 'card_no ASC', 5, 0);
            }
        } catch (\Throwable $e) {
            $failures[] = 'SQL/ONLY_FULL_GROUP_BY exception: ' . $e->getMessage();
        }

        return $failures;
    }

    /**
     * Check #17: Audits all module `Validation/*Validation.php` classes against Official CI4 and Biblio Gold Standard rules.
     *
     * @param string       $modulesDir Absolute path of `app/Modules`
     * @param list<string> $modules    Discovered module directory names
     *
     * @return array{0: list<string>, 1: list<string>} Tuple of `[valFailures, valFiles]`
     */
    public static function auditValidationStandards(string $modulesDir, array $modules): array
    {
        $valFailures  = [];
        $valConfig    = config('Validation');
        $allowedRules = [
            \CodeIgniter\Validation\StrictRules\CreditCardRules::class,
            \CodeIgniter\Validation\StrictRules\FileRules::class,
            \CodeIgniter\Validation\StrictRules\FormatRules::class,
            \CodeIgniter\Validation\StrictRules\Rules::class,
            \CodeIgniter\Shield\Authentication\Passwords\ValidationRules::class,
        ];
        foreach ($valConfig->ruleSets as $rsClass) {
            if (! in_array($rsClass, $allowedRules, true)) {
                $valFailures[] = "Config\\Validation::\$ruleSets içinde standart dışı sınıf: {$rsClass}";
            }
        }

        // Check for inline validateData($data, [...]) arrays in Controllers/Traits
        foreach ($modules as $mod) {
            $ctrlDir = $modulesDir . '/' . $mod . '/Controllers';
            if (! is_dir($ctrlDir)) {
                continue;
            }
            $cIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($ctrlDir, \FilesystemIterator::SKIP_DOTS));
            foreach ($cIt as $cf) {
                if (! $cf->isFile() || $cf->getExtension() !== 'php') {
                    continue;
                }
                $cCode = self::stripComments((string) file_get_contents($cf->getPathname()));
                if (preg_match('/\$this->validateData\s*\(\s*[^,]+\s*,\s*\[/', $cCode)
                    || preg_match('/\$(?:rules|itemRules?)\s*=\s*\[/', $cCode)
                ) {
                    $cRel          = substr(str_replace('\\', '/', $cf->getPathname()), strlen(str_replace('\\', '/', $modulesDir)) + 1);
                    $valFailures[] = "{$cRel} (Controller içinde satır içi validateData kural dizisi yasak; Validation sınıfı kullanılmalı)";
                }
            }
        }

        // Build map of module and per-model VARCHAR column lengths for schema overflow checks
        $modColLengths   = [];
        $modelColLengths = [];
        try {
            $db     = \Config\Database::connect();
            $sRows  = $db->query('SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()')->getResultArray();
            $tblLen = [];
            foreach ($sRows as $sr) {
                if ($sr['CHARACTER_MAXIMUM_LENGTH'] !== null && in_array($sr['DATA_TYPE'], ['varchar', 'char'], true)) {
                    $tblLen[$sr['TABLE_NAME']][$sr['COLUMN_NAME']] = (int) $sr['CHARACTER_MAXIMUM_LENGTH'];
                }
            }
            foreach ($modules as $mod) {
                foreach (glob($modulesDir . '/' . $mod . '/Models/*.php') ?: [] as $mf) {
                    $mSrc = (string) file_get_contents($mf);
                    if (preg_match('/\$table\s*=\s*[\'"]([^\'"]+)[\'"]/', $mSrc, $tm) && isset($tblLen[$tm[1]])) {
                        $modelColLengths[$mod][basename($mf, '.php')] = $tblLen[$tm[1]];
                        foreach ($tblLen[$tm[1]] as $cName => $cMax) {
                            $modColLengths[$mod][$cName] = isset($modColLengths[$mod][$cName])
                                ? min($modColLengths[$mod][$cName], $cMax)
                                : $cMax;
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        $valFiles = array_merge(
            glob($modulesDir . '/*/Validation/*.php') ?: [],
            glob($modulesDir . '/*/Validation/*/*.php') ?: []
        );
        foreach ($valFiles as $vf) {
            $vSrc  = (string) file_get_contents($vf);
            $vCode = self::stripComments($vSrc);
            $vRel  = substr(str_replace('\\', '/', $vf), strlen(str_replace('\\', '/', $modulesDir)) + 1);
            $vMod  = explode('/', $vRel)[0];

            if (str_contains($vSrc, "\r")) {
                $valFailures[] = "{$vRel} (CRLF satır sonu bulundu; LF olmalı)";
            }
            $vLines = substr_count($vSrc, "\n") + 1;
            $vBytes = strlen($vSrc);
            if ($vLines > 780 || $vBytes > 44500) {
                $valFailures[] = "{$vRel} (Okuma sınırı aşıldı: {$vLines} satır / {$vBytes} bayt)";
            }
            if (! str_contains($vCode, 'declare(strict_types=1)')) {
                $valFailures[] = "{$vRel} (declare(strict_types=1) eksik)";
            }
            foreach (token_get_all($vSrc) as $vTok) {
                if (is_array($vTok) && in_array($vTok[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    if (preg_match('/[çğıöşüÇĞİÖŞÜ]/u', $vTok[1])) {
                        $valFailures[] = "{$vRel}:{$vTok[2]} (AGENTS.md §0.7 ihlali: Türkçe yorum bulundu)";
                        break;
                    }
                }
            }
            if (preg_match('/service\s*\(\s*[\'"]request[\'"]\s*\)|->getPost\s*\(|->getGet\s*\(|->getVar\s*\(/', $vCode)) {
                $valFailures[] = "{$vRel} (Validation sınıfı içinde doğrudan Request okuması yasak; Closure \$value/\$data kullanılmalı)";
            }

            // Official CI4 File Upload Rule Guard: permit_empty must never be combined with file rules (libraries/validation.html)
            if (preg_match('/permit_empty[^\'"\n]*\b(is_image|mime_in|ext_in|max_size|max_dims|min_dims|uploaded)\b|\b(is_image|mime_in|ext_in|max_size|max_dims|min_dims|uploaded)\b[^\'"\n]*permit_empty/', $vCode)) {
                $valFailures[] = "{$vRel} (Dosya yükleme kuralları ile permit_empty birleştirilemez — libraries/validation.html)";
            }

            // Hardcoded plain-text labels and eager lang() labels are forbidden outside deferred legacy modules (`Rx`, `Yxl`)
            if (! in_array($vMod, ['Rx', 'Yxl'], true) && preg_match('/[\'"]label[\'"]\s*=>\s*lang\s*\(/', $vCode)) {
                $valFailures[] = "{$vRel} (VAL-01 ihlali: 'label' içinde peşin lang() yerine resmi 'Module.key' nokta sözdizimi kullanılmalı)";
            }
            if (preg_match_all('/[\'"]label[\'"]\s*=>\s*[\'"]([^\'"]+)[\'"]/', $vCode, $lblMatches)) {
                foreach ($lblMatches[1] as $lblVal) {
                    if (! preg_match('/^[A-Za-z0-9_]+\.[A-Za-z0-9_.]+$/', $lblVal)) {
                        $valFailures[] = "{$vRel} (Sabit metin 'label' yasak; resmi 'Module.key' dil anahtarı kullanılmalı: {$lblVal})";
                    } else {
                        foreach (['tr', 'en', 'de'] as $loc) {
                            if (lang($lblVal, [], $loc) === $lblVal) {
                                $valFailures[] = "{$vRel} (Eksik {$loc} label dil anahtarı: {$lblVal})";
                            }
                        }
                    }
                }
            }

            // Loose valid_url and unparameterized valid_date check
            if (preg_match('/\bvalid_url\b(?!_strict)/', $vCode)) {
                $valFailures[] = "{$vRel} (valid_url yerine resmi kılavuzun önerdiği valid_url_strict kullanılmalı)";
            }
            if (preg_match('/(?<![\'".])\bvalid_date\b(?!\[)/', $vCode)) {
                $valFailures[] = "{$vRel} (valid_date kuralında format parametresi zorunludur: valid_date[Y-m-d])";
            }

            // Verify TR, EN & DE translation keys used in errors arrays and reject eager lang() calls (VAL-01)
            if (preg_match_all('/[\'"]errors[\'"]\s*=>\s*\[(.*?)\]/s', $vCode, $errBlocks)) {
                foreach ($errBlocks[1] as $eb) {
                    if (preg_match('/\blang\s*\(/', $eb)) {
                        $valFailures[] = "{$vRel} (VAL-01 ihlali: 'errors' dizisinde doğrudan lang() yerine çeviri anahtarı string'i kullanılmalı)";
                    }
                    if (preg_match_all('/=>\s*[\'"]([A-Za-z0-9_]+\.[A-Za-z0-9_.]+)[\'"]/', $eb, $km)) {
                        foreach ($km[1] as $langKey) {
                            foreach (['tr', 'en', 'de'] as $loc) {
                                if (lang($langKey, [], $loc) === $langKey) {
                                    $valFailures[] = "{$vRel} (Eksik {$loc} dil anahtarı: {$langKey})";
                                }
                            }
                        }
                    }
                }
            }

            // Verify final class, zero traits, complete PHPDoc (@param/@return), structured rule arrays, and DB VARCHAR(N) column limits
            if (preg_match('/namespace\s+([^;]+);/', $vCode, $nsM) && preg_match('/class\s+(\w+)/', $vCode, $clM)) {
                $vFqcn = trim($nsM[1]) . '\\' . trim($clM[1]);
                if (class_exists($vFqcn)) {
                    $vRef = new \ReflectionClass($vFqcn);
                    if (! $vRef->isFinal()) {
                        $valFailures[] = "{$vRel} (Biblio Validation standardı: 'final class' olmalı)";
                    }
                    if ($vRef->getTraitNames() !== []) {
                        $valFailures[] = "{$vRel} (Validation sınıflarında Trait kullanımı yasaktır)";
                    }
                    $vClassDoc = $vRef->getDocComment();
                    if ($vClassDoc === false || trim($vClassDoc) === '') {
                        $valFailures[] = "{$vRel} (Sınıf seviyesi PHPDoc eksik)";
                    }
                    foreach ($vRef->getReflectionConstants() as $vConst) {
                        if ($vConst->getDeclaringClass()->getName() !== $vFqcn) {
                            continue;
                        }
                        if ($vConst->getDocComment() === false) {
                            $valFailures[] = "{$vRel}::{$vConst->getName()} (Sabit PHPDoc eksik)";
                        }
                    }
                    foreach ($vRef->getMethods() as $vm) {
                        if ($vm->getDeclaringClass()->getName() !== $vFqcn) {
                            continue;
                        }
                        $vmDoc = $vm->getDocComment();
                        if ($vmDoc === false || trim($vmDoc) === '') {
                            $valFailures[] = "{$vRel}::{$vm->getName()}() (Metot PHPDoc eksik)";
                        } else {
                            foreach ($vm->getParameters() as $vp) {
                                if (! preg_match('/@param\s+[^\n]*\$' . preg_quote($vp->getName(), '/') . '\b/', $vmDoc)) {
                                    $valFailures[] = "{$vRel}::{$vm->getName()}() (@param \${$vp->getName()} PHPDoc etiketi eksik)";
                                }
                            }
                            if (! str_contains($vmDoc, '@return')) {
                                $valFailures[] = "{$vRel}::{$vm->getName()}() (@return PHPDoc etiketi eksik)";
                            }
                        }

                        if (! $vm->isPublic() || ! $vm->isStatic() || $vm->getNumberOfRequiredParameters() > 0) {
                            continue;
                        }
                        try {
                            $rulesArr = $vm->invoke(null);
                            if (! is_array($rulesArr)) {
                                continue;
                            }
                            foreach ($rulesArr as $fName => $fDef) {
                                if (! is_array($fDef) || ! array_key_exists('rules', $fDef)) {
                                    $valFailures[] = "{$vRel}::{$vm->getName()}[{$fName}] (Biblio standardı: düz string yerine ['rules' => ...] yapısal dizi olmalı)";
                                }
                                $rVal = is_array($fDef) ? ($fDef['rules'] ?? '') : $fDef;
                                $rStr = is_array($rVal) ? implode('|', array_filter($rVal, 'is_string')) : (string) $rVal;
                                $expectedModel = preg_replace('/Validation$/', 'Model', trim($clM[1])) ?? '';
                                $dbLen         = $modelColLengths[$vMod][$expectedModel][$fName]
                                    ?? $modColLengths[$vMod][$fName]
                                    ?? null;
                                if (preg_match('/max_length\[(\d+)\]/', $rStr, $mlM) && $dbLen !== null) {
                                    $ruleLen = (int) $mlM[1];
                                    if ($ruleLen > $dbLen) {
                                        $valFailures[] = "{$vRel}::{$vm->getName()}[{$fName}] max_length[{$ruleLen}] > DB VARCHAR({$dbLen})";
                                    }
                                }
                            }
                        } catch (\Throwable $e) {
                        }
                    }
                }
            }
        }

        return [$valFailures, $valFiles];
    }
}
