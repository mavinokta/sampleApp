<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Libraries;

use Throwable;

/**
 * ThemeVueTranslationLibrary (`app/Modules/ThemeMng/Libraries/ThemeVueTranslationLibrary.php`).
 *
 * Loads Vue 3 SPA translation dictionaries lazily for the Core Shell (`App`, `LegalMng`)
 * and the currently routed active module (including host AddTabs language files).
 */
final class ThemeVueTranslationLibrary
{
    /**
     * Loads Vue 3 SPA translations strictly for the Core Shell (`App`, `LegalMng`)
     * and the currently routed Active Module (`Method A` — Lazy Per-Module Loading).
     *
     * @param string                              $activeLang    Active ISO language code
     * @param array<string, array<string, mixed>> $installedMods Active installed module manifests
     *
     * @return array<string, array<string, mixed>>
     */
    public static function buildActiveModuleVueTranslations(string $activeLang, array $installedMods): array
    {
        $fallbackLang  = in_array($activeLang, ['tr', 'en', 'de'], true) ? $activeLang : 'en';
        $langLoadChain = array_values(array_unique([$fallbackLang, $activeLang]));
        $activeModKey  = self::resolveActiveModuleKey($installedMods);
        $isAddTabsHost = in_array($activeModKey, ['thememng', 'profile', 'usermng', 'settingsmng', 'modulemng'], true);
        $targetModKeys = array_values(array_unique(array_filter([
            'thememng',
            'legalmng',
            $activeModKey,
            $activeModKey === 'settingsmng' ? 'modulemng' : '',
        ])));

        $translations = [];

        foreach ($langLoadChain as $lCode) {
            $langDirs = [APPPATH . "Language/{$lCode}"];
            foreach ($targetModKeys as $modKey) {
                if (! empty($installedMods[$modKey]['dir'])) {
                    $langDirs[] = $installedMods[$modKey]['dir'] . "/Language/{$lCode}";
                }
            }

            foreach ($langDirs as $langDir) {
                if (is_dir($langDir)) {
                    foreach (glob($langDir . '/*.php') ?: [] as $langFile) {
                        $domain = pathinfo($langFile, PATHINFO_FILENAME);
                        if ($domain === 'ThemeMng') {
                            continue;
                        }
                        $loaded = require $langFile;
                        if (is_array($loaded)) {
                            $translations[$domain] = isset($translations[$domain])
                                ? array_replace_recursive($translations[$domain], $loaded)
                                : $loaded;
                        }
                    }
                }
            }

            if ($isAddTabsHost) {
                foreach ($installedMods as $modKey => $modMeta) {
                    if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)
                        && ! \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost((string) $modKey)
                    ) {
                        continue;
                    }
                    $mDir = (string) ($modMeta['dir'] ?? '');
                    if ($mDir === '' || ! is_dir($mDir . "/Language/{$lCode}")) {
                        continue;
                    }
                    $hasHostTabs = ! empty($modMeta['dashboardTabs'])
                        || ! empty($modMeta['profileTabs'])
                        || ! empty($modMeta['usermngTabs'])
                        || ! empty($modMeta['usermenuTabs'])
                        || ! empty($modMeta['settingsTabs']);
                    $tabGlob = $hasHostTabs
                        ? ($mDir . "/Language/{$lCode}/*.php")
                        : ($mDir . "/Language/{$lCode}/*AddTabs.php");
                    foreach (glob($tabGlob) ?: [] as $tabLangFile) {
                        $domain = pathinfo($tabLangFile, PATHINFO_FILENAME);
                        if ($domain === 'ThemeMng') {
                            continue;
                        }
                        $loaded = require $tabLangFile;
                        if (is_array($loaded)) {
                            $translations[$domain] = isset($translations[$domain])
                                ? array_replace_recursive($translations[$domain], $loaded)
                                : $loaded;
                        }
                    }
                }
            }
        }

        return $translations;
    }

    /**
     * Resolves the lowercase module key of the currently routed Controller (`Modules\{Folder}\Controllers\...`).
     *
     * @param array<string, array<string, mixed>> $installedMods Active installed module manifests
     *
     * @return string
     */
    public static function resolveActiveModuleKey(array $installedMods): string
    {
        try {
            if (function_exists('service')) {
                $router     = service('router');
                $controller = is_object($router) && method_exists($router, 'controllerName')
                    ? (string) $router->controllerName()
                    : '';
                if (preg_match('/Modules\\\\([^\\\\]+)\\\\/i', $controller, $m)) {
                    $folderLower = strtolower($m[1]);
                    if (isset($installedMods[$folderLower])) {
                        return $folderLower;
                    }
                    foreach ($installedMods as $k => $meta) {
                        if (strtolower((string) ($meta['folder'] ?? '')) === $folderLower) {
                            return (string) $k;
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            // Fall back to URI segment matching when router service is unavailable
        }

        $uriFirst = strtolower((string) explode('/', trim(uri_string(), '/'))[0]);
        if ($uriFirst === '' || $uriFirst === 'dashboard' || $uriFirst === 'home') {
            return 'thememng';
        }
        if (isset($installedMods[$uriFirst])) {
            return $uriFirst;
        }
        foreach ($installedMods as $k => $meta) {
            foreach ((array) ($meta['routePrefixes'] ?? []) as $prefix) {
                $pFirst = strtolower((string) explode('/', trim((string) $prefix, '/'))[0]);
                if ($pFirst !== '' && $uriFirst === $pFirst) {
                    return (string) $k;
                }
            }
        }

        return 'thememng';
    }
}
