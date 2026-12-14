<?php

declare(strict_types=1);

namespace Modules\MenuMng\Libraries;

use CodeIgniter\Events\Events;
use Config\Services;
use Modules\MenuMng\Controllers\MenuLangMngController;
use Modules\MenuMng\Models\MenuModel;
use Modules\MenuMng\Validation\MenuMngValidation;
use Modules\SettingsMng\Libraries\HostProfileLibrary;

/**
 * MenuMngSelfTestHelperLibrary (`app/Modules/MenuMng/Libraries/MenuMngSelfTestHelperLibrary.php`).
 *
 * Isolates file-hygiene scans, recursive language key-order comparisons, and `[M-01]`..`[M-15]`
 * behavioral regression checks so `MenuMngSelfTest.php` stays concise and well below 700 lines.
 */
final class MenuMngSelfTestHelperLibrary
{
    /**
     * Scans all files in `app/Modules/MenuMng` for `< 700` lines, `< 40,000` bytes, LF endings,
     * zero inline styles / `select-none`, and zero `service()`/`config()` calls inside Views.
     *
     * @param string $moduleRoot Absolute path to `app/Modules/MenuMng`
     *
     * @return list<string> Hygiene violations
     */
    public static function auditFileHygiene(string $moduleRoot): array
    {
        $violations = [];
        $it         = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($moduleRoot, \FilesystemIterator::SKIP_DOTS));

        foreach ($it as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $path  = str_replace('\\', '/', $file->getPathname());
            $raw   = (string) file_get_contents($file->getPathname());
            $lines = count(explode("\n", $raw));
            $bytes = $file->getSize();
            if ($lines >= 700 || $bytes >= 40000 || str_contains($raw, "\r\n")) {
                $violations[] = basename($path) . " ({$lines}L / {$bytes}B)";
            }
            if (str_contains($path, '/Views/') || str_contains($path, '/Frontend/')) {
                if (str_contains($raw, 'select-' . 'none') || preg_match('/\sstyle\s*=\s*["\']/i', $raw) === 1) {
                    $violations[] = basename($path) . ' (forbidden select-none/inline-style)';
                }
            }
            if (str_contains($path, '/Views/') && str_ends_with($path, '.php')) {
                if (preg_match('/\b(service|config)\s*\(/', $raw) === 1) {
                    $violations[] = basename($path) . ' (forbidden service/config in View)';
                }
            }
        }

        return $violations;
    }

    /**
     * Runs `[M-01]`..`[M-15]` zero-assumption behavioral regression gates and records any temp menu IDs.
     *
     * @param MenuModel             $menuModel     Active menu model instance
     * @param MenuLangMngController $langCtrl      Initialized language controller instance
     * @param mixed                 $adminUser     Active privileged user entity or null
     * @param string                $routesContent Raw `Config/Routes.php` source
     * @param list<int>             $tempMenuIds   Created temporary row IDs (by reference for cleanup)
     *
     * @return list<string> Failed regression gate names
     */
    public static function runAuditRegressions(
        MenuModel $menuModel,
        MenuLangMngController $langCtrl,
        mixed $adminUser,
        string $routesContent,
        array &$tempMenuIds
    ): array {
        $val          = Services::validation();
        $rulesSub     = MenuMngValidation::saveRules(true, ['menu.access', 'menu.action']);
        $langValRules = MenuMngValidation::languageItemRules();
        $norm         = MenuMngValidation::normalizeInput([
            'title'     => '  Menu  ',
            'icon'      => 'null',
            'parent_id' => 'undefined',
            'is_active' => true,
        ]);

        $maskedTree  = MenuHierarchyService::buildLangMngTree($menuModel, false);
        $maskedClean = true;
        foreach ($maskedTree['menuTree'] as $grp) {
            $badHdr  = ($grp['header']['permission_name'] ?? null) !== null;
            $badItem = array_filter($grp['items'], static fn (array $r): bool => ($r['permission_name'] ?? null) !== null);
            if ($badHdr || $badItem !== []) {
                $maskedClean = false;
                break;
            }
        }

        $orphanId = (int) $menuModel->insert([
            'parent_id'  => 9999999,
            'title'      => '__SelfTest Orphan',
            'title_lang' => json_encode(['tr' => '__SelfTest Orphan', 'en' => '__SelfTest Orphan']),
            'route_path' => '/dashboard',
            'icon'       => 'pi pi-circle',
            'sort_order' => 999,
            'is_header'  => 0,
            'is_active'  => 0,
        ]);
        $tempMenuIds[] = $orphanId;
        $rescuedTree   = MenuHierarchyService::buildAdminMenuTree($menuModel, false);
        $orphanFound   = array_filter($rescuedTree['menuTree'], static fn (array $g): bool => (int) ($g['header']['id'] ?? 0) === $orphanId) !== [];

        $emptyHashRejected = true;
        $malformedJsonSafe = true;
        if ($adminUser !== null) {
            $reqEmpty = Services::incomingrequest(null, false);
            $reqEmpty->setHeader('X-Requested-With', 'XMLHttpRequest');
            $reqEmpty->setHeader('Content-Type', 'application/json');
            $reqEmpty->setBody((string) json_encode(['group_key' => 'all', 'expected_snapshot_hash' => '', 'items' => []]));
            Services::injectMock('request', $reqEmpty);
            Services::resetSingle('security');
            $langCtrl->initController($reqEmpty, Services::response(null, false), Services::logger());
            $emptyResp         = $langCtrl->save();
            $emptyBody         = json_decode((string) $emptyResp->getBody(), true) ?: [];
            $emptyHashRejected = $emptyResp->getStatusCode() === 409 && ! empty($emptyBody['conflict']);

            // Malformed JSON and form-encoded POST bodies must never throw HTTPException (500)
            $reqBad = Services::incomingrequest(null, false);
            $reqBad->setHeader('X-Requested-With', 'XMLHttpRequest');
            $reqBad->setHeader('Content-Type', 'application/json');
            $reqBad->setBody('{invalid-json');
            Services::injectMock('request', $reqBad);
            $langCtrl->initController($reqBad, Services::response(null, false), Services::logger());
            $malformedJsonSafe = $langCtrl->save()->getStatusCode() === 409;
        }

        MenuHierarchyService::deduplicateManifestHeaders($menuModel);
        $homeSrc = is_file(APPPATH . 'Modules/ThemeMng/Controllers/Home.php')
            ? (string) file_get_contents(APPPATH . 'Modules/ThemeMng/Controllers/Home.php')
            : '';

        $regFlags = [
            'norm'      => ($norm['title'] ?? '') === 'Menu' && ($norm['icon'] ?? 'x') === '' && ($norm['parent_id'] ?? 'x') === '' && ($norm['is_active'] ?? '') === '1',
            'badCode'   => ! $val->reset()->setRules($langValRules)->run(['code' => '123', 'order' => '1', 'status' => '1']),
            'longCode'  => ! $val->reset()->setRules($langValRules)->run(['code' => 'toolong', 'order' => '1', 'status' => '1']),
            'goodCode'  => $val->reset()->setRules($langValRules)->run(['code' => 'de', 'order' => '3', 'status' => '1']),
            'badSort'   => ! $val->reset()->setRules($rulesSub)->run(['title' => 'Valid', 'route_path' => '/x', 'sort_order' => '99999', 'is_header' => '0', 'is_active' => '1']),
            'mask'      => $maskedClean,
            'orphan'    => $orphanFound,
            'emptyHash' => $emptyHashRejected,
            'badJson'   => $malformedJsonSafe,
            'dedup'     => MenuHierarchyService::deduplicateManifestHeaders($menuModel) === 0,
            'filters'   => str_contains($routesContent, "'custom_permission:menu.access', 'session'") && str_contains($routesContent, "'custom_permission', 'session'"),
            'cands'     => in_array('Ayarlar', MenuLocalizer::getHeaderTranslationCandidates('Settings'), true),
            'hostApi'   => ! class_exists(HostProfileLibrary::class) || HostProfileLibrary::isRoutePathAllowedForHost('/menumng/api'),
            'homePerm'  => $homeSrc === '' || (str_contains($homeSrc, "can('menu.access')") && ! str_contains($homeSrc, 'menumng.access')),
        ];
        $val->reset();
        Events::trigger('system.cache_cleared');

        return array_keys(array_filter($regFlags, static fn (bool $v): bool => ! $v));
    }

    /**
     * Recursively compares two associative arrays so keys and key order match identically at every depth.
     *
     * @param array<string, mixed> $left  First array
     * @param array<string, mixed> $right Second array
     *
     * @return bool
     */
    public static function arraysHaveSameOrderedKeys(array $left, array $right): bool
    {
        if (array_keys($left) !== array_keys($right)) {
            return false;
        }
        foreach ($left as $key => $val) {
            if (is_array($val) && is_array($right[$key])) {
                if (! self::arraysHaveSameOrderedKeys($val, $right[$key])) {
                    return false;
                }
            }
        }

        return true;
    }
}
