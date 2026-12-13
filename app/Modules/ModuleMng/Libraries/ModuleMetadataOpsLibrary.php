<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * ModuleMetadataOpsLibrary — Module Dependency, Metadata & Feature-Toggle Helpers.
 *
 * Extracted from `ModuleLifecycleLibrary` to keep lifecycle orchestration concise while
 * handling dependency resolution, metadata/menu synchronization, feature flags, and rollbacks.
 */
final class ModuleMetadataOpsLibrary
{
    /**
     * Checks whether all required modules (`requires` in `Config/Module.php`) are installed and enabled.
     *
     * @param string $moduleKey Target module key
     *
     * @return list<string> Missing or inactive dependency titles/keys
     */
    public static function checkMissingDependencies(string $moduleKey): array
    {
        $moduleKey = strtolower(trim($moduleKey));
        $all       = ModuleManager::getAllDiscoveredModules();
        $mod       = $all[$moduleKey] ?? null;

        if ($mod === null) {
            return [];
        }

        $missing = [];
        foreach ((array) ($mod['requires'] ?? []) as $reqKey) {
            $reqKeyStr = strtolower(trim((string) $reqKey));
            if ($reqKeyStr === '' || $reqKeyStr === $moduleKey) {
                continue;
            }
            $reqMod = $all[$reqKeyStr] ?? null;
            if ($reqMod === null || empty($reqMod['installed']) || empty($reqMod['enabled'])) {
                $missing[] = $reqMod !== null
                    ? (string) ($reqMod['title'] ?? $reqMod['name'] ?? $reqKeyStr)
                    : $reqKeyStr;
            }
        }

        return $missing;
    }

    /**
     * Finds modules that declare `$moduleKey` in their `requires` list.
     *
     * @param string $moduleKey  Target module key
     * @param bool   $onlyActive When true, returns only currently active dependents
     *
     * @return list<string> Dependent module titles
     */
    public static function checkReverseDependents(string $moduleKey, bool $onlyActive = true): array
    {
        $moduleKey  = strtolower(trim($moduleKey));
        $all        = ModuleManager::getAllDiscoveredModules();
        $dependents = [];

        foreach ($all as $otherKey => $otherMod) {
            if ($otherKey === $moduleKey) {
                continue;
            }
            $reqs = array_map('strtolower', (array) ($otherMod['requires'] ?? []));
            if (! in_array($moduleKey, $reqs, true)) {
                continue;
            }
            if ($onlyActive) {
                if (! empty($otherMod['installed']) && ! empty($otherMod['enabled'])) {
                    $dependents[] = (string) ($otherMod['title'] ?? $otherMod['name'] ?? $otherKey);
                }
            } elseif (! empty($otherMod['installed'])) {
                $dependents[] = (string) ($otherMod['title'] ?? $otherMod['name'] ?? $otherKey);
            }
        }

        return $dependents;
    }

    /**
     * Updates module display title, description, icon, color, and site branding in `systemmodules` and sidebar menus.
     * Supports optimistic concurrency locking via optional `expectedUpdatedAt`.
     *
     * @param string               $moduleKey Target module key
     * @param array<string, mixed> $input     Submitted metadata values
     *
     * @return array{success: bool, conflict?: bool, message: string}
     */
    public static function updateModuleInfo(string $moduleKey, array $input): array
    {
        $moduleKey = strtolower(trim($moduleKey));
        $all       = ModuleManager::getAllDiscoveredModules();

        if (! isset($all[$moduleKey])) {
            return ['success' => false, 'message' => lang('ModuleMng.manager.module_not_found', [$moduleKey])];
        }

        $mod = $all[$moduleKey];
        if (empty($mod['installed'])) {
            return ['success' => false, 'message' => lang('ModuleMng.manager.not_installed_err', [($mod['title'] ?? $moduleKey)])];
        }

        $folder            = (string) ($mod['folder'] ?? $mod['name'] ?? ucfirst($moduleKey));
        $title             = trim((string) ($input['moduleTitle'] ?? $mod['title'] ?? ''));
        $description       = trim((string) ($input['moduleDescription'] ?? $mod['description'] ?? ''));
        $icon              = ModuleManager::normalizeIconClass(trim((string) ($input['moduleIcon'] ?? $mod['icon'] ?? 'pi pi-box')) ?: 'pi pi-box');
        $color             = trim((string) ($input['moduleColor'] ?? $mod['color'] ?? 'brand')) ?: 'brand';
        $siteTitle         = trim((string) ($input['moduleSiteTitle'] ?? $mod['siteTitle'] ?? $title));
        $siteSlogan        = trim((string) ($input['moduleSiteSlogan'] ?? $mod['siteSlogan'] ?? ''));
        $expectedUpdatedAt = trim((string) ($input['expectedUpdatedAt'] ?? ''));

        if ($title === '') {
            return ['success' => false, 'message' => lang('ModuleMng.info_save_failed')];
        }

        try {
            $db = Database::connect();
            if (! $db->tableExists('systemmodules')) {
                return ['success' => false, 'message' => lang('ModuleMng.manager.table_missing', ['systemmodules'])];
            }

            if ($expectedUpdatedAt !== '') {
                $currentRow = $db->table('systemmodules')
                    ->select('updated_at')
                    ->groupStart()
                    ->where('module_key', $moduleKey)
                    ->orWhere('folder', $folder)
                    ->groupEnd()
                    ->get()
                    ->getRowArray();

                $currentUpdatedAt = trim((string) ($currentRow['updated_at'] ?? ''));
                if ($currentUpdatedAt !== '' && $currentUpdatedAt !== $expectedUpdatedAt) {
                    return [
                        'success'  => false,
                        'conflict' => true,
                        'message'  => lang('ModuleMng.stale_conflict_err'),
                    ];
                }
            }

            $db->transBegin();
            $db->table('systemmodules')
                ->groupStart()
                ->where('module_key', $moduleKey)
                ->orWhere('folder', $folder)
                ->groupEnd()
                ->update([
                    'title'       => $title,
                    'description' => $description,
                    'icon'        => $icon,
                    'color'       => $color,
                    'site_title'  => $siteTitle,
                    'site_slogan' => $siteSlogan,
                    'updated_at'  => date('Y-m-d H:i:s'),
                ]);

            // Sync updated moduleIcon to corresponding Sidebar Menu Header(s) in `shield_menu_items`
            if ($db->tableExists('shield_menu_items') && class_exists('\Modules\MenuMng\Models\MenuModel')) {
                $menuModel  = new \Modules\MenuMng\Models\MenuModel();
                $allRows    = $db->table('shield_menu_items')->get()->getResultArray();
                $byParent   = [];
                $headerRows = [];
                foreach ($allRows as $mRow) {
                    $pid = (int) ($mRow['parent_id'] ?? 0);
                    if ($pid > 0) {
                        $byParent[$pid][] = $mRow;
                    }
                    if ((int) ($mRow['is_header'] ?? 0) === 1 || $pid <= 0) {
                        $headerRows[] = $mRow;
                    }
                }
                foreach ($headerRows as $hRow) {
                    $meta = $menuModel->resolveHeaderModuleMeta($hRow, $byParent[(int) $hRow['id']] ?? []);
                    if (($meta['moduleKey'] ?? '') === $moduleKey) {
                        $db->table('shield_menu_items')->where('id', (int) $hRow['id'])->update(['icon' => $icon]);
                    }
                }
                \Modules\MenuMng\Models\MenuModel::clearCache();
            }

            if ($db->transStatus() === false) {
                $db->transRollback();

                return ['success' => false, 'message' => lang('ModuleMng.manager.status_update_err', [lang('ModuleMng.conn_error')])];
            }
            $db->transCommit();

            ModuleManager::clearCache();

            return [
                'success' => true,
                'message' => lang('ModuleMng.manager.info_updated_msg', [$title]),
            ];
        } catch (\Throwable $e) {
            return self::failWithRollback($db ?? null, 'updateModuleInfo', $moduleKey, $e, 'ModuleMng.manager.status_update_err');
        }
    }

    /**
     * Toggles a granular module feature flag (`landing`, `dashboard`, `profile`, `usermng`, `usermenu`, `settings`, `menu`).
     *
     * @param string    $moduleKey   Target module key
     * @param string    $feature     Feature key
     * @param bool|null $targetState Optional explicit boolean state
     *
     * @return array{success: bool, feature?: string, active?: bool, message: string}
     */
    public static function toggleModuleFeature(string $moduleKey, string $feature, ?bool $targetState = null): array
    {
        $moduleKey = strtolower(trim($moduleKey));
        $feature   = strtolower(trim($feature));
        $all       = ModuleManager::getAllDiscoveredModules();

        if (! isset($all[$moduleKey])) {
            return ['success' => false, 'message' => lang('ModuleMng.manager.module_not_found', [$moduleKey])];
        }

        $columnMap = [
            'landing'   => ['col' => 'is_landing_active',   'cap' => 'landing',         'label' => lang('ModuleMng.manager.feat_landing'),   'featKey' => 'landingActive'],
            'dashboard' => ['col' => 'is_dashboard_active', 'cap' => 'hasDashboardTab', 'label' => lang('ModuleMng.manager.feat_dashboard'), 'featKey' => 'dashboardActive'],
            'profile'   => ['col' => 'is_profile_active',   'cap' => 'hasProfileTab',   'label' => lang('ModuleMng.manager.feat_profile'),   'featKey' => 'profileActive'],
            'usermng'   => ['col' => 'is_usermng_active',   'cap' => 'hasUsermngTab',   'label' => lang('ModuleMng.manager.feat_usermng'),   'featKey' => 'usermngActive'],
            'usermenu'  => ['col' => 'is_usermenu_active',  'cap' => 'hasUsermenuTab',  'label' => lang('ModuleMng.manager.feat_usermenu'),  'featKey' => 'usermenuActive'],
            'settings'  => ['col' => 'is_settings_active',  'cap' => 'hasSettingsTab',  'label' => lang('ModuleMng.manager.feat_settings'),  'featKey' => 'settingsActive'],
            'menu'      => ['col' => 'is_menu_active',      'cap' => 'menus',           'label' => lang('ModuleMng.manager.feat_menu'),      'featKey' => 'menuActive'],
        ];

        if (! isset($columnMap[$feature])) {
            return ['success' => false, 'message' => lang('ModuleMng.manager.invalid_feature', [$feature])];
        }

        $mod = $all[$moduleKey];
        if (empty($mod['installed'])) {
            return ['success' => false, 'message' => lang('ModuleMng.manager.not_installed_err', [($mod['title'] ?? $moduleKey)])];
        }

        $colInfo = $columnMap[$feature];
        if (empty($mod[$colInfo['cap']])) {
            return [
                'success' => false,
                'message' => lang('ModuleMng.manager.feature_not_supported_err', [($mod['title'] ?? ucfirst($moduleKey)), $colInfo['label']]),
            ];
        }

        $colName = $colInfo['col'];
        $current = ! empty($mod['features'][$colInfo['featKey']]);
        $newVal  = $targetState !== null ? $targetState : ! $current;

        if (! empty($mod['isCore']) && $feature === 'menu' && $newVal === false) {
            return [
                'success' => false,
                'message' => lang('ModuleMng.manager.core_menu_locked_err', [($mod['title'] ?? ucfirst($moduleKey))]),
            ];
        }

        try {
            $db = Database::connect();
            if (! $db->tableExists('systemmodules')) {
                return ['success' => false, 'message' => lang('ModuleMng.manager.table_missing', ['systemmodules'])];
            }

            $db->table('systemmodules')
                ->where('module_key', $moduleKey)
                ->update([$colName => $newVal ? 1 : 0, 'updated_at' => date('Y-m-d H:i:s')]);

            // If menu feature is toggled, also update shield_menu_items visibility
            if ($feature === 'menu' && $db->tableExists('shield_menu_items') && ! empty($mod['routePrefixes'])) {
                $effectiveMenuState = (! empty($mod['enabled']) && $newVal) ? 1 : 0;
                self::syncMenuItemsVisibility($db, (array) $mod['routePrefixes'], $effectiveMenuState);
            }

            ModuleManager::clearCache();

            $stateText = $newVal ? lang('ModuleMng.manager.feat_enabled_text') : lang('ModuleMng.manager.feat_disabled_text');

            return [
                'success' => true,
                'feature' => $feature,
                'active'  => $newVal,
                'message' => lang('ModuleMng.manager.feat_changed_msg', [($mod['title'] ?? ucfirst($moduleKey)), $colInfo['label'], $stateText]),
            ];
        } catch (\Throwable $e) {
            return self::failWithRollback(null, "toggleModuleFeature/{$feature}", $moduleKey, $e, 'ModuleMng.manager.feat_update_err');
        }
    }

    /**
     * Applies an exact-or-slash-bounded `route_path` prefix match onto a query builder.
     * Prevents `/menu` from over-matching `/menumng` or `/menulangmng`.
     *
     * @param \CodeIgniter\Database\BaseBuilder $builder Active query builder
     * @param string                            $prefix  Raw or leading-slash route prefix
     *
     * @return bool False when prefix normalizes to root `'/'` or empty
     */
    public static function applyRoutePrefixFilter(\CodeIgniter\Database\BaseBuilder $builder, string $prefix): bool
    {
        $cleanPrefix = trim('/' . ltrim(trim($prefix), '/'), '/');
        if ($cleanPrefix === '') {
            return false;
        }
        $normalized = '/' . $cleanPrefix;
        $builder->groupStart()
            ->where('route_path', $normalized)
            ->orLike('route_path', $normalized . '/', 'after')
            ->groupEnd();

        return true;
    }

    /**
     * Updates active status across `shield_menu_items` rows matching any module route prefix.
     *
     * @param BaseConnection $db            Active database connection
     * @param list<string>   $routePrefixes Module route prefixes
     * @param int            $activeFlag    Target `is_active` flag (`0` or `1`)
     *
     * @return void
     */
    public static function syncMenuItemsVisibility(BaseConnection $db, array $routePrefixes, int $activeFlag): void
    {
        foreach ($routePrefixes as $prefix) {
            $builder = $db->table('shield_menu_items');
            if (self::applyRoutePrefixFilter($builder, (string) $prefix)) {
                $builder->update(['is_active' => $activeFlag]);
            }
        }
        if (class_exists(\Modules\MenuMng\Models\MenuModel::class)) {
            \Modules\MenuMng\Models\MenuModel::clearCache();
        }
    }

    /**
     * Rolls back an open transaction when present, logs the underlying exception, and returns a safe error envelope.
     *
     * @param BaseConnection|null $db        Active database connection or null
     * @param string              $context   Calling operation name
     * @param string              $moduleKey Target module key
     * @param \Throwable          $e         Caught throwable
     * @param string              $langKey   Error message language key
     *
     * @return array{success: false, message: string}
     */
    public static function failWithRollback(?BaseConnection $db, string $context, string $moduleKey, \Throwable $e, string $langKey): array
    {
        if ($db !== null && $db->connID) {
            $db->transRollback();
        }
        log_message('error', '[ModuleLifecycleLibrary] {ctx} failed ({mod}): {msg}', [
            'ctx' => $context, 'mod' => $moduleKey, 'msg' => $e->getMessage(),
        ]);

        return ['success' => false, 'message' => lang($langKey, [lang('ModuleMng.conn_error')])];
    }
}
