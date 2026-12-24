<?php

declare(strict_types=1);

namespace Modules\MenuMng\Models;

use CodeIgniter\Model;
use Modules\MenuMng\Libraries\MenuHierarchyService;
use Modules\MenuMng\Libraries\MenuLocalizer;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\ModuleMng\Models\SystemActivityLogModel;
use Modules\SettingsMng\Libraries\HostProfileLibrary;

/**
 * MenuModel (`shield_menu_items`)
 *
 * Manages the sidebar menu hierarchy, module menu synchronization, multi-language
 * menu titles, audit logging, and permission-filtered menu tree generation with zero traits.
 */
final class MenuModel extends Model
{
    /** @var string */
    protected $table = 'shield_menu_items';

    /** @var string */
    protected $primaryKey = 'id';

    /** @var bool */
    protected $useAutoIncrement = true;

    /** @var string */
    protected $returnType = 'array';

    /** @var bool */
    protected $useSoftDeletes = false;

    /** @var bool */
    protected $protectFields = true;

    /** @var list<string> */
    protected $allowedFields = [
        'parent_id',
        'title',
        'title_lang',
        'route_path',
        'icon',
        'icon_color',
        'permission_name',
        'sort_order',
        'is_header',
        'is_active',
    ];

    /** @var bool */
    protected $useTimestamps = true;

    /** @var string */
    protected $dateFormat = 'datetime';

    /** @var string */
    protected $createdField = 'created_at';

    /** @var string */
    protected $updatedField = 'updated_at';

    /**
     * In-memory per-request cache for `getTreeForUser()` keyed by host, user, and locale.
     *
     * @var array<string, list<array<string, mixed>>>
     */
    protected static array $userTreeCache = [];

    /**
     * Resets only in-memory per-request static caches (safe for FrankenPHP Worker Mode).
     *
     * @return void
     */
    public static function resetRequestState(): void
    {
        self::$userTreeCache = [];
        MenuLocalizer::resetRequestState();
    }

    /**
     * Clear in-memory menu tree cache after mutations.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::$userTreeCache = [];
        MenuLocalizer::clearCache();
    }

    /**
     * Idempotently synchronize menu groups and items into `shield_menu_items`.
     * Returns the number of newly inserted or updated menu items.
     *
     * @param list<array<string, mixed>> $menuGroups    Menu group definitions from module manifests
     * @param bool                       $resetExisting Whether to reset existing menu items
     *
     * @return int
     */
    public function syncModuleMenuGroups(array $menuGroups, bool $resetExisting = false): int
    {
        $insertedCount = 0;

        foreach ($menuGroups as $group) {
            $headerTitle = trim((string) ($group['header'] ?? ''));
            if ($headerTitle === '') {
                continue;
            }

            $existingHeader = MenuHierarchyService::findMatchingSyncHeader(
                $this,
                $headerTitle,
                (array) ($group['items'] ?? [])
            );

            $headerMeta = $this->resolveHeaderModuleMeta(
                ['title' => $headerTitle, 'icon' => $group['icon'] ?? null],
                (array) ($group['items'] ?? [])
            );

            if ($existingHeader) {
                $headerId    = (int) $existingHeader['id'];
                $hdrUpdate   = [];
                $currentIcon = trim((string) ($existingHeader['icon'] ?? ''));
                if ($resetExisting) {
                    $hdrUpdate['is_active'] = 1;
                }
                if ($currentIcon === '' || in_array($currentIcon, ['PlugInIcon', 'folder', 'circle'], true)) {
                    $hdrUpdate['icon'] = $headerMeta['icon'];
                }
                if ($hdrUpdate !== []) {
                    $this->update($headerId, $hdrUpdate);
                }
            } else {
                $maxHeaderOrder = (int) ($this->where('is_header', 1)->selectMax('sort_order')->first()['sort_order'] ?? 0);
                $headerId       = (int) $this->insert([
                    'parent_id'       => null,
                    'title'           => $headerTitle,
                    'title_lang'      => json_encode($this->buildDefaultTitleLang($headerTitle, null), JSON_UNESCAPED_UNICODE),
                    'route_path'      => null,
                    'icon'            => $headerMeta['icon'],
                    'permission_name' => null,
                    'sort_order'      => $maxHeaderOrder + 1,
                    'is_header'       => 1,
                    'is_active'       => 1,
                ]);
            }

            foreach ((array) ($group['items'] ?? []) as $item) {
                $routePath = trim((string) ($item['path'] ?? ''));
                if ($routePath === '') {
                    continue;
                }

                $existsItem = $this->where('is_header', 0)
                    ->where('route_path', $routePath)
                    ->first();

                $itemTitle = (string) ($item['title'] ?? $routePath);
                $titleLang = json_encode($this->buildDefaultTitleLang($itemTitle, $routePath), JSON_UNESCAPED_UNICODE);

                if (! $existsItem) {
                    $maxItemOrder = (int) ($this->where('parent_id', $headerId)->selectMax('sort_order')->first()['sort_order'] ?? 0);
                    $this->insert([
                        'parent_id'       => $headerId,
                        'title'           => $itemTitle,
                        'title_lang'      => $titleLang,
                        'route_path'      => $routePath,
                        'icon'            => $item['icon'] ?? 'circle',
                        'permission_name' => $item['perm'] ?? null,
                        'sort_order'      => $maxItemOrder + 1,
                        'is_header'       => 0,
                        'is_active'       => 1,
                    ]);
                    $insertedCount++;
                } else {
                    $oldParentId = (int) ($existsItem['parent_id'] ?? 0);
                    $oldParent   = $oldParentId > 0 ? $this->find($oldParentId) : null;
                    $isLegacyHdr = is_array($oldParent)
                        && in_array(trim((string) ($oldParent['title'] ?? '')), ['SİSTEM & GÜVENLİK', 'SYSTEM & SECURITY'], true);

                    if ($resetExisting || ($isLegacyHdr && $oldParentId !== $headerId)) {
                        $maxItemOrder = (int) ($this->where('parent_id', $headerId)->selectMax('sort_order')->first()['sort_order'] ?? 0);
                        $updateData   = [
                            'parent_id'       => $headerId,
                            'title'           => $itemTitle,
                            'title_lang'      => $titleLang,
                            'icon'            => $item['icon'] ?? 'circle',
                            'permission_name' => $item['perm'] ?? null,
                            'is_active'       => 1,
                        ];
                        if ($oldParentId !== $headerId) {
                            $updateData['sort_order'] = $maxItemOrder + 1;
                        }
                        $this->update((int) $existsItem['id'], $updateData);
                        $insertedCount++;

                        if ($oldParentId > 0 && $oldParentId !== $headerId && is_array($oldParent) && empty($oldParent['route_path'])) {
                            $remaining = (int) $this->where('parent_id', $oldParentId)->countAllResults();
                            if ($remaining === 0) {
                                $this->delete($oldParentId);
                                $this->renormalizeOrders();
                            }
                        }
                    }
                }
            }
        }

        MenuHierarchyService::deduplicateManifestHeaders($this);
        self::clearCache();

        return $insertedCount;
    }

    /**
     * Check if the module backing a given route path is installed (Plug-and-Play Modular Guard).
     *
     * @param string|null $routePath Target route path
     *
     * @return bool
     */
    public function isRouteModuleAvailable(?string $routePath): bool
    {
        if (empty($routePath)) {
            return true;
        }

        return ModuleManager::isRouteAvailable($routePath);
    }

    /**
     * Get menu tree for sidebar filtered by user permissions & installed modules.
     * Optimized to execute a single SELECT query per request with in-memory caching.
     *
     * @return list<array<string, mixed>>
     */
    public function getTreeForUser(): array
    {
        $hostKey  = class_exists(HostProfileLibrary::class) ? HostProfileLibrary::getCurrentHost() : '';
        $uidKey   = (function_exists('auth') && auth()->loggedIn()) ? (int) (auth()->id() ?? 0) : 0;
        $langKey  = function_exists('service') ? (string) service('language')->getLocale() : 'tr';
        $cacheKey = $hostKey . '|' . $uidKey . '|' . $langKey;

        if (isset(self::$userTreeCache[$cacheKey])) {
            return self::$userTreeCache[$cacheKey];
        }

        $activeRows = $this->where('is_active', 1)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $rootEntries   = [];
        $subByParentId = [];

        foreach ($activeRows as $row) {
            $parentId = isset($row['parent_id']) ? (int) $row['parent_id'] : 0;
            if ($parentId <= 0) {
                $rootEntries[] = $row;
            } elseif ((int) ($row['is_header'] ?? 0) === 0) {
                $subByParentId[$parentId][] = $row;
            }
        }

        $user       = function_exists('auth') ? auth()->user() : null;
        $menuGroups = [];

        $secHome   = lang('MenuMng.section_home');
        $secSystem = lang('MenuMng.section_system');
        $secMgmt   = lang('MenuMng.section_management');

        $sectionMap = [
            'Ana Sayfa'                          => $secHome,
            'Home'                               => $secHome,
            lang('MenuMng.seed.header_home')     => $secHome,
            'Kullanıcı Yönetimi'                 => $secSystem,
            'User Management'                    => $secSystem,
            lang('MenuMng.seed.header_usermng')  => $secSystem,
            'Ayarlar'                            => $secSystem,
            'Settings'                           => $secSystem,
            lang('MenuMng.seed.header_settings') => $secSystem,
            'Sistem Yönetimi'                    => $secSystem,
            'System Management'                  => $secSystem,
        ];

        foreach ($rootEntries as $root) {
            if (! empty($root['permission_name'])) {
                if (! $user || ! $user->can((string) $root['permission_name'])) {
                    continue;
                }
            }

            if ((int) $root['is_header'] === 1) {
                if (! empty($root['route_path']) && ! $this->isRouteModuleAvailable($root['route_path'])) {
                    continue;
                }

                $rootId      = (int) $root['id'];
                $children    = $subByParentId[$rootId] ?? [];
                $headerMeta  = $this->resolveHeaderModuleMeta($root, $children);
                $headerItems = [];

                foreach ($children as $item) {
                    if (! $this->isRouteModuleAvailable($item['route_path'] ?? null)) {
                        continue;
                    }

                    if (! empty($item['permission_name'])) {
                        if (! $user || ! $user->can((string) $item['permission_name'])) {
                            continue;
                        }
                    }

                    $itemCustomColor = MenuLocalizer::normalizeColorKey(isset($item['icon_color']) ? (string) $item['icon_color'] : null, '');
                    $headerItems[]   = [
                        'id'              => (int) $item['id'],
                        'name'            => $this->resolveLocalizedTitle($item, $langKey),
                        'title_lang'      => $this->decodeTitleLang(isset($item['title_lang']) ? (string) $item['title_lang'] : null, (string) ($item['title'] ?? ''), (string) ($item['route_path'] ?? '')),
                        'path'            => $item['route_path'],
                        'icon'            => $item['icon'] ?: 'pi pi-shield',
                        'icon_color'      => $itemCustomColor,
                        'color'           => $itemCustomColor !== '' ? $itemCustomColor : $headerMeta['color'],
                        'permission_name' => $item['permission_name'],
                    ];
                }

                if (! empty($headerItems) || ! empty($root['route_path'])) {
                    $menuGroups[] = [
                        'id'         => $rootId,
                        'title'      => $this->resolveLocalizedTitle($root, $langKey),
                        'title_lang' => $this->decodeTitleLang(isset($root['title_lang']) ? (string) $root['title_lang'] : null, (string) ($root['title'] ?? ''), isset($root['route_path']) ? (string) $root['route_path'] : null),
                        'section'    => $sectionMap[$root['title']] ?? $secMgmt,
                        'route_path' => $root['route_path'],
                        'icon'       => $headerMeta['icon'],
                        'icon_color' => $headerMeta['iconColor'],
                        'color'      => $headerMeta['color'],
                        'moduleKey'  => $headerMeta['moduleKey'],
                        'is_header'  => 1,
                        'items'      => $headerItems,
                    ];
                }
            } else {
                if (! $this->isRouteModuleAvailable($root['route_path'] ?? null)) {
                    continue;
                }

                $headerMeta   = $this->resolveHeaderModuleMeta($root, []);
                $menuGroups[] = [
                    'id'         => (int) $root['id'],
                    'title'      => $this->resolveLocalizedTitle($root, $langKey),
                    'title_lang' => $this->decodeTitleLang(isset($root['title_lang']) ? (string) $root['title_lang'] : null, (string) ($root['title'] ?? ''), isset($root['route_path']) ? (string) $root['route_path'] : null),
                    'section'    => $sectionMap[$root['title']] ?? $secMgmt,
                    'route_path' => $root['route_path'] ?: '/',
                    'icon'       => $headerMeta['icon'],
                    'icon_color' => $headerMeta['iconColor'],
                    'color'      => $headerMeta['color'],
                    'moduleKey'  => $headerMeta['moduleKey'],
                    'is_header'  => 0,
                    'items'      => [],
                ];
            }
        }

        self::$userTreeCache[$cacheKey] = $menuGroups;

        return self::$userTreeCache[$cacheKey];
    }

    /**
     * Re-normalize sort_orders for root headers & standalone items (1..N) and subitems per header (1..M).
     * Only issues UPDATE statements for rows whose sort_order actually changed.
     *
     * @return void
     */
    public function renormalizeOrders(): void
    {
        $allRows = $this->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        $validHeaderIds = [];
        foreach ($allRows as $row) {
            $pid = isset($row['parent_id']) ? (int) $row['parent_id'] : 0;
            if ($pid <= 0 && (int) ($row['is_header'] ?? 0) === 1) {
                $validHeaderIds[(int) $row['id']] = true;
            }
        }

        $roots         = [];
        $subByParentId = [];
        $hasChanges    = false;

        foreach ($allRows as $row) {
            $parentId = isset($row['parent_id']) ? (int) $row['parent_id'] : 0;
            if ($parentId > 0 && isset($validHeaderIds[$parentId])) {
                $subByParentId[$parentId][] = $row;
            } else {
                if ($parentId > 0) {
                    $this->update((int) $row['id'], ['parent_id' => null]);
                    $row['parent_id'] = null;
                    $hasChanges       = true;
                }
                $roots[] = $row;
            }
        }

        $rOrder = 1;
        foreach ($roots as $r) {
            $expectedRootOrder = $rOrder++;
            if ((int) ($r['sort_order'] ?? 0) !== $expectedRootOrder) {
                $this->update((int) $r['id'], ['sort_order' => $expectedRootOrder]);
                $hasChanges = true;
            }

            $rootId   = (int) $r['id'];
            $subitems = $subByParentId[$rootId] ?? [];
            $iOrder   = 1;
            foreach ($subitems as $item) {
                $expectedItemOrder = $iOrder++;
                if ((int) ($item['sort_order'] ?? 0) !== $expectedItemOrder) {
                    $this->update((int) $item['id'], ['sort_order' => $expectedItemOrder]);
                    $hasChanges = true;
                }
            }
        }

        if ($hasChanges) {
            self::clearCache();
        }
    }

    /**
     * Returns the configured menu languages (`setting('MenuMng.languages')`).
     *
     * @param bool $onlyActive When true, returns only active languages (`status == 1`).
     *
     * @return list<array{code: string, name: array<string, string>, order: int, status: int}>
     */
    public function getMenuLanguages(bool $onlyActive = true): array
    {
        return MenuLocalizer::getMenuLanguages($onlyActive);
    }

    /**
     * Persists the menu language configuration (`MenuMng.languages`).
     *
     * @param list<array<string, mixed>> $languages
     *
     * @return void
     */
    public function saveMenuLanguages(array $languages): void
    {
        MenuLocalizer::saveMenuLanguages($languages);
    }

    /**
     * Builds the default multi-language (`tr`, `en`, `de`) translation map for known routes and headers.
     *
     * @param string      $title
     * @param string|null $routePath
     *
     * @return array<string, string>
     */
    public function buildDefaultTitleLang(string $title, ?string $routePath = null): array
    {
        return MenuLocalizer::buildDefaultTitleLang($title, $routePath);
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
    public function decodeTitleLang(?string $json, string $fallbackTitle = '', ?string $routePath = null): array
    {
        return MenuLocalizer::decodeTitleLang($json, $fallbackTitle, $routePath);
    }

    /**
     * Resolves the display title of a menu item according to the active session or request locale.
     *
     * @param array<string, mixed> $row
     * @param string|null          $locale
     *
     * @return string
     */
    public function resolveLocalizedTitle(array $row, ?string $locale = null): string
    {
        return MenuLocalizer::resolveLocalizedTitle($row, $locale);
    }

    /**
     * Resolves the `icon`, `color`, and `moduleKey` for a root menu header.
     *
     * @param array<string, mixed>       $root
     * @param list<array<string, mixed>> $children
     *
     * @return array{icon: string, color: string, defaultColor: string, iconColor: string, moduleKey: string}
     */
    public function resolveHeaderModuleMeta(array $root, array $children = []): array
    {
        return MenuLocalizer::resolveHeaderModuleMeta($root, $children);
    }

    /**
     * Populates missing `title_lang` and header `icon` values in the `shield_menu_items` table.
     *
     * @return void
     */
    public function ensureMenuTranslationsPopulated(): void
    {
        if (! $this->db->tableExists($this->table) || ! $this->db->fieldExists('title_lang', $this->table)) {
            return;
        }

        $rows          = $this->findAll();
        $itemsByParent = [];
        foreach ($rows as $rowItem) {
            $pid = (int) ($rowItem['parent_id'] ?? 0);
            if ($pid > 0) {
                $itemsByParent[$pid][] = $rowItem;
            }
        }

        $updatedAny = false;
        foreach ($rows as $r) {
            $rawJson   = $r['title_lang'] ?? null;
            $title     = (string) ($r['title'] ?? '');
            $routePath = isset($r['route_path']) ? (string) $r['route_path'] : null;

            $updatePayload = [];
            $defaults      = $this->buildDefaultTitleLang($title, $routePath);

            $needsLangUpdate = false;
            if ($rawJson === null || trim((string) $rawJson) === '') {
                $needsLangUpdate = true;
            } else {
                $parsed = json_decode((string) $rawJson, true);
                if (! is_array($parsed) || empty($parsed['tr']) || empty($parsed['en'])) {
                    $needsLangUpdate = true;
                } elseif (isset($defaults['en'], $defaults['tr']) && $defaults['en'] !== $defaults['tr'] && $parsed['en'] === $parsed['tr']) {
                    $needsLangUpdate = true;
                }
            }

            if ($needsLangUpdate) {
                $map                         = $this->decodeTitleLang(is_string($rawJson) ? $rawJson : null, $title, $routePath);
                $updatePayload['title_lang'] = json_encode($map, JSON_UNESCAPED_UNICODE);
            }

            $rawIcon = trim((string) ($r['icon'] ?? ''));
            if ((int) ($r['is_header'] ?? 0) === 1 && ($rawIcon === '' || in_array($rawIcon, ['PlugInIcon', 'folder', 'circle'], true))) {
                $meta                  = $this->resolveHeaderModuleMeta($r, $itemsByParent[(int) $r['id']] ?? []);
                $updatePayload['icon'] = $meta['icon'];
            }

            if ($updatePayload !== []) {
                $this->update((int) $r['id'], $updatePayload);
                $updatedAny = true;
            }
        }

        if ($updatedAny) {
            self::clearCache();
        }
    }

    /**
     * Writes an HMAC-chained menu management activity entry into `activity_logs`.
     *
     * @param string               $action   Action type (`'create'` | `'update'` | `'status_change'` | `'delete'`)
     * @param int                  $recordId Target menu item ID
     * @param array<string, mixed> $details  JSON-serializable change details
     *
     * @return bool
     */
    public function logMenuMngActivity(string $action, int $recordId = 0, array $details = []): bool
    {
        return SystemActivityLogModel::recordModuleActivity(
            'menumng',
            $action,
            $recordId,
            $details === [] ? null : $details,
            null,
            $this->db
        );
    }

    /**
     * Fetches recent HMAC-signed `menumng` audit log entries with integrity metadata stripped for UI display.
     *
     * @param int $limit Maximum number of audit entries to return (1..100)
     *
     * @return list<array<string, mixed>>
     */
    public function getRecentAuditLogs(int $limit = 30): array
    {
        $rows = SystemActivityLogModel::getModuleActivityHistory('menumng', $limit, '', $this->db);
        foreach ($rows as &$row) {
            unset($row['raw_details']);
            if (is_array($row['details'] ?? null)) {
                unset($row['details']['_integrity']);
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Return all menu items ordered by `sort_order ASC, id ASC`.
     *
     * @return list<array<string, mixed>>
     */
    public function getOrderedMenuItems(): array
    {
        return $this->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    /**
     * Delete all child menu items belonging to the given parent header ID.
     *
     * @param int $parentId
     *
     * @return bool
     */
    public function deleteByParentId(int $parentId): bool
    {
        if ($parentId <= 0) {
            return false;
        }

        $deleted = (bool) $this->where('parent_id', $parentId)->delete();
        if ($deleted) {
            self::clearCache();
        }

        return $deleted;
    }

    /**
     * Counts direct child menu items attached to a given parent header ID.
     *
     * @param int $parentId Parent menu header ID
     *
     * @return int
     */
    public function countChildItems(int $parentId): int
    {
        return (int) $this->where('parent_id', $parentId)->countAllResults();
    }
}
