<?php

declare(strict_types=1);

namespace Modules\MenuMng\Libraries;

use Modules\ModuleMng\Libraries\ModuleDiscoveryLibrary;
use Modules\ModuleMng\Libraries\ModuleManager;

/**
 * MenuRouteInspector
 *
 * Inspects registered CodeIgniter 4 routes, module route files, and available
 * sidebar icon definitions for the MenuMng administration UI.
 */
final class MenuRouteInspector
{
    /**
     * Per-request cache of known route suggestions keyed by active locale.
     *
     * @var array<string, array<string, array{title: string, icon: string, color: string, permission: string}>>
     */
    private static array $knownSuggestionsCache = [];

    /**
     * Returns all available sidebar icons (PrimeIcons v8 identifiers).
     *
     * @return list<array{name: string, label: string, type: string}>
     */
    public static function getAvailableIcons(): array
    {
        $primeKeys = [
            'home', 'users', 'user', 'shield', 'verified', 'box', 'shopping_cart', 'shopping_bag', 'book', 'bookmark',
            'chart_bar', 'chart_line', 'chart_pie', 'file', 'file_edit', 'folder', 'cog', 'sliders_h', 'bell', 'envelope',
            'list', 'bars', 'th_large', 'table', 'database', 'lock', 'key', 'search', 'star', 'sparkles',
            'palette', 'calendar', 'globe', 'heart', 'tag', 'tags', 'history', 'id_card', 'flag', 'paperclip',
            'headphones', 'check_square', 'send', 'sign_out', 'truck', 'mobile', 'desktop', 'print', 'inbox', 'credit_card',
            'calculator', 'map_marker', 'comments', 'building', 'briefcase', 'server', 'code', 'filter', 'download', 'upload',
            'check_circle', 'info_circle', 'pencil', 'trash', 'eye', 'plus', 'refresh', 'link', 'copy', 'ticket',
            'percentage', 'wallet', 'user_plus', 'user_edit', 'exclamation_triangle',
        ];

        $icons = [];
        foreach ($primeKeys as $key) {
            $icons[] = [
                'name'  => 'pi pi-' . str_replace('_', '-', $key),
                'label' => lang('MenuMng.icons.' . $key),
                'type'  => 'prime',
            ];
        }

        return $icons;
    }

    /**
     * Extracts web GET routes from CI4 RouteCollection and module `Routes.php` files.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function getSystemControllerRoutes(): array
    {
        $controllerRoutesMap = [];
        $routesCollection    = service('routes');

        foreach (['GET', '*'] as $verb) {
            try {
                $rawRoutes = $routesCollection->getRoutes($verb);
                if (! is_array($rawRoutes)) {
                    continue;
                }
                foreach ($rawRoutes as $routePattern => $handler) {
                    if (is_string($handler) && $handler !== '') {
                        self::addRouteToMap($controllerRoutesMap, (string) $routePattern, $handler);
                    } elseif (is_array($handler) && isset($handler[0], $handler[1]) && is_string($handler[0])) {
                        $handlerStr = $handler[0] . '::' . $handler[1];
                        self::addRouteToMap($controllerRoutesMap, (string) $routePattern, $handlerStr);
                    }
                }
            } catch (\Throwable $e) {
                log_message('debug', '[MenuRouteInspector::getSystemControllerRoutes] ' . $e->getMessage());
            }
        }

        $routeFiles       = [APPPATH . 'Config/Routes.php'];
        $moduleRouteFiles = glob(APPPATH . 'Modules/*/Config/Routes.php');
        if (is_array($moduleRouteFiles)) {
            $routeFiles = array_merge($routeFiles, $moduleRouteFiles);
        }

        $extractRoutesFromBlock = static function (string $block, string $groupPrefix = '') use (&$controllerRoutesMap): void {
            if (str_starts_with(strtolower(trim($groupPrefix, '/')), 'api')) {
                return;
            }
            if (preg_match_all('/\$routes->(?:get|match|add)\s*\(\s*[\'"]([^\'"]*)[\'"]\s*,\s*[\'"]([^\'"]+)[\'"](?:\s*,.*?)?\s*\)/i', $block, $strMatches, PREG_SET_ORDER)) {
                foreach ($strMatches as $rMatch) {
                    $pattern = trim($rMatch[1], '/');
                    $handler = $rMatch[2];
                    if ($groupPrefix !== '' || str_contains($handler, '::')) {
                        $fullUri = '/' . trim(($groupPrefix !== '' ? $groupPrefix . '/' : '') . $pattern, '/');
                        self::addRouteToMap($controllerRoutesMap, $fullUri, $handler);
                    }
                }
            }

            if (preg_match_all('/\$routes->(?:get|match|add)\s*\(\s*[\'"]([^\'"]*)[\'"]\s*,\s*\[\s*([A-Za-z0-9_\\\\]+)::class\s*,\s*[\'"]([^\'"]+)[\'"]\s*\](?:\s*,.*?)?\s*\)/i', $block, $arrMatches, PREG_SET_ORDER)) {
                foreach ($arrMatches as $rMatch) {
                    $pattern = trim($rMatch[1], '/');
                    $handler = $rMatch[2] . '::' . $rMatch[3];
                    $fullUri = '/' . trim(($groupPrefix !== '' ? $groupPrefix . '/' : '') . $pattern, '/');
                    self::addRouteToMap($controllerRoutesMap, $fullUri, $handler);
                }
            }
        };

        foreach ($routeFiles as $routesFilePath) {
            if (! file_exists($routesFilePath)) {
                continue;
            }
            $routesContent   = (string) file_get_contents($routesFilePath);
            $topLevelContent = $routesContent;

            if (preg_match_all('/\$routes->group\s*\(\s*[\'"]([^\'"]*)[\'"].*?(?:static\s+)?function\s*\(\s*(?:[A-Za-z0-9_\\\\]+\s+)?\$routes\s*\)\s*(?:use\s*\([^)]*\)\s*)?(?::\s*void\s*)?\{(.*?)\}\s*\)\s*;/s', $routesContent, $groupMatches, PREG_SET_ORDER)) {
                foreach ($groupMatches as $gMatch) {
                    $groupPrefix     = trim($gMatch[1], '/');
                    $topLevelContent = str_replace($gMatch[0], '', $topLevelContent);
                    $extractRoutesFromBlock($gMatch[2], $groupPrefix);
                }
            }

            $extractRoutesFromBlock($topLevelContent, '');
        }

        $controllerFiles = array_merge(
            glob(APPPATH . 'Controllers/*.php') ?: [],
            glob(APPPATH . 'Modules/*/Controllers/*.php') ?: []
        );
        foreach ($controllerFiles as $cFile) {
            $cName = pathinfo($cFile, PATHINFO_FILENAME);
            if (! in_array($cName, ['BaseController', 'WebBaseController'], true) && ! isset($controllerRoutesMap[$cName])) {
                $controllerRoutesMap[$cName] = [];
            }
        }

        ksort($controllerRoutesMap);

        return $controllerRoutesMap;
    }

    /**
     * Adds one normalized route entry to the controller-grouped route map, filtering out API and utility endpoints.
     *
     * @param array<string, mixed> $map          Route map (by reference)
     * @param string               $routePattern Route URI pattern
     * @param string               $handler      `Controller::method` handler
     *
     * @return void
     */
    private static function addRouteToMap(array &$map, string $routePattern, string $handler): void
    {
        $parts          = explode('::', $handler);
        $controllerFull = $parts[0] ?? '';
        $method         = $parts[1] ?? 'index';

        if (str_contains($controllerFull, '\\Api\\')) {
            return;
        }

        $controllerName = basename(str_replace('\\', '/', $controllerFull));
        if ($controllerName === '' || $controllerName === 'Closure' || $controllerName === 'Other') {
            return;
        }

        $cleanPath = '/' . ltrim($routePattern, '/');
        $cleanPath = (string) preg_replace('/\/\([^)]+\)/', '', $cleanPath);
        if ($cleanPath === '') {
            $cleanPath = '/';
        }

        $excludedPrefixes = ['/api', '/menumng/api', '/menumng/csrf', '/menumng/state', '/menulangmng/state', '/logout', '/switch-engine', '/switch-language', '/auth/a'];
        foreach ($excludedPrefixes as $excluded) {
            if ($cleanPath === $excluded || str_starts_with($cleanPath, $excluded . '/')) {
                return;
            }
        }

        $displayPath = (string) preg_replace('/\([^)]+\)/', '{param}', '/' . ltrim($routePattern, '/'));

        if (! isset($map[$controllerName])) {
            $map[$controllerName] = [];
        }

        $existingPaths = array_column($map[$controllerName], 'path');
        if (! in_array($cleanPath, $existingPaths, true)) {
            $suggestions              = self::getRouteSuggestions($controllerName, $cleanPath, $method);
            $map[$controllerName][] = [
                'path'                => $cleanPath,
                'displayPath'         => $displayPath,
                'handler'             => $handler,
                'method'              => $method,
                'label'               => "{$cleanPath} ({$method})",
                'suggestedTitle'      => $suggestions['title'],
                'suggestedIcon'       => $suggestions['icon'],
                'suggestedColor'      => $suggestions['color'],
                'suggestedPermission' => $suggestions['permission'],
            ];
        }
    }

    /**
     * Resolves smart title, icon, and permission suggestions from Core routes and module manifests.
     *
     * @param string $controllerName Controller class basename
     * @param string $cleanPath      Normalized route URI path
     * @param string $method         Controller method name
     *
     * @return array{title: string, icon: string, color: string, permission: string}
     */
    private static function getRouteSuggestions(string $controllerName, string $cleanPath, string $method): array
    {
        $locale = function_exists('service') ? (string) service('language')->getLocale() : 'tr';

        if (! isset(self::$knownSuggestionsCache[$locale])) {
            $knownMap = [
                '/dashboard'   => ['title' => lang('MenuMng.route_dashboard'), 'icon' => 'pi pi-th-large', 'color' => 'brand', 'permission' => ''],
                '/'            => ['title' => lang('MenuMng.route_dashboard'), 'icon' => 'pi pi-th-large', 'color' => 'brand', 'permission' => ''],
                '/settings'    => ['title' => lang('MenuMng.route_settings'), 'icon' => 'pi pi-sliders-h', 'color' => 'brand', 'permission' => 'settings.access'],
                '/modulemng'   => ['title' => lang('MenuMng.route_modulemng'), 'icon' => 'pi pi-box', 'color' => 'brand', 'permission' => 'modulemng.access'],
                '/usermng'     => ['title' => lang('MenuMng.route_usermng'), 'icon' => 'pi pi-users', 'color' => 'brand', 'permission' => 'usermng.access'],
                '/usermng/add' => ['title' => lang('MenuMng.route_usermng_add'), 'icon' => 'pi pi-user-plus', 'color' => 'brand', 'permission' => 'usermng.action'],
                '/rolemng'     => ['title' => lang('MenuMng.route_rolemng'), 'icon' => 'pi pi-shield', 'color' => 'brand', 'permission' => 'rolemng.access'],
                '/menumng'     => ['title' => lang('MenuMng.breadcrumb'), 'icon' => 'pi pi-bars', 'color' => 'brand', 'permission' => 'menu.access'],
            ];

            foreach (ModuleManager::getAllDiscoveredModules() as $mod) {
                $modColor = MenuLocalizer::normalizeColorKey((string) ($mod['color'] ?? 'brand'), 'brand');
                foreach ((array) ($mod['menus'] ?? []) as $mGroup) {
                    foreach ((array) ($mGroup['items'] ?? []) as $item) {
                        $mPath = '/' . ltrim((string) ($item['path'] ?? ''), '/');
                        if ($mPath !== '/' && ! isset($knownMap[$mPath])) {
                            $knownMap[$mPath] = [
                                'title'      => (string) ($item['title'] ?? $mPath),
                                'icon'       => ModuleManager::normalizeIconClass((string) ($item['icon'] ?? 'pi pi-compass')),
                                'color'      => $modColor,
                                'permission' => (string) ($item['perm'] ?? ''),
                            ];
                        }
                    }
                }
            }

            self::$knownSuggestionsCache[$locale] = $knownMap;
        }

        $knownMap = self::$knownSuggestionsCache[$locale];

        if (isset($knownMap[$cleanPath])) {
            return $knownMap[$cleanPath];
        }

        $baseName = (string) preg_replace('/Controller$/', '', $controllerName);

        return [
            'title'      => $baseName . ($method !== 'index' ? ' - ' . ucfirst($method) : ''),
            'icon'       => 'pi pi-compass',
            'color'      => 'brand',
            'permission' => '',
        ];
    }

    /**
     * Normalizes submitted icon tokens while preserving invalid strings so `MenuMngValidation` rejects them with `422`.
     *
     * @param string $rawIcon  Raw icon string submitted by the user
     * @param int    $isHeader Header flag (`1` or `0`)
     *
     * @return string
     */
    public static function normalizeSubmittedIcon(string $rawIcon, int $isHeader): string
    {
        $clean = trim($rawIcon);
        if ($clean === '') {
            return $isHeader === 1 ? 'pi pi-folder' : 'pi pi-shield';
        }
        if (str_starts_with($clean, 'pi ')) {
            return $clean;
        }
        if (str_starts_with($clean, 'pi-')) {
            return 'pi ' . $clean;
        }

        $mapped = ModuleDiscoveryLibrary::normalizeIconClass($clean);
        if ($mapped !== 'pi pi-box' || in_array(strtolower($clean), ['package', 'box', 'boxcubeicon', 'boxicon'], true)) {
            return $mapped;
        }

        return $clean;
    }
}
