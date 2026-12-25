<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * Ci4AuditSecurityAndParityLibrary — Additional Security & Dual-Engine Parity Rules for `ci4:audit`
 *
 * Enforces workspace-wide architectural gates discovered during cross-module security & parity audits:
 * - Isolated named throttle buckets and mandatory throttling on REST API v1 route groups (`#8`)
 * - Fail-closed RBAC checks in Controllers/Models, PAT scope checks (`tokenCan`) in API v1,
 *   no dummy `validateData()` arrays, and no raw `$e->getMessage()` leaks in Controller responses (`#11`)
 * - Core <-> optional module isolation and `requires` manifest boundary enforcement (`#9`, `MOD-08`)
 * - Vue `<script setup>` ordering (both modules and `frontend/src/components/`), zero 2nd-arg `t()` fallbacks,
 *   zero `*I18n` JS dictionaries, zero `location.reload()`, zero `Swal` / legacy Lucide icons,
 *   valid PrimeIcons v8 (`pi-*`) verification against `primeicons.css`, zero legacy palette classes in core shell,
 *   reactive `expected_updated_at` bindings, and guarded `.json().catch(...)` in `script.php` (`#23`)
 */
final class Ci4AuditSecurityAndParityLibrary
{
    /**
     * Verifies named throttle buckets and API v1 rate limiting across all module `Config/Routes.php` files.
     *
     * @param string       $modulesDir Absolute path to `app/Modules`
     * @param list<string> $modules    Discovered module directory names
     *
     * @return list<string> List of violation messages
     */
    public static function auditApiV1RouteThrottleStandards(string $modulesDir, array $modules): array
    {
        $failures = [];

        foreach ($modules as $mod) {
            $routeFile = $modulesDir . '/' . $mod . '/Config/Routes.php';
            if (! is_file($routeFile)) {
                continue;
            }

            $code = Ci4AuditManifestValidationLibrary::stripComments((string) file_get_contents($routeFile));
            if (preg_match('/\bthrottle:\d++,\d++(?!\s*,)/', $code)) {
                $failures[] = "{$mod}: Config/Routes.php throttle filtresinde izole kova adı belirtilmeli ('throttle:limit,seconds,bucket')";
            }
            if (str_contains($code, 'api/v1') && ! preg_match('/[\'"]throttle:/', $code)) {
                $failures[] = "{$mod}: Config/Routes.php içinde 'api/v1' rotaları için 'throttle' hız sınırı zorunludur";
            }
            $isCoreMod = in_array($mod, ['ThemeMng', 'UserMng', 'RoleMng', 'MenuMng', 'SettingsMng', 'ModuleMng', 'Profile', 'LegalMng'], true);
            $failures  = array_merge($failures, self::checkMutatingRoutesCsrf($mod, $code, $isCoreMod));
            $evFile    = $modulesDir . '/' . $mod . '/Config/Events.php';
            if ($isCoreMod && is_file($evFile)) {
                $evCode = Ci4AuditManifestValidationLibrary::stripComments((string) file_get_contents($evFile));
                if (! preg_match('/^\s*namespace\s+Modules\\\\' . preg_quote($mod, '/') . '\\\\Config\s*;/m', $evCode)) {
                    $failures[] = "{$mod}: Config/Events.php içinde 'namespace Modules\\{$mod}\\Config;' zorunludur";
                }
            }
        }

        return $failures;
    }

    /**
     * Verifies that state-changing routes (`post`, `put`, `patch`, `delete`) outside API token
     * route groups are covered by a `'csrf'` filter at either group or route level.
     *
     * @param string $mod       Module folder name
     * @param string $code      Comment-stripped `Config/Routes.php` source code
     * @param bool   $isCoreMod Whether to enforce strict single-pass group filter ordering (extended to optional modules under DEBT-03)
     *
     * @return list<string> List of violation messages
     */
    private static function checkMutatingRoutesCsrf(string $mod, string $code, bool $isCoreMod = false): array
    {
        $failures       = [];
        $groupCsrfOk    = false;
        $groupHasAuth   = false;
        $groupAuthWarn  = false;
        $braceDepth     = 0;
        $inGroup        = false;
        $inTokenClosure = false;

        foreach (preg_split('/\R/', $code) ?: [] as $line) {
            if (preg_match('/\$medlaxApiRoutes\s*=\s*static\s+function\b/', $line)) {
                $inTokenClosure = true;
                $braceDepth     = substr_count($line, '{') - substr_count($line, '}');
                continue;
            }
            if ($inTokenClosure) {
                $braceDepth += substr_count($line, '{') - substr_count($line, '}');
                if ($braceDepth <= 0) {
                    $inTokenClosure = false;
                }
                continue;
            }
            if (preg_match('/\$routes->group\s*\((.+)\{/', $line, $gm)) {
                $inGroup       = true;
                $braceDepth    = substr_count($line, '{') - substr_count($line, '}');
                $header        = $gm[1];
                $groupCsrfOk   = (bool) preg_match('/[\'"](?:csrf|tokens)[\'"]|api\/v1/', $header);
                $groupHasAuth  = (bool) preg_match('/[\'"](?:session[\'"]|custom_permission)/', $header);
                $groupAuthWarn = false;
                continue;
            }
            if ($inGroup) {
                $braceDepth += substr_count($line, '{') - substr_count($line, '}');
                if ($braceDepth <= 0) {
                    $inGroup = $groupCsrfOk = $groupHasAuth = $groupAuthWarn = false;
                    continue;
                }
                if ($isCoreMod && $groupHasAuth && ! $groupAuthWarn && preg_match('/\$routes->(?:get|post|put|patch|delete)\s*\((.+)/i', $line, $rmAll) && str_contains($rmAll[1], 'custom_permission')) {
                    $failures[]    = "{$mod}: Config/Routes.php grubunda 'session'/'custom_permission' varken iç rotada tekrar 'custom_permission' tanımlanmış (çift çalışma veya ters sıra)";
                    $groupAuthWarn = true;
                }
                if (! $groupCsrfOk && preg_match('/\$routes->(?:post|put|patch|delete)\s*\((.+)/i', $line, $rm)) {
                    $args = $rm[1];
                    if (! str_contains($args, "'csrf'") && ! str_contains($args, '"csrf"') && ! str_contains($args, "'tokens'") && ! str_contains($args, '"tokens"')) {
                        $failures[] = "{$mod}: Config/Routes.php içindeki mutasyon rotası CSRF filtresi olmadan tanımlanmış";
                    }
                }
                continue;
            }
            if (preg_match('/\$routes->(?:post|put|patch|delete)\s*\((.+)/i', $line, $rm)) {
                $args              = $rm[1];
                $coveredByRegCsrf  = false;
                if (preg_match('/^\s*[\'"]([^\'"]+)[\'"]/', $args, $uriMatch)) {
                    $routeUri      = ltrim($uriMatch[1], '/');
                    $csrfBefore    = (array) (config('Filters')->filters['csrf']['before'] ?? []);
                    $coveredByRegCsrf = in_array($routeUri, $csrfBefore, true);
                }
                if (! $coveredByRegCsrf && ! str_contains($args, "'csrf'") && ! str_contains($args, '"csrf"') && ! str_contains($args, "'tokens'") && ! str_contains($args, '"tokens"') && ! str_contains($args, 'api/v1')) {
                    $failures[] = "{$mod}: Config/Routes.php içindeki grup dışı mutasyon rotası CSRF filtresi olmadan tanımlanmış";
                }
            }
        }

        return $failures;
    }

    /**
     * Verifies that module `Config/Registrar.php::Filters()` does not declare empty `before => []` filter bindings.
     *
     * @param string $regSrc Raw PHP source of `Config/Registrar.php`
     * @param string $mod    Module folder name
     *
     * @return list<string> List of violation messages
     */
    public static function auditRegistrarFilterBindings(string $regSrc, string $mod): array
    {
        $failures = [];
        $code     = Ci4AuditManifestValidationLibrary::stripComments($regSrc);

        if (preg_match('/function\s+Filters\s*\([^)]*\).*?[\'"]before[\'"]\s*=>\s*\[\s*\]/s', $code)) {
            $failures[] = "{$mod}: Config/Registrar.php::Filters() içinde boş 'before' => [] filtre tanımı yasaktır";
        }

        return $failures;
    }

    /**
     * Enforces fail-closed RBAC checks in Controllers/Models and PAT `tokenCan()` checks in protected API v1 controllers.
     *
     * @param string       $modulesDir Absolute path to `app/Modules`
     * @param list<string> $modules    Discovered module directory names
     *
     * @return list<string> List of violation messages
     */
    public static function auditRbacFailClosedAndTokenScopes(string $modulesDir, array $modules): array
    {
        $failures = [];

        foreach ($modules as $mod) {
            foreach (['Controllers', 'Models', 'Libraries', 'Services', 'Handlers', 'Filters'] as $subDir) {
                $dirPath = $modulesDir . '/' . $mod . '/' . $subDir;
                if (! is_dir($dirPath)) {
                    continue;
                }
                $it = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($dirPath, \FilesystemIterator::SKIP_DOTS)
                );
                foreach ($it as $file) {
                    if (! $file->isFile() || $file->getExtension() !== 'php') {
                        continue;
                    }
                    $absPath = str_replace('\\', '/', $file->getPathname());
                    $relPath = substr($absPath, strlen(str_replace('\\', '/', $modulesDir)) + 1);
                    $code    = Ci4AuditManifestValidationLibrary::stripComments((string) file_get_contents($absPath));

                    if (in_array($subDir, ['Controllers', 'Models'], true)) {
                        if (preg_match('/->can\s*\([^)]+\)\s*(?:\?\?\s*true|:\s*true\b)/', $code)) {
                            $failures[] = "{$relPath}: Controller/Model yetki kontrolü fail-closed olmalı ('?? true' / ': true' yasaktır)";
                        }

                        if (preg_match('/->getAccessToken\s*\(\s*\)/', $code)) {
                            $failures[] = "{$relPath}: Parametresiz Shield getAccessToken() çağrısı yasaktır; aktif token için currentAccessToken() kullanılmalıdır";
                        }
                    }

                    if ($relPath !== 'UserMng/Models/UserModel.php') {
                        $shieldRawPattern = '/->table\s*\(\s*(?:[\'"](?:shield_users|shield_auth_(?:identities|groups_users|permissions_users|remember_tokens))[\'"]|\$(?:usersTbl|usersTable|identitiesTbl|identitiesTable|groupsUsersTbl|groupsUsersTable|permsUsersTbl|permissionsUsersTable|rememberTbl))\s*\)[^;]*->(?:insert|insertBatch|update|updateBatch|delete|replace|truncate)\s*\(/s';
                        if (preg_match($shieldRawPattern, $code)) {
                            $failures[] = "{$relPath}: shield_* tablolarına ham Query Builder mutasyonu yasaktır; resmi Shield/UserModel API kullanılmalıdır";
                        }
                    }

                    if (in_array($subDir, ['Controllers', 'Filters'], true)) {
                        $hasHostValidation = str_contains($code, 'parse_url(')
                            && (str_contains($code, 'PHP_URL_HOST') || str_contains($code, "['host']"));
                        if (str_contains($code, 'previous_url(')
                            && str_contains($code, 'redirect()->to(')
                            && ! $hasHostValidation
                        ) {
                            $failures[] = "{$relPath}: CWE-601 Open Redirect riski — 'previous_url()' ile yönlendirmede same-origin host doğrulaması zorunludur";
                        }
                    }

                    if (str_contains($relPath, '/Controllers/')) {
                        if (preg_match('/->validateData\s*\(\s*\[\s*[\'"][^\'"]+[\'"]\s*=>\s*[\'"][^\'"]+[\'"]\s*,?\s*\]\s*,/', $code)) {
                            $failures[] = "{$relPath}: validateData() sabit/sahte dizi ile çağrılamaz; gerçek istek verisi doğrulanmalıdır";
                        }

                        foreach (preg_split('/\R/', $code) ?: [] as $codeLine) {
                            if (str_contains($codeLine, 'getMessage(')
                                && ! str_contains($codeLine, "ENVIRONMENT === 'development'")
                                && preg_match('/(?:[\'"]message[\'"]\s*=>|->with\s*\(\s*[\'"]error[\'"]\s*,)[^\n]*\$[A-Za-z_]\w*->getMessage\s*\(/', $codeLine)
                            ) {
                                $failures[] = "{$relPath}: Controller yanıtında ham \$e->getMessage() döndürülemez; log_message() + genel lang() mesajı kullanılmalıdır";
                                break;
                            }
                        }
                    }

                    if (str_contains($relPath, '/Controllers/Api/V1/')) {
                        if (! str_contains($code, 'tokenCan(')) {
                            $failures[] = "{$relPath}: Korumalı REST API v1 denetleyicisinde Shield PAT scope kontrolü ('tokenCan()') zorunludur";
                        }
                    }
                }
            }
        }

        return $failures;
    }

    /**
     * Loads the set of valid PrimeIcons v8 class names from `frontend/node_modules/primeicons/primeicons.css`.
     *
     * @return array<string, true> Map of valid `pi-*` icon classes
     */
    private static function loadValidPrimeIcons(): array
    {
        $cssPath = rtrim(str_replace('\\', '/', ROOTPATH), '/') . '/frontend/node_modules/primeicons/primeicons.css';
        if (! is_file($cssPath)) {
            return [];
        }

        $css = (string) file_get_contents($cssPath);
        if (! preg_match_all('/\.(pi-[a-z0-9-]+):before/', $css, $m)) {
            return [];
        }

        $map = ['pi-spin' => true, 'pi-fw' => true];
        foreach ($m[1] as $iconClass) {
            $map[$iconClass] = true;
        }

        return $map;
    }

    /**
     * Checks stripped UI code for forbidden `Swal`, Lucide icon remnants, and invalid PrimeIcons v8 classes.
     *
     * @param string              $relPath         Workspace-relative file path
     * @param string              $cleanCode       Source code with comments stripped
     * @param array<string, true> $validPrimeIcons Valid `pi-*` lookup map from `primeicons.css`
     *
     * @return list<string> List of violation messages
     */
    private static function checkUiIconsAndSwal(string $relPath, string $cleanCode, array $validPrimeIcons): array
    {
        $issues = [];

        if (preg_match('/\bSwal\b/', $cleanCode)) {
            $issues[] = "{$relPath}: SweetAlert2 ('Swal') yasaktır; TailwindAdmin modal veya çekirdek useToast kullanılmalıdır";
        }

        if (preg_match('/data-lucide|lucide-vue/', $cleanCode)) {
            $issues[] = "{$relPath}: Eski Lucide ikon kalıntısı yasaktır; yalnızca PrimeIcons v8 ('pi pi-*') kullanılmalıdır";
        }

        if ($validPrimeIcons !== [] && preg_match_all('/\b(pi-[a-z0-9]+(?:-[a-z0-9]+)*)\b/', $cleanCode, $im)) {
            foreach (array_unique($im[1]) as $iconCls) {
                if (! isset($validPrimeIcons[$iconCls])) {
                    $issues[] = "{$relPath}: Geçersiz PrimeIcons v8 sınıfı '{$iconCls}' bulundu (primeicons.css içinde yok)";
                }
            }
        }

        return $issues;
    }

    /**
     * Rejects native browser dialogs (`confirm`/`alert`/`prompt`) and `console.*` debug calls in runtime JS/UI code.
     *
     * @param string $relPath   Workspace-relative file path
     * @param string $cleanCode Source code with comments stripped
     *
     * @return list<string> List of violation messages
     */
    private static function checkJsRuntimeHygiene(string $relPath, string $cleanCode): array
    {
        $issues = [];

        if (preg_match('/\b(?:window\.)?(?:confirm|alert|prompt)\s*\(/', $cleanCode)) {
            $issues[] = "{$relPath}: Tarayıcı yerel dialogu ('confirm'/'alert'/'prompt') yasaktır; TailwindAdmin modal veya useToast kullanılmalıdır";
        }

        if (preg_match('/\bconsole\.(?:log|warn|error|debug)\s*\(/', $cleanCode)) {
            $issues[] = "{$relPath}: Üretim kodunda 'console.log/warn/error/debug()' bırakılamaz";
        }

        return $issues;
    }

    /**
     * Enforces modular UI/UX Design System invariants and view security hygiene on all module HTML and Vue 3 views.
     *
     * @param string $relPath   Workspace-relative view file path
     * @param string $cleanCode Source code with comments stripped
     *
     * @return list<string> List of violation messages
     */
    private static function checkDesignSystemStandards(string $relPath, string $cleanCode): array
    {
        $issues = self::checkJsRuntimeHygiene($relPath, $cleanCode);

        if (preg_match('/\bbtn-icon-outline\b[^>]*>[\s\S]{0,120}\bpi-pencil\b/', $cleanCode)) {
            $issues[] = "{$relPath}: Düzenle işlem butonunda 'btn-icon-outline' yasaktır; 'btn-action-edit' kullanılmalıdır (docs/guides/05-design-system/03-table-row-actions.md)";
        }

        if (preg_match('/\bbreadcrumb\b[\s\S]{0,400}(?:&rsaquo;|›)/', $cleanCode)) {
            $issues[] = "{$relPath}: Breadcrumb ayırıcısı olarak '&rsaquo;' / '›' yasaktır; '/' kullanılmalıdır (docs/guides/05-design-system/01-page-header-and-titles.md)";
        }

        if (preg_match('/\bselect-none\b/', $cleanCode)) {
            $issues[] = "{$relPath}: Rule 11 gereği 'select-none' sınıfı yasaktır; metinler seçilebilir olmalıdır";
        }

        if (! str_contains($relPath, 'ThemeMng/Views/errors/html/')) {
            if (preg_match('/<style\b/i', $cleanCode)) {
                $issues[] = "{$relPath}: Rule 10 gereği görünüm içinde '<style>' bloğu yasaktır; theme-components.css kullanılmalıdır";
            }
            if (preg_match('/\sstyle\s*=\s*"/', $cleanCode)) {
                $issues[] = "{$relPath}: Rule 10 gereği satır içi 'style=\"...\"' yasaktır; TailwindAdmin sınıfları kullanılmalıdır";
            }
            if (preg_match('/\b(?:bg|text|border|ring)-(?:slate|gray|zinc|neutral|stone|emerald|rose|sky|indigo|violet|purple|amber|blue|teal|cyan|red|green|yellow)-[0-9]/', $cleanCode)) {
                $issues[] = "{$relPath}: Rule 10 gereği eski Tailwind renk sınıfı yasaktır; TailwindAdmin semantic token'ları kullanılmalıdır";
            }
        }

        if (preg_match_all('/<a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*\btarget\s*=\s*["\']_blank["\'](?:[^>"\']|"[^"]*"|\'[^\']*\')*>/is', $cleanCode, $am)) {
            foreach ($am[0] as $anchorTag) {
                if (! preg_match('/\brel\s*=\s*["\'][^"\']*\bnoopener\b/i', $anchorTag)) {
                    $issues[] = "{$relPath}: 'target=\"_blank\"' bağlantılarında güvenlik için 'rel=\"noopener noreferrer\"' zorunludur";
                    break;
                }
            }
        }

        if (preg_match_all('/<button\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/s', $cleanCode, $bm)) {
            foreach ($bm[0] as $btnTag) {
                if (! preg_match('/\b:?type\s*=/i', $btnTag)) {
                    $issues[] = "{$relPath}: '<button>' etiketinde açık 'type=\"button\"' veya 'type=\"submit\"' niteliği zorunludur";
                    break;
                }
            }
        }

        return $issues;
    }

    /**
     * Enforces Vue `<script setup>` ordering, zero `t()` fallback arguments, zero `*I18n` JS dictionaries,
     * reactive `expected_updated_at` bindings, safe `.json().catch(...)`, and PrimeIcons v8 / no-`Swal` parity.
     *
     * @param string       $modulesDir Absolute path to `app/Modules`
     * @param list<string> $modules    Discovered module directory names
     *
     * @return list<string> List of violation messages
     */
    public static function auditViewsAndFrontendParity(string $modulesDir, array $modules): array
    {
        $failures        = [];
        $validPrimeIcons = self::loadValidPrimeIcons();

        foreach ($modules as $mod) {
            $modDir = $modulesDir . '/' . $mod;

            // 1. Frontend (.vue / .js) checks
            $feDir = $modDir . '/Frontend';
            if (is_dir($feDir)) {
                $fIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($feDir, \FilesystemIterator::SKIP_DOTS));
                foreach ($fIt as $ff) {
                    $ext = $ff->getExtension();
                    if (! $ff->isFile() || ! in_array($ext, ['vue', 'js'], true)) {
                        continue;
                    }
                    $absPath = str_replace('\\', '/', $ff->getPathname());
                    $relPath = substr($absPath, strlen(str_replace('\\', '/', $modulesDir)) + 1);
                    $src     = (string) file_get_contents($absPath);

                    if ($ext === 'vue' && str_contains($relPath, '/Frontend/views/') && ! str_starts_with(ltrim($src), '<script setup>')) {
                        $failures[] = "{$relPath}: Vue bileşeninde '<script setup>' ilk etiket olmalıdır";
                    }

                    $stripped = (string) preg_replace('/<!--[\s\S]*?-->|\/\*[\s\S]*?\*\/|(?<!:)\/\/[^\n]*/', '', $src);
                    if (preg_match('/\bt\s*\(\s*([\'"])[A-Za-z0-9_.]+\1\s*,/', $stripped)) {
                        $failures[] = "{$relPath}: 't()' çağrısında 2. argüman (fallback/dizi) yasaktır; eksik anahtar Language/{tr,en} içine eklenmeli ve '.replace()' kullanılmalıdır";
                    }
                    if ($ext === 'vue' && preg_match('/\bv-html\s*=/i', $stripped)) {
                        $failures[] = "{$relPath}: Modül Vue bileşeninde XSS riski nedeniyle 'v-html' yasaktır (FE-06)";
                    }
                    if (preg_match('/\blocation\.reload\s*\(/', $stripped)) {
                        $failures[] = "{$relPath}: Rule 9 gereği Vue/JS içinde 'location.reload()' yasaktır; reaktif state güncellemesi kullanılmalıdır";
                    }
                    if (str_contains($stripped, 'cdn.jsdelivr.net')) {
                        $failures[] = "{$relPath}: A3a CSP kuralı gereği modül Frontend/ dosyalarında 'cdn.jsdelivr.net' yasaktır; paketler npm/Vite üzerinden yerel sunulmalıdır";
                    }
                    if (in_array($mod, ModuleManager::REQUIRED_CORE_MODULES, true) && preg_match('/\bappMemoryCache\s*\[/', $stripped)) {
                        $failures[] = "{$relPath}: Çekirdek modülde 'appMemoryCache[...]' köşeli parantez erişimi yasaktır; 'appMemoryCache.get()/set()' kullanılmalıdır (FE-02)";
                    }
                    $failures = array_merge($failures, self::checkUiIconsAndSwal($relPath, $stripped, $validPrimeIcons));
                    if ($ext === 'js') {
                        $failures = array_merge($failures, self::checkJsRuntimeHygiene($relPath, $stripped));
                    }
                    if (str_contains($relPath, '/Frontend/views/') && $ext === 'vue') {
                        $failures = array_merge($failures, self::checkDesignSystemStandards($relPath, $stripped));
                        if (preg_match('/\bfetch\s*\(/', $stripped)) {
                            $failures[] = "{$relPath}: Vue bileşeninde ham fetch() yasaktır; FE-02 gereği modül *Http.js (@/utils/httpClient) kullanılmalıdır";
                        }
                    }
                }
            }

            // 2. HTML Views/ checks (`*I18n`, static `expected_updated_at` with fetch, uncaught `.json()`)
            $viewsDir = $modDir . '/Views';
            if (is_dir($viewsDir)) {
                $vIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($viewsDir, \FilesystemIterator::SKIP_DOTS));
                foreach ($vIt as $vf) {
                    if (! $vf->isFile() || $vf->getExtension() !== 'php') {
                        continue;
                    }
                    $absPath = str_replace('\\', '/', $vf->getPathname());
                    $relPath = substr($absPath, strlen(str_replace('\\', '/', $modulesDir)) + 1);
                    $src     = (string) file_get_contents($absPath);
                    $codePhp = Ci4AuditManifestValidationLibrary::stripComments($src);

                    if (preg_match('/\b[A-Za-z0-9_]+I18n\s*=/', $codePhp)) {
                        $failures[] = "{$relPath}: Ara JS çeviri sözlüğü ('*I18n') yasaktır; çeviriler doğrudan satır içinde lang() ile yazılmalıdır";
                    }
                    $cleanHtml = (string) preg_replace('/<!--[\s\S]*?-->|\/\*[\s\S]*?\*\/|(?<!:)\/\/[^\n]*/', '', $src);
                    if (str_contains($cleanHtml, 'cdn.jsdelivr.net') && ! in_array($relPath, ['ThemeMng/Views/layout/tailwind_cdn_fallback.php', 'ThemeMng/Views/layout/alpine_script.php'], true)) {
                        $failures[] = "{$relPath}: A3a CSP kuralı gereği HTML görünümlerinde doğrudan 'cdn.jsdelivr.net' yasaktır; 'Modules\\ThemeMng\\Views\\layout\\alpine_script' kullanılmalıdır";
                    }
                    $failures = array_merge($failures, self::checkUiIconsAndSwal($relPath, $cleanHtml, $validPrimeIcons), self::checkDesignSystemStandards($relPath, $cleanHtml));

                    $base = $vf->getFilename();
                    if ($base === 'index.php'
                        && preg_match('/name\s*=\s*[\'"]expected_updated_at[\'"][^\n>]*\bvalue\s*=/', $src)
                        && ! str_contains($src, ':value="updatedAt"')
                    ) {
                        $siblingScript = dirname($absPath) . '/script.php';
                        if (is_file($siblingScript) && str_contains((string) file_get_contents($siblingScript), 'fetch(')) {
                            $failures[] = "{$relPath}: AJAX fetch() içeren edit formunda 'expected_updated_at' statik value= yerine reaktif ':value=\"updatedAt\"' olmalıdır";
                        }
                    }

                    if ($base === 'script.php' && preg_match_all('/<script\b[^>]*>([\s\S]*?)<\/script>/i', $src, $sm)) {
                        foreach ($sm[1] as $jsBlock) {
                            $cleanJs = (string) preg_replace('/\/\*[\s\S]*?\*\/|(?<!:)\/\/[^\n]*/', '', $jsBlock);
                            if (preg_match('/\.\s*json\s*\(\s*\)(?!\s*\.catch\s*\()/', $cleanJs)) {
                                $failures[] = "{$relPath}: Yakalanmamış ham '.json()' çağrısı bulundu; '.json().catch(...)' veya 'res.text()' + try/catch kullanılmalıdır";
                                break;
                            }
                            if (preg_match('/\blocation\.reload\s*\(/', $cleanJs)) {
                                $failures[] = "{$relPath}: Rule 9 gereği 'location.reload()' yasaktır; canlı AJAX/DOM güncellemesi kullanılmalıdır";
                                break;
                            }
                        }
                    }
                }
            }
        }

        // 3. Core Vue 3 shell (`frontend/src/**/*.{vue,js}`)
        $coreFrontendDir = ROOTPATH . 'frontend/src';
        if (is_dir($coreFrontendDir)) {
            $cIt = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($coreFrontendDir, \FilesystemIterator::SKIP_DOTS));
            foreach ($cIt as $cf) {
                $ext = $cf->isFile() ? strtolower($cf->getExtension()) : '';
                if (! in_array($ext, ['vue', 'js'], true)) {
                    continue;
                }
                $absPath  = str_replace('\\', '/', $cf->getPathname());
                $relPath  = substr($absPath, strlen(str_replace('\\', '/', ROOTPATH)));
                $src      = (string) file_get_contents($absPath);
                $cleanSrc = (string) preg_replace('/<!--[\s\S]*?-->|\/\*[\s\S]*?\*\/|(?<!:)\/\/[^\n]*/', '', $src);

                if (str_contains($cleanSrc, 'biblioCsrf')) {
                    $failures[] = "{$relPath}: Çekirdek shell içinde modüle özel 'biblioCsrf' bağımlılığı yasaktır (AGENTS.md §0.2)";
                }
                if (str_contains($cleanSrc, 'cdn.jsdelivr.net')) {
                    $failures[] = "{$relPath}: A3a CSP kuralı gereği çekirdek frontend/src içinde 'cdn.jsdelivr.net' yasaktır";
                }
                if (preg_match('/\bt\s*\(\s*([\'"])[A-Za-z0-9_.]+\1\s*,/', $cleanSrc)) {
                    $failures[] = "{$relPath}: Çekirdek shell içinde 't()' 2. argüman kullanımı yasaktır (FE-06)";
                }
                if (str_contains($relPath, 'frontend/src/components/layout/') && str_contains($cleanSrc, 'window.vueData')) {
                    $failures[] = "{$relPath}: Çekirdek layout bileşenleri sayfa verisini ('window.vueData') okuyamaz; yalnız 'window.__SITE_SETTINGS__' kullanılmalıdır (FE-02)";
                }

                $failures = array_merge($failures, self::checkJsRuntimeHygiene($relPath, $cleanSrc));

                if ($ext !== 'vue') {
                    continue;
                }

                if (! str_starts_with(ltrim($src), '<script')) {
                    $failures[] = "{$relPath}: Çekirdek Vue bileşeninde '<script setup>' veya '<script>' ilk etiket olmalıdır";
                }
                if (preg_match('/\bv-html\s*=/i', $cleanSrc)) {
                    $failures[] = "{$relPath}: Çekirdek Vue bileşeninde XSS riski nedeniyle 'v-html' yasaktır (FE-06)";
                }

                $failures = array_merge(
                    $failures,
                    self::checkDesignSystemStandards($relPath, $cleanSrc),
                    self::checkUiIconsAndSwal($relPath, $cleanSrc, $validPrimeIcons)
                );
            }
        }

        return $failures;
    }

    /**
     * Enforces MOD-08 isolation boundaries between mandatory core modules and optional plug-in modules.
     *
     * @param string       $modulesDir Absolute path to `app/Modules`
     * @param list<string> $modules    Discovered module directory names
     *
     * @return list<string> List of violation messages
     */
    public static function auditCoreOptionalBoundaries(string $modulesDir, array $modules): array
    {
        $coreModules     = ModuleManager::REQUIRED_CORE_MODULES;
        $optionalModules = array_values(array_diff($modules, $coreModules));
        if ($optionalModules === []) {
            return [];
        }

        $optPattern = '/\bModules\\\\(' . implode('|', array_map(
            static fn (string $m): string => preg_quote($m, '/'),
            $optionalModules
        )) . ')\\\\/';

        $optUsePattern = '/^\s*use\s+Modules\\\\(' . implode('|', array_map(
            static fn (string $m): string => preg_quote($m, '/'),
            $optionalModules
        )) . ')\\\\/m';

        $failures = [];

        // Rule A: Mandatory core modules must never unconditionally `use` or directly couple to optional modules
        foreach ($coreModules as $coreMod) {
            $coreDir = $modulesDir . '/' . $coreMod;
            if (! is_dir($coreDir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($coreDir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $absPath = str_replace('\\', '/', $file->getPathname());
                $relPath = substr($absPath, strlen(str_replace('\\', '/', $modulesDir)) + 1);
                $code    = Ci4AuditManifestValidationLibrary::stripComments((string) file_get_contents($absPath));

                if (preg_match($optUsePattern, $code, $useMatch)) {
                    $failures[] = "{$relPath}: Çekirdek modül üst seviyesinde seçmeli 'Modules\\{$useMatch[1]}' importu ('use') bulunamaz (MOD-08)";
                } elseif (preg_match($optPattern, $code, $match)
                    && ! str_contains($code, 'class_exists(')
                    && ! str_contains($code, 'isInstalled(')
                ) {
                    $failures[] = "{$relPath}: Çekirdek modül seçmeli 'Modules\\{$match[1]}' sınıfına class_exists()/isInstalled() koruması olmadan doğrudan bağımlı olamaz (MOD-08)";
                }
            }
        }

        // Rule B: Optional modules referencing another optional module must declare `requires` or guard safely
        foreach ($optionalModules as $optMod) {
            $optDir     = $modulesDir . '/' . $optMod;
            $configFile = $optDir . '/Config/Module.php';
            $modCfg     = is_file($configFile) ? (array) (include $configFile) : [];
            $requires   = array_map('strtolower', (array) ($modCfg['requires'] ?? []));

            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($optDir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $absPath = str_replace('\\', '/', $file->getPathname());
                $relPath = substr($absPath, strlen(str_replace('\\', '/', $modulesDir)) + 1);
                $code    = Ci4AuditManifestValidationLibrary::stripComments((string) file_get_contents($absPath));

                if (preg_match_all($optPattern, $code, $matches)) {
                    foreach (array_unique($matches[1]) as $targetOpt) {
                        if ($targetOpt === $optMod) {
                            continue;
                        }
                        if (! in_array(strtolower($targetOpt), $requires, true)
                            && ! str_contains($code, 'class_exists(')
                            && ! str_contains($code, 'isInstalled(')
                        ) {
                            $targetKey  = strtolower($targetOpt);
                            $failures[] = "{$relPath}: Seçmeli modül '{$optMod}', '{$targetOpt}' sınıfını Config/Module.php 'requires' => ['{$targetKey}'] veya class_exists() koruması olmadan kullanıyor (MOD-08)";
                        }
                    }
                }
            }
        }

        return $failures;
    }

    /**
     * Scans single-line short-echo PHP tags in module Views to verify variables and `lang()` calls
     * are properly escaped via `esc()`, explicitly cast to numeric scalars, or safe framework helpers.
     *
     * @param string $relPath Workspace-relative view file path
     * @param string $src     Raw PHP view source content
     *
     * @return list<string> List of escaping violation messages
     */
    public static function auditViewEscapingStandards(string $relPath, string $src): array
    {
        $failures  = [];
        $safeRegex = '/^(?:'
            . 'esc\s*\('
            . '|nl2br\s*\(\s*esc\s*\('
            . '|strtoupper\s*\(\s*esc\s*\('
            . '|str_replace\s*\(\s*[\'"]__COUNT__[\'"]\s*,'
            . '|\(int\)\s*|\(float\)\s*|intval\s*\(|count\s*\(|number_format\s*\('
            . '|json_encode\s*\(|csrf_|site_url\s*\(|base_url\s*\(|url_to\s*\(|route_to\s*\('
            . '|\$this->(?:extend|section|endSection|include|renderSection|setData)\b'
            . '|\$pager->links\b|\$renderedPager\b|\$pager\b|\$pagerHtml\b'
            . '|\$legalModalHtml\b|\$authFooterHtml\b|\$authRegisterFormHtml\b'
            . '|\$stTab\[[\'"]iconHtml[\'"]\]|\$activeFlag\b|\$lFlag\b'
            . '|\$encodedPayload\b|\$defaultErrMsg\b|\$connErrJs\b|\$[A-Za-z0-9_]*Json\b'
            . ')/';

        foreach (preg_split('/\R/', $src) ?: [] as $idx => $line) {
            if (! preg_match_all('/<\?=\s*([^?]+?)\s*\?>/', $line, $matches)) {
                continue;
            }
            foreach ($matches[1] as $rawExpr) {
                $expr = trim($rawExpr);
                if (! str_contains($expr, '$') && ! preg_match('/\blang\s*\(/', $expr)) {
                    continue;
                }
                if (! preg_match($safeRegex, $expr)) {
                    $lineNo     = $idx + 1;
                    $failures[] = "{$relPath}:{$lineNo} (Kaçışsız çıktı tespit edildi: '{$expr}' — esc() veya (int) kullanılmalı)";
                }
            }
        }

        return $failures;
    }
}
