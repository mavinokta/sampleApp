<?php

declare(strict_types=1);

namespace Modules\MenuMng\Libraries;

use Modules\ModuleMng\Libraries\ModuleManager;

/**
 * MenuLocalizer
 *
 * Provides multi-language title resolution (`shield_menu_items.title_lang`),
 * active menu language list (`languageOptions`) management, header module metadata
 * resolution, and the default TR/EN/DE menu translation dictionary.
 */
final class MenuLocalizer
{
    /**
     * Canonical sidebar color palette keys supported across HTML and Vue themes.
     *
     * @var list<string>
     */
    public const COLOR_PALETTE_KEYS = ['brand', 'sky', 'emerald', 'violet', 'amber', 'rose'];

    /** @var string CI4 Cache key for normalized `MenuMng.languages` entries */
    private const LANGUAGES_CACHE_KEY = 'menu_languages_v1';

    /** @var string CI4 Cache key for cross-locale manifest route and header dictionaries */
    private const MANIFEST_DICT_CACHE_KEY = 'menu_manifest_dicts_v1';

    /** @var int Cache TTL in seconds (1 hour) so multi-node deployments converge automatically */
    private const CACHE_TTL = 3600;

    /**
     * Per-request cache of all normalized menu languages.
     *
     * @var list<array{code: string, name: array<string, string>, order: int, status: int}>|null
     */
    private static ?array $allMenuLanguagesCache = null;

    /**
     * Per-request cache of route and header translations discovered from module manifests.
     *
     * @var array{routes: array<string, array<string, string>>, headers: array<string, array<string, string>>}|null
     */
    private static ?array $manifestTitleLangCache = null;

    /**
     * Resets only in-memory per-request static caches (safe for FrankenPHP Worker Mode).
     *
     * @return void
     */
    public static function resetRequestState(): void
    {
        self::$allMenuLanguagesCache  = null;
        self::$manifestTitleLangCache = null;
    }

    /**
     * Clears in-memory, CI4 Cache, and any legacy file-backed language/manifest dictionary caches.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::resetRequestState();

        try {
            $cache = cache();
            $cache->delete(self::LANGUAGES_CACHE_KEY);
            $cache->delete(self::MANIFEST_DICT_CACHE_KEY);
        } catch (\Throwable $e) {
            // Non-fatal if cache driver is temporarily unavailable
        }

        foreach (['menu_languages.php', 'menu_manifest_dicts.php'] as $legacyFile) {
            $path = WRITEPATH . 'cache' . DIRECTORY_SEPARATOR . $legacyFile;
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Returns the configured menu languages (`setting('MenuMng.languages')`).
     *
     * @param bool $onlyActive When true, returns only active languages (`status == 1`).
     *
     * @return list<array{code: string, name: array<string, string>, order: int, status: int}>
     */
    public static function getMenuLanguages(bool $onlyActive = true): array
    {
        if (self::$allMenuLanguagesCache === null) {
            try {
                $cached = cache()->get(self::LANGUAGES_CACHE_KEY);
                if (is_array($cached)) {
                    self::$allMenuLanguagesCache = $cached;
                }
            } catch (\Throwable $e) {
                // Fall through to settings lookup when cache driver is unavailable
            }
        }

        if (self::$allMenuLanguagesCache === null) {
            $raw = [];

            if (function_exists('setting')) {
                $saved = setting('MenuMng.languages');
                if (is_string($saved) && $saved !== '') {
                    $decoded = json_decode($saved, true);
                    if (is_array($decoded)) {
                        $raw = $decoded;
                    }
                } elseif (is_array($saved)) {
                    $raw = $saved;
                }
            }

            if (empty($raw)) {
                $raw = [
                    ['code' => 'tr', 'name' => ['tr' => 'Türkçe', 'en' => 'Turkish'], 'order' => 1, 'status' => 1],
                    ['code' => 'en', 'name' => ['tr' => 'İngilizce', 'en' => 'English'], 'order' => 2, 'status' => 1],
                    ['code' => 'de', 'name' => ['tr' => 'Almanca', 'en' => 'German', 'de' => 'Deutsch'], 'order' => 3, 'status' => 1],
                ];
            }

            $normalized = [];
            foreach ($raw as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }
                $code = strtolower(trim((string) ($item['code'] ?? '')));
                if ($code === '') {
                    continue;
                }
                $status = 1;
                if (isset($item['status'])) {
                    $status = (int) $item['status'];
                } elseif (isset($item['active'])) {
                    $status = (int) $item['active'];
                }

                $nameMap = ['tr' => strtoupper($code), 'en' => strtoupper($code)];
                if (is_array($item['name'] ?? null)) {
                    $nameMap = $item['name'];
                }

                $normalized[] = [
                    'code'   => $code,
                    'name'   => $nameMap,
                    'order'  => (int) ($item['order'] ?? ($idx + 1)),
                    'status' => $status,
                ];
            }

            usort($normalized, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);
            self::$allMenuLanguagesCache = $normalized;
            try {
                cache()->save(self::LANGUAGES_CACHE_KEY, $normalized, self::CACHE_TTL);
            } catch (\Throwable $e) {
                // Non-fatal if cache driver is temporarily unavailable
            }
        }

        if (! $onlyActive) {
            return self::$allMenuLanguagesCache;
        }

        return array_values(array_filter(
            self::$allMenuLanguagesCache,
            static fn (array $l): bool => (int) ($l['status'] ?? 0) === 1
        ));
    }

    /**
     * Persists the menu language configuration (`MenuMng.languages`).
     *
     * @param list<array<string, mixed>> $languages
     *
     * @return void
     */
    public static function saveMenuLanguages(array $languages): void
    {
        $clean = [];
        foreach ($languages as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $code = strtolower(trim((string) ($item['code'] ?? '')));
            if ($code === '') {
                continue;
            }

            $rawNameMap = is_array($item['name'] ?? null) ? $item['name'] : [];
            $nameMap    = [];
            foreach ($rawNameMap as $locKey => $locVal) {
                $cleanLoc = strtolower(trim((string) $locKey));
                if ($cleanLoc === '' || ! is_scalar($locVal)) {
                    continue;
                }
                $cleanVal = mb_substr(trim(strip_tags((string) $locVal)), 0, 100);
                if ($cleanVal !== '') {
                    $nameMap[$cleanLoc] = $cleanVal;
                }
            }
            if ($nameMap === []) {
                $upperCode     = strtoupper($code);
                $nameMap['tr'] = $upperCode;
                $nameMap['en'] = $upperCode;
            }

            $clean[$code] = [
                'code'   => $code,
                'name'   => $nameMap,
                'order'  => (int) ($item['order'] ?? ($idx + 1)),
                'status' => ((int) ($item['status'] ?? 0) === 1) ? 1 : 0,
            ];
        }

        $clean = array_values($clean);
        usort($clean, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE);

        if (function_exists('setting')) {
            setting('MenuMng.languages', $json);
        }
        self::clearCache();
    }

    /**
     * Builds the default multi-language (`tr`, `en`, `de`) translation map for known routes and headers.
     *
     * @param string      $title
     * @param string|null $routePath
     *
     * @return array<string, string>
     */
    public static function buildDefaultTitleLang(string $title, ?string $routePath = null): array
    {
        $routeDictionary = [
            '/'            => ['tr' => 'Ana Sayfa', 'en' => 'Dashboard', 'de' => 'Startseite'],
            '/dashboard'   => ['tr' => 'Kontrol Paneli', 'en' => 'Dashboard', 'de' => 'Dashboard'],
            '/profile'     => ['tr' => 'Profil', 'en' => 'Profile', 'de' => 'Profil'],
            '/usermng'     => ['tr' => 'Kullanıcı Listesi', 'en' => 'User List', 'de' => 'Benutzerliste'],
            '/usermng/add' => ['tr' => 'Yeni Kullanıcı', 'en' => 'New User', 'de' => 'Neuer Benutzer'],
            '/rolemng'     => ['tr' => 'Grup & Rol İzinleri', 'en' => 'Group & Role Permissions', 'de' => 'Rollen & Berechtigungen'],
            '/menumng'     => ['tr' => 'Menü Yönetimi', 'en' => 'Menu Management', 'de' => 'Menüverwaltung'],
            '/menulangmng' => ['tr' => 'Menü Dil Yönetimi', 'en' => 'Menu Language Management', 'de' => 'Menüsprachen'],
            '/settings'    => ['tr' => 'Site Ayarları', 'en' => 'Site Settings', 'de' => 'Seiteneinstellungen'],
            '/modulemng'   => ['tr' => 'Modül Yönetimi', 'en' => 'Module Management', 'de' => 'Modulverwaltung'],
            '/legalmng'    => ['tr' => 'Yasal Metinler & Politikalar', 'en' => 'Legal Texts & Policies', 'de' => 'Rechtstexte & Richtlinien'],
        ];

        $headerDictionary = [
            'Ana Sayfa'          => ['tr' => 'Ana Sayfa', 'en' => 'Home', 'de' => 'Startseite'],
            'Ana sayfa'          => ['tr' => 'Ana Sayfa', 'en' => 'Home', 'de' => 'Startseite'],
            'Home'               => ['tr' => 'Ana Sayfa', 'en' => 'Home', 'de' => 'Startseite'],
            'Kullanıcı Yönetimi' => ['tr' => 'Kullanıcı Yönetimi', 'en' => 'User Management', 'de' => 'Benutzerverwaltung'],
            'User Management'    => ['tr' => 'Kullanıcı Yönetimi', 'en' => 'User Management', 'de' => 'Benutzerverwaltung'],
            'Sistem Yönetimi'    => ['tr' => 'Sistem Yönetimi', 'en' => 'System Management', 'de' => 'Systemverwaltung'],
            'System Management'  => ['tr' => 'Sistem Yönetimi', 'en' => 'System Management', 'de' => 'Systemverwaltung'],
            'Ayarlar'            => ['tr' => 'Ayarlar', 'en' => 'Settings', 'de' => 'Einstellungen'],
            'Settings'           => ['tr' => 'Ayarlar', 'en' => 'Settings', 'de' => 'Einstellungen'],
        ];

        $cleanRoute = $routePath !== null && trim($routePath) !== ''
            ? ('/' . ltrim(trim($routePath), '/'))
            : '';

        if ($cleanRoute !== '' && isset($routeDictionary[$cleanRoute])) {
            return $routeDictionary[$cleanRoute];
        }

        $manifestDicts = self::getManifestDictionaries();
        if ($cleanRoute !== '' && isset($manifestDicts['routes'][$cleanRoute])) {
            return $manifestDicts['routes'][$cleanRoute];
        }

        $cleanTitle = trim($title);
        if ($cleanTitle !== '' && isset($headerDictionary[$cleanTitle])) {
            return $headerDictionary[$cleanTitle];
        }
        if ($cleanTitle !== '' && isset($manifestDicts['headers'][$cleanTitle])) {
            return $manifestDicts['headers'][$cleanTitle];
        }

        return [
            'tr' => $cleanTitle,
            'en' => $cleanTitle,
            'de' => $cleanTitle,
        ];
    }

    /**
     * Collects TR/EN/DE route and header translations dynamically from each module's `Config/Module.php` manifest.
     *
     * @return array{routes: array<string, array<string, string>>, headers: array<string, array<string, string>>}
     */
    private static function getManifestDictionaries(): array
    {
        if (self::$manifestTitleLangCache !== null) {
            return self::$manifestTitleLangCache;
        }

        $files = glob(APPPATH . 'Modules/*/Config/Module.php') ?: [];
        sort($files, SORT_STRING);

        $sigParts = [];
        foreach ($files as $manifestFile) {
            $sigParts[] = basename(dirname($manifestFile, 2)) . ':' . (@filemtime($manifestFile) ?: 0);
        }
        $fingerprint = md5(implode('|', $sigParts));

        try {
            $cached = cache()->get(self::MANIFEST_DICT_CACHE_KEY);
            if (is_array($cached) && ($cached['fingerprint'] ?? '') === $fingerprint && is_array($cached['data'] ?? null)) {
                return self::$manifestTitleLangCache = $cached['data'];
            }
        } catch (\Throwable $e) {
            // Fall through to manifest scan when cache driver is unavailable
        }

        $routes  = [];
        $headers = [];

        if ($files !== []) {
            $langService = service('language');
            $prevLocale  = $langService->getLocale();

            try {
                foreach ($files as $manifestFile) {
                    $langService->setLocale('tr');
                    $trCfg = require $manifestFile;
                    $langService->setLocale('en');
                    $enCfg = require $manifestFile;
                    $langService->setLocale('de');
                    $deCfg = require $manifestFile;

                    if (! is_array($trCfg) || ! is_array($enCfg)) {
                        continue;
                    }

                    $trMenus = is_array($trCfg['menus'] ?? null) ? $trCfg['menus'] : [];
                    $enMenus = is_array($enCfg['menus'] ?? null) ? $enCfg['menus'] : [];
                    $deMenus = is_array($deCfg['menus'] ?? null) ? $deCfg['menus'] : [];

                    foreach ($trMenus as $gIdx => $trGroup) {
                        if (! is_array($trGroup)) {
                            continue;
                        }
                        $enGroup  = is_array($enMenus[$gIdx] ?? null) ? $enMenus[$gIdx] : [];
                        $deGroup  = is_array($deMenus[$gIdx] ?? null) ? $deMenus[$gIdx] : [];
                        $trHeader = trim((string) ($trGroup['header'] ?? ''));
                        $enHeader = trim((string) ($enGroup['header'] ?? $trHeader));
                        $deHeader = trim((string) ($deGroup['header'] ?? ($trGroup['header_lang']['de'] ?? $enHeader)));

                        if ($trHeader !== '') {
                            $headerEntry        = ['tr' => $trHeader, 'en' => $enHeader, 'de' => $deHeader];
                            $headers[$trHeader] = $headerEntry;
                            if ($enHeader !== '') {
                                $headers[$enHeader] = $headerEntry;
                            }
                            if ($deHeader !== '') {
                                $headers[$deHeader] = $headerEntry;
                            }
                        }

                        $enByPath = [];
                        foreach ((array) ($enGroup['items'] ?? []) as $enItem) {
                            if (is_array($enItem) && ! empty($enItem['path'])) {
                                $enByPath['/' . ltrim(trim((string) $enItem['path']), '/')] = $enItem;
                            }
                        }
                        $deByPath = [];
                        foreach ((array) ($deGroup['items'] ?? []) as $deItem) {
                            if (is_array($deItem) && ! empty($deItem['path'])) {
                                $deByPath['/' . ltrim(trim((string) $deItem['path']), '/')] = $deItem;
                            }
                        }

                        foreach ((array) ($trGroup['items'] ?? []) as $trItem) {
                            if (! is_array($trItem) || empty($trItem['path'])) {
                                continue;
                            }
                            $cleanPath = '/' . ltrim(trim((string) $trItem['path']), '/');
                            $trTitle   = trim((string) ($trItem['title'] ?? ''));
                            $enTitle   = trim((string) (($enByPath[$cleanPath]['title'] ?? null) ?: $trTitle));
                            $deTitle   = trim((string) (($deByPath[$cleanPath]['title'] ?? null) ?: ($trItem['title_lang']['de'] ?? $enTitle)));

                            $routes[$cleanPath] = ['tr' => $trTitle, 'en' => $enTitle, 'de' => $deTitle];
                        }
                    }
                }
            } finally {
                $langService->setLocale($prevLocale);
            }
        }

        $result = [
            'routes'  => $routes,
            'headers' => $headers,
        ];
        try {
            cache()->save(self::MANIFEST_DICT_CACHE_KEY, [
                'fingerprint' => $fingerprint,
                'data'        => $result,
            ], self::CACHE_TTL);
        } catch (\Throwable $e) {
            // Non-fatal if cache driver is temporarily unavailable
        }

        return self::$manifestTitleLangCache = $result;
    }

    /**
     * Collects all known cross-locale header title candidates (`tr`, `en`, `de`) matching a header title.
     *
     * @param string $headerTitle Raw header title from a manifest or database row
     *
     * @return list<string>
     */
    public static function getHeaderTranslationCandidates(string $headerTitle): array
    {
        $clean = trim($headerTitle);
        if ($clean === '') {
            return [];
        }

        $coreGroups = [
            ['Ana Sayfa', 'Ana sayfa', 'Home', 'Startseite', lang('MenuMng.seed.header_home')],
            ['Kullanıcı Yönetimi', 'User Management', 'Benutzerverwaltung', lang('MenuMng.seed.header_usermng')],
            ['Ayarlar', 'Settings', 'Sistem Yönetimi', 'System Management', 'Einstellungen', 'Systemverwaltung', lang('MenuMng.seed.header_settings')],
        ];
        foreach ($coreGroups as $group) {
            if (in_array($clean, $group, true)) {
                return array_values(array_unique(array_filter(array_map('trim', $group))));
            }
        }

        $candidates = [$clean];
        $dicts      = self::getManifestDictionaries();
        foreach ((array) ($dicts['headers'] ?? []) as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $vals = array_values(array_filter(array_map(static fn (mixed $v): string => trim((string) $v), $entry)));
            if (in_array($clean, $vals, true)) {
                $candidates = array_merge($candidates, $vals);
            }
        }

        return array_values(array_unique(array_filter($candidates)));
    }

    /**
     * Decodes the `title_lang` JSON column into an array and fills missing languages from the default dictionary.
     *
     * @param string|null $json
     * @param string      $fallbackTitle
     * @param string|null $routePath
     *
     * @return array<string, string>
     */
    public static function decodeTitleLang(?string $json, string $fallbackTitle = '', ?string $routePath = null): array
    {
        $decoded = [];

        if (is_string($json) && trim($json) !== '') {
            $parsed = json_decode($json, true);
            if (is_array($parsed)) {
                foreach ($parsed as $k => $v) {
                    if (is_string($k) && is_scalar($v) && trim((string) $v) !== '') {
                        $decoded[strtolower(trim($k))] = trim((string) $v);
                    }
                }
            }
        }

        $menuLanguages = self::getMenuLanguages(false);
        $needsDefaults = empty($decoded['tr'])
            || empty($decoded['en'])
            || (isset($decoded['tr'], $decoded['en']) && $decoded['tr'] === $decoded['en']);

        if (! $needsDefaults) {
            foreach ($menuLanguages as $langMeta) {
                if (empty($decoded[$langMeta['code']])) {
                    $needsDefaults = true;
                    break;
                }
            }
        }

        if ($needsDefaults) {
            $defaults = self::buildDefaultTitleLang($fallbackTitle, $routePath);
            foreach ($defaults as $langCode => $val) {
                if (! isset($decoded[$langCode]) || $decoded[$langCode] === '') {
                    $decoded[$langCode] = $val;
                } elseif ($langCode !== 'tr' && isset($defaults['tr']) && $val !== $defaults['tr'] && $decoded[$langCode] === ($decoded['tr'] ?? '')) {
                    $decoded[$langCode] = $val;
                }
            }
        }

        foreach ($menuLanguages as $langMeta) {
            $lc = $langMeta['code'];
            if (! isset($decoded[$lc])) {
                $decoded[$lc] = $decoded['tr'] ?? $fallbackTitle;
            }
        }

        return $decoded;
    }

    /**
     * Resolves the display title of a menu item according to the active language, session, or default locale.
     *
     * @param array<string, mixed> $row    Menu database row or normalized node
     * @param string|null          $locale Explicit locale override
     *
     * @return string
     */
    public static function resolveLocalizedTitle(array $row, ?string $locale = null): string
    {
        $resolvedLocale = $locale !== null ? trim($locale) : '';
        if ($resolvedLocale === '') {
            $langLocale = function_exists('service') ? trim((string) service('language')->getLocale()) : '';
            if ($langLocale !== '') {
                $resolvedLocale = $langLocale;
            } else {
                $hasSession  = session_status() === PHP_SESSION_ACTIVE;
                $sessionLang = ($hasSession && function_exists('session')) ? trim((string) (session()->get('lang') ?? '')) : '';
                $defaultLang = function_exists('setting') ? trim((string) (setting('Site.defaultLanguage') ?? '')) : '';
                if ($sessionLang !== '') {
                    $resolvedLocale = $sessionLang;
                } elseif ($defaultLang !== '') {
                    $resolvedLocale = $defaultLang;
                } else {
                    $resolvedLocale = 'tr';
                }
            }
        }
        $activeLocale = strtolower(trim($resolvedLocale));
        if ($activeLocale === '') {
            $activeLocale = 'tr';
        }

        $fallback  = (string) ($row['title'] ?? '');
        $routePath = isset($row['route_path']) ? (string) $row['route_path'] : null;
        if (is_array($row['title_lang'] ?? null)) {
            $langMap = $row['title_lang'];
        } else {
            $rawTitleLang = isset($row['title_lang']) ? (string) $row['title_lang'] : null;
            $langMap      = self::decodeTitleLang($rawTitleLang, $fallback, $routePath);
        }

        if (! empty($langMap[$activeLocale])) {
            return (string) $langMap[$activeLocale];
        }

        if (! empty($langMap['tr'])) {
            return (string) $langMap['tr'];
        }

        return $fallback;
    }

    /**
     * Normalizes a menu/module color token into one of `COLOR_PALETTE_KEYS`.
     *
     * @param string|null $raw      Raw color token (`brand`, `indigo`, `sky`, `cyan`, `emerald`, `teal`, `violet`, `purple`, `amber`, `rose`)
     * @param string      $fallback Default value when empty or unknown
     *
     * @return string
     */
    public static function normalizeColorKey(?string $raw, string $fallback = ''): string
    {
        $key = strtolower(trim((string) $raw));
        if ($key === '') {
            return $fallback;
        }

        $map = [
            'brand'   => 'brand',
            'indigo'  => 'brand',
            'sky'     => 'sky',
            'cyan'    => 'sky',
            'emerald' => 'emerald',
            'teal'    => 'emerald',
            'violet'  => 'violet',
            'purple'  => 'violet',
            'amber'   => 'amber',
            'rose'    => 'rose',
        ];

        return $map[$key] ?? $fallback;
    }

    /**
     * Resolves the `icon`, `color`, `defaultColor`, `iconColor`, and `moduleKey` for a root menu header
     * by matching it against `ModuleManager::getInstalledModules()`.
     *
     * @param array<string, mixed>       $root
     * @param list<array<string, mixed>> $children
     *
     * @return array{icon: string, color: string, defaultColor: string, iconColor: string, moduleKey: string}
     */
    public static function resolveHeaderModuleMeta(array $root, array $children = []): array
    {
        $installed = ModuleManager::getInstalledModules();
        $title     = trim((string) ($root['title'] ?? ''));
        $rootRoute = trim((string) ($root['route_path'] ?? ''));

        $matchedMod = null;

        if (in_array($title, ['Ana Sayfa', 'Ana sayfa', 'Home', 'Startseite', lang('MenuMng.seed.header_home')], true) || $rootRoute === '/' || $rootRoute === '/dashboard') {
            $matchedMod = $installed['thememng'] ?? null;
            $defIcon    = 'pi pi-home';
            $defColor   = (string) ($matchedMod['color'] ?? 'brand');
        } elseif (in_array($title, ['Kullanıcı Yönetimi', 'User Management', 'Benutzerverwaltung', lang('MenuMng.seed.header_usermng')], true)) {
            $matchedMod = $installed['usermng'] ?? null;
            $defIcon    = (string) ($matchedMod['icon'] ?? 'pi pi-users');
            $defColor   = (string) ($matchedMod['color'] ?? 'indigo');
        } elseif (in_array($title, ['Ayarlar', 'Settings', 'Einstellungen', 'Sistem Yönetimi', 'System Management', 'Systemverwaltung', lang('MenuMng.seed.header_settings')], true)) {
            $matchedMod = $installed['settingsmng'] ?? null;
            $defIcon    = (string) ($matchedMod['icon'] ?? 'pi pi-sliders-h');
            $defColor   = (string) ($matchedMod['color'] ?? 'brand');
        } else {
            $defIcon  = 'pi pi-folder';
            $defColor = 'brand';

            foreach ($installed as $mod) {
                foreach ((array) ($mod['menus'] ?? []) as $mGroup) {
                    if (trim((string) ($mGroup['header'] ?? '')) === $title) {
                        $matchedMod = $mod;
                        break 2;
                    }
                }
            }

            if ($matchedMod === null) {
                $candidatePaths = [];
                if ($rootRoute !== '') {
                    $candidatePaths[] = '/' . ltrim($rootRoute, '/');
                }
                foreach ($children as $ch) {
                    $cp = trim((string) ($ch['route_path'] ?? $ch['path'] ?? ''));
                    if ($cp !== '') {
                        $candidatePaths[] = '/' . ltrim($cp, '/');
                    }
                }

                foreach ($candidatePaths as $cPath) {
                    foreach ($installed as $mod) {
                        foreach ((array) ($mod['routePrefixes'] ?? []) as $prefix) {
                            $cleanPrefix = '/' . ltrim((string) $prefix, '/');
                            if ($cPath === $cleanPrefix || str_starts_with($cPath, $cleanPrefix . '/')) {
                                $matchedMod = $mod;
                                break 3;
                            }
                        }
                    }
                }
            }

            if ($matchedMod !== null) {
                $defIcon  = (string) ($matchedMod['icon'] ?? 'pi pi-box');
                $defColor = (string) ($matchedMod['color'] ?? 'brand');
            }
        }

        $rawRootIcon  = trim((string) ($root['icon'] ?? ''));
        $finalIcon    = ($rawRootIcon !== '' && ! in_array($rawRootIcon, ['PlugInIcon', 'folder', 'pi pi-folder', 'circle'], true))
            ? ModuleManager::normalizeIconClass($rawRootIcon)
            : ModuleManager::normalizeIconClass($defIcon);
        $defaultColor = self::normalizeColorKey($defColor, 'brand');
        $customColor  = self::normalizeColorKey(isset($root['icon_color']) ? (string) $root['icon_color'] : null, '');

        return [
            'icon'         => $finalIcon,
            'color'        => $customColor !== '' ? $customColor : $defaultColor,
            'defaultColor' => $defaultColor,
            'iconColor'    => $customColor,
            'moduleKey'    => (string) ($matchedMod['key'] ?? ''),
        ];
    }
}

