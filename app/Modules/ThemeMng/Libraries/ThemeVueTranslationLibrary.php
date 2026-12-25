<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Libraries;

use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Throwable;

/**
 * ThemeVueTranslationLibrary (`app/Modules/ThemeMng/Libraries/ThemeVueTranslationLibrary.php`).
 *
 * Builds and caches host-scoped, content-hashed Vue 3 translation JS bundles
 * (`GET /i18n/{locale}/{scope}.{hash}.js`) for the Core Shell (`App`, `LegalMng`)
 * and the currently routed active module (including host-filtered AddTabs dictionaries).
 */
final class ThemeVueTranslationLibrary
{
    /**
     * CI4 Cache key prefix for compiled Vue translation bundles (matched by `theme_*` flush).
     *
     * @var string
     */
    private const CACHE_PREFIX = 'theme_i18n_v1_';

    /**
     * Atomic cache generation key ensuring cross-driver invalidation (including Memcached).
     *
     * @var string
     */
    private const GEN_CACHE_KEY = 'theme_i18n_gen';

    /**
     * Server-side compiled bundle cache lifetime in seconds (24 hours).
     *
     * @var int
     */
    private const CACHE_TTL = 86400;

    /**
     * JSON encoding flags guaranteeing XSS-safe JavaScript embedding.
     *
     * @var int
     */
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * Module keys that host cross-module AddTabs (dashboard, profile, usermng, settings, modulemng).
     *
     * @var list<string>
     */
    private const ADDTABS_HOST_KEYS = ['thememng', 'profile', 'usermng', 'settingsmng', 'modulemng'];

    /**
     * In-process memoized compiled bundles keyed by cache key (reset on `clearCache()` / worker hooks).
     *
     * @var array<string, array{lang: string, scope: string, hash: string, js: string}>
     */
    private static array $memoryBundles = [];

    /**
     * In-process memoized cache generation counter.
     *
     * @var int|null
     */
    private static ?int $cachedGeneration = null;

    /**
     * Clears in-process and shared CI4 cache entries for compiled Vue translation bundles.
     * Bumps the generation counter so drivers without `deleteMatching()` (e.g. Memcached) invalidate cleanly.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::$memoryBundles    = [];
        $nextGen                = (self::getGeneration() + 1);
        self::$cachedGeneration = $nextGen;

        if (! function_exists('cache')) {
            return;
        }

        try {
            $cache = cache();
            $cache->save(self::GEN_CACHE_KEY, $nextGen, 0);
            $cache->deleteMatching(self::CACHE_PREFIX . '*');
        } catch (Throwable $e) {
            // Non-fatal when cache driver does not support pattern deletion
        }
    }

    /**
     * Returns the list of supported locale codes configured in Site Settings with a safe fallback during DB outages.
     *
     * @return list<string>
     */
    public static function resolveSupportedLanguages(): array
    {
        $langs = ['tr', 'en', 'de'];
        try {
            if (function_exists('setting')) {
                $rawSup = (array) (setting('Site.supportedLanguages') ?? ['tr', 'en', 'de']);
                $def    = strtolower(trim((string) (setting('Site.defaultLanguage') ?? 'tr')));
                $clean  = array_values(array_unique(array_filter(
                    array_map(static fn (mixed $v): string => strtolower(trim((string) $v)), array_merge([$def], $rawSup)),
                    static fn (string $c): bool => preg_match('/\A[a-z]{2,5}\z/', $c) === 1
                )));
                if ($clean !== []) {
                    $langs = $clean;
                }
            }
        } catch (Throwable $e) {
            // Preserve baseline locale whitelist when settings storage is unavailable
        }

        return $langs;
    }

    /**
     * Resolves the cacheable, version-hashed JS bundle URL (`site_url('i18n/...')`) for the active routed module.
     *
     * @param string                              $activeLang    Active ISO language code
     * @param array<string, array<string, mixed>> $installedMods Active installed module manifests
     * @param string                              $host          Active request hostname (empty resolves current request)
     *
     * @return string Subfolder- and `indexPage`-safe script URL
     */
    public static function resolveActiveBundleUrl(string $activeLang, array $installedMods, string $host = ''): string
    {
        $scope = self::resolveActiveModuleKey($installedMods);
        if (! isset($installedMods[$scope])) {
            $scope = 'thememng';
        }

        $bundle = self::resolveCompiledBundle($activeLang, $scope, $installedMods, $host);
        $path   = "i18n/{$bundle['lang']}/{$bundle['scope']}.{$bundle['hash']}.js";

        return function_exists('site_url') ? site_url($path) : '/' . $path;
    }

    /**
     * Resolves (from memory, CI4 cache, or fresh compile) the content-hashed JS bundle for `($activeLang, $scope, $host)`.
     *
     * @param string                              $activeLang    Active ISO language code
     * @param string                              $scope         Lowercase installed module key
     * @param array<string, array<string, mixed>> $installedMods Active installed module manifests
     * @param string                              $host          Active request hostname (empty resolves current request)
     *
     * @return array{lang: string, scope: string, hash: string, js: string}
     */
    public static function resolveCompiledBundle(string $activeLang, string $scope, array $installedMods, string $host = ''): array
    {
        $lang        = preg_match('/\A[a-z]{2,5}\z/', strtolower(trim($activeLang))) === 1 ? strtolower(trim($activeLang)) : 'tr';
        $cleanScope  = strtolower(trim($scope)) ?: 'thememng';
        $hostOrNull  = $host !== '' ? $host : null;
        $topologySig = self::computeTopologySignature($lang, $cleanScope, $installedMods, $hostOrNull);
        $gen         = self::getGeneration();
        $cacheKey    = self::CACHE_PREFIX . $gen . '_' . $lang . '_' . $cleanScope . '_' . $topologySig;

        if (isset(self::$memoryBundles[$cacheKey])) {
            return self::$memoryBundles[$cacheKey];
        }

        if (function_exists('cache')) {
            try {
                $cached = cache()->get($cacheKey);
                if (is_array($cached) && is_string($cached['hash'] ?? null) && is_string($cached['js'] ?? null)) {
                    $bundle = [
                        'lang'  => $lang,
                        'scope' => $cleanScope,
                        'hash'  => $cached['hash'],
                        'js'    => $cached['js'],
                    ];
                    self::$memoryBundles[$cacheKey] = $bundle;

                    return $bundle;
                }
            } catch (Throwable $e) {
                // Fall through to fresh compile if cache backend is unavailable
            }
        }

        $dict   = self::buildActiveModuleVueTranslations($lang, $installedMods, $cleanScope, $hostOrNull);
        $json   = (string) json_encode($dict, self::JSON_FLAGS);
        if ($json === '' || $json === 'false') {
            $json = '{}';
        }
        $hash   = substr(hash('sha256', $json), 0, 16);
        $js     = 'window.__TRANSLATIONS__=Object.assign(window.__TRANSLATIONS__||{},' . $json . ');';
        $bundle = [
            'lang'  => $lang,
            'scope' => $cleanScope,
            'hash'  => $hash,
            'js'    => $js,
        ];

        self::$memoryBundles[$cacheKey] = $bundle;

        if (function_exists('cache')) {
            try {
                cache()->save($cacheKey, ['hash' => $hash, 'js' => $js], self::CACHE_TTL);
            } catch (Throwable $e) {
                // Non-fatal if cache store is read-only or unavailable
            }
        }

        return $bundle;
    }

    /**
     * Checks whether an HTTP `If-None-Match` header matches the given ETag hash per RFC 9110.
     *
     * @param string $headerValue Raw `If-None-Match` request header value
     * @param string $etagHash    Unquoted 16-char hex bundle hash
     *
     * @return bool
     */
    public static function matchesIfNoneMatch(string $headerValue, string $etagHash): bool
    {
        $trimmed = trim($headerValue);
        if ($trimmed === '' || $etagHash === '') {
            return false;
        }
        if ($trimmed === '*') {
            return true;
        }

        foreach (explode(',', $trimmed) as $token) {
            $cand = trim($token);
            if (str_starts_with($cand, 'W/') || str_starts_with($cand, 'w/')) {
                $cand = trim(substr($cand, 2));
            }
            $cand = trim($cand, '"');
            if ($cand !== '' && hash_equals($etagHash, $cand)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Loads Vue 3 SPA translations strictly for the Core Shell (`App`, `LegalMng`)
     * and the currently routed Active Module (`Method A` — Lazy Per-Module Loading).
     *
     * @param string                              $activeLang     Active ISO language code
     * @param array<string, array<string, mixed>> $installedMods  Active installed module manifests
     * @param string|null                         $explicitModKey Optional explicit module key override
     * @param string|null                         $explicitHost   Optional explicit hostname for HostProfile filtering
     *
     * @return array<string, array<string, mixed>>
     */
    public static function buildActiveModuleVueTranslations(
        string $activeLang,
        array $installedMods,
        ?string $explicitModKey = null,
        ?string $explicitHost = null
    ): array {
        $fallbackLang  = in_array($activeLang, ['tr', 'en', 'de'], true) ? $activeLang : 'en';
        $langLoadChain = array_values(array_unique([$fallbackLang, $activeLang]));
        $activeModKey  = ($explicitModKey !== null && $explicitModKey !== '')
            ? strtolower(trim($explicitModKey))
            : self::resolveActiveModuleKey($installedMods);
        $isAddTabsHost = in_array($activeModKey, self::ADDTABS_HOST_KEYS, true);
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
                    if (class_exists(HostProfileLibrary::class)
                        && ! HostProfileLibrary::isModuleAllowedForHost((string) $modKey, $explicitHost)
                    ) {
                        continue;
                    }
                    $mDir = (string) ($modMeta['dir'] ?? '');
                    if ($mDir === '' || ! is_dir($mDir . "/Language/{$lCode}")) {
                        continue;
                    }
                    $hasHostTabs = self::moduleHasHostTabs($modMeta);
                    $tabGlob     = $hasHostTabs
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

    /**
     * Computes a deterministic topology fingerprint for `($lang, $scope, $host)` so multi-host
     * module filters never cross-contaminate cached bundles and dev edits bust hashes automatically.
     *
     * @param string                              $lang          Normalized locale code
     * @param string                              $scope         Normalized module key
     * @param array<string, array<string, mixed>> $installedMods Installed module manifests
     * @param string|null                         $host          Normalized hostname or null
     *
     * @return string 12-char hex topology digest
     */
    private static function computeTopologySignature(string $lang, string $scope, array $installedMods, ?string $host): string
    {
        $isAddTabsHost = in_array($scope, self::ADDTABS_HOST_KEYS, true);
        $parts         = ['scope:' . $scope, 'lang:' . $lang, 'tabs:' . ($isAddTabsHost ? '1' : '0')];

        $targetModKeys = array_values(array_unique(array_filter([
            'thememng',
            'legalmng',
            $scope,
            $scope === 'settingsmng' ? 'modulemng' : '',
        ])));
        sort($targetModKeys);

        foreach ($targetModKeys as $mk) {
            $ver     = (string) ($installedMods[$mk]['version'] ?? '1.0.0');
            $parts[] = 't:' . $mk . ':' . $ver;
        }

        if ($isAddTabsHost) {
            $modKeys = array_keys($installedMods);
            sort($modKeys);
            foreach ($modKeys as $modKey) {
                if (class_exists(HostProfileLibrary::class)
                    && ! HostProfileLibrary::isModuleAllowedForHost((string) $modKey, $host)
                ) {
                    continue;
                }
                $meta    = $installedMods[$modKey];
                $ver     = (string) ($meta['version'] ?? '1.0.0');
                $hasTabs = self::moduleHasHostTabs($meta) ? '1' : '0';
                $parts[] = 'h:' . $modKey . ':' . $ver . ':' . $hasTabs;
            }
        }

        // In non-production environments, include language file mtime+size so local edits bust immutable URLs immediately
        if (! defined('ENVIRONMENT') || ENVIRONMENT !== 'production') {
            $fallbackLang  = in_array($lang, ['tr', 'en', 'de'], true) ? $lang : 'en';
            $langLoadChain = array_values(array_unique([$fallbackLang, $lang]));
            foreach ($langLoadChain as $lCode) {
                $dirs = [APPPATH . "Language/{$lCode}"];
                foreach ($targetModKeys as $mk) {
                    if (! empty($installedMods[$mk]['dir'])) {
                        $dirs[] = $installedMods[$mk]['dir'] . "/Language/{$lCode}";
                    }
                }
                foreach ($dirs as $dir) {
                    if (is_dir($dir)) {
                        foreach (glob($dir . '/*.php') ?: [] as $f) {
                            $parts[] = 'f:' . basename($f) . ':' . (string) @filemtime($f) . ':' . (string) @filesize($f);
                        }
                    }
                }
                if ($isAddTabsHost) {
                    foreach ($installedMods as $modKey => $meta) {
                        if (class_exists(HostProfileLibrary::class)
                            && ! HostProfileLibrary::isModuleAllowedForHost((string) $modKey, $host)
                        ) {
                            continue;
                        }
                        $mDir = (string) ($meta['dir'] ?? '');
                        if ($mDir === '' || ! is_dir($mDir . "/Language/{$lCode}")) {
                            continue;
                        }
                        $globPat = self::moduleHasHostTabs($meta)
                            ? ($mDir . "/Language/{$lCode}/*.php")
                            : ($mDir . "/Language/{$lCode}/*AddTabs.php");
                        foreach (glob($globPat) ?: [] as $f) {
                            $parts[] = 'a:' . $modKey . ':' . basename($f) . ':' . (string) @filemtime($f) . ':' . (string) @filesize($f);
                        }
                    }
                }
            }
        }

        return substr(hash('sha256', implode('|', $parts)), 0, 12);
    }

    /**
     * Checks whether a module manifest registers any cross-module host tab contributions.
     *
     * @param array<string, mixed> $modMeta Module manifest metadata
     *
     * @return bool
     */
    private static function moduleHasHostTabs(array $modMeta): bool
    {
        return ! empty($modMeta['dashboardTabs'])
            || ! empty($modMeta['profileTabs'])
            || ! empty($modMeta['usermngTabs'])
            || ! empty($modMeta['usermenuTabs'])
            || ! empty($modMeta['settingsTabs']);
    }

    /**
     * Reads the current cache generation counter from memory or CI4 cache.
     *
     * @return int
     */
    private static function getGeneration(): int
    {
        if (self::$cachedGeneration !== null) {
            return self::$cachedGeneration;
        }

        $gen = 1;
        if (function_exists('cache')) {
            try {
                $stored = cache()->get(self::GEN_CACHE_KEY);
                if (is_numeric($stored) && (int) $stored > 0) {
                    $gen = (int) $stored;
                }
            } catch (Throwable $e) {
                $gen = 1;
            }
        }

        self::$cachedGeneration = $gen;

        return $gen;
    }
}
