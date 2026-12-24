<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * Module Lifecycle & Setup Synchronization Library for ModuleManager.
 *
 * Handles:
 * - First-time module installation (`installModule`)
 * - Version upgrade synchronization (`updateModule`)
 * - Module identity & branding metadata updates (`updateModuleInfo`)
 * - Module enable/disable & feature flag toggles (`setModuleEnabled`, `toggleModuleFeature`)
 * - SQL schema, sidebar menu, and Shield RBAC synchronization (`syncModuleSetup`)
 */
final class ModuleLifecycleLibrary
{
    /**
     * Check whether all required modules (`requires` / `dependencies` in `Config/Module.php`)
     * for the given module are installed and enabled.
     *
     * @param string $moduleKey
     *
     * @return list<string> Missing or inactive dependency titles/keys
     */
    public static function checkMissingDependencies(string $moduleKey): array
    {
        return ModuleMetadataOpsLibrary::checkMissingDependencies($moduleKey);
    }

    /**
     * Find modules that depend on `$moduleKey` (`requires`).
     *
     * @param string $moduleKey
     * @param bool   $onlyActive When true, returns only currently active dependents (for disable checks);
     *                           when false, returns all installed dependents (for uninstall checks).
     *
     * @return list<string> Dependent module titles
     */
    public static function checkReverseDependents(string $moduleKey, bool $onlyActive = true): array
    {
        return ModuleMetadataOpsLibrary::checkReverseDependents($moduleKey, $onlyActive);
    }

    /**
     * Install a module for the first time (phpBB-style `Install` step):
     * 1. Validates required dependencies (`requires`)
     * 2. Runs official CI4 `Database/Migrations` + initial seeder (`seeder`)
     * 3. Syncs Sidebar Menu (`shield_menu_items`) and Shield RBAC (`setting('AuthGroups.matrix')`)
     * 4. Copies initial module metadata from `Config/Module.php` into `systemmodules` (`is_installed = 1`, `is_active = 1`).
     *
     * @param string $moduleKey
     *
     * @return array{success: bool, message: string}
     */
    public static function installModule(string $moduleKey): array
    {
        $moduleKey = strtolower(trim($moduleKey));
        $all       = ModuleManager::getAllDiscoveredModules();

        if (! isset($all[$moduleKey])) {
            return ['success' => false, 'message' => lang('ModuleMng.manager.module_not_found', [$moduleKey])];
        }

        $mod      = $all[$moduleKey];
        $modTitle = (string) ($mod['title'] ?? $mod['name'] ?? ucfirst($moduleKey));

        $missingDeps = self::checkMissingDependencies($moduleKey);
        if ($missingDeps !== []) {
            return [
                'success' => false,
                'message' => lang('ModuleMng.manager.missing_deps_err', [$modTitle, implode(', ', $missingDeps)]),
            ];
        }

        $defaults = (array) ($mod['manifestDefaults'] ?? []);
        $folder   = (string) ($mod['folder'] ?? $mod['name'] ?? ucfirst($moduleKey));
        $now      = date('Y-m-d H:i:s');

        try {
            $db = \Config\Database::connect();
            if (! $db->tableExists('systemmodules')) {
                return ['success' => false, 'message' => lang('ModuleMng.manager.table_missing', ['systemmodules'])];
            }

            // 1. Copy initial manifest metadata into `systemmodules` DB table first so module is marked installed & active
            $installVer = (string) ($defaults['installVersion'] ?? $defaults['version'] ?? $mod['fileVersion'] ?? '1.0.0');
            $fileVer    = (string) ($defaults['version'] ?? $mod['fileVersion'] ?? '1.0.0');
            $hasStagedUpdate = version_compare($fileVer, $installVer, '>');

            $rowPayload = [
                'folder'              => $folder,
                'module_key'          => $moduleKey,
                'title'               => (string) ($defaults['title'] ?? $mod['title'] ?? ucfirst($moduleKey)),
                'description'         => (string) ($defaults['description'] ?? $mod['description'] ?? ''),
                'icon'                => ModuleManager::normalizeIconClass((string) ($defaults['icon'] ?? $mod['icon'] ?? 'pi pi-box')),
                'color'               => (string) ($defaults['color'] ?? $mod['color'] ?? 'brand'),
                'site_title'          => (string) ($defaults['siteTitle'] ?? ($mod['landing']['siteTitle'] ?? $mod['title'] ?? ucfirst($moduleKey))),
                'site_slogan'         => (string) ($defaults['siteSlogan'] ?? ($mod['landing']['siteSlogan'] ?? '')),
                'version'             => $installVer,
                'is_core'             => ! empty($mod['isCore']) ? 1 : 0,
                'is_installed'        => 1,
                'is_active'           => 1,
                'is_landing_active'   => ! empty($mod['landing']) ? 1 : 0,
                'is_dashboard_active' => ! empty($mod['hasDashboardTab']) ? 1 : 0,
                'is_profile_active'   => ! empty($mod['hasProfileTab']) ? 1 : 0,
                'is_usermng_active'   => ! empty($mod['hasUsermngTab']) ? 1 : 0,
                'is_usermenu_active'  => ! empty($mod['hasUsermenuTab']) ? 1 : 0,
                'is_settings_active'  => ! empty($mod['hasSettingsTab']) ? 1 : 0,
                'is_menu_active'      => ! empty($mod['menus']) ? 1 : 0,
                'updated_at'          => $now,
            ];

            $db->transBegin();
            $existing = $db->table('systemmodules')
                ->groupStart()
                ->where('module_key', $moduleKey)
                ->orWhere('folder', $folder)
                ->groupEnd()
                ->get()
                ->getRowArray();
            $wasInstalled = ! empty($existing) && (int) ($existing['is_installed'] ?? 0) === 1;

            if ($existing) {
                $db->table('systemmodules')
                    ->where('id', $existing['id'])
                    ->update($rowPayload);
            } else {
                $rowPayload['created_at'] = $now;
                $db->table('systemmodules')->insert($rowPayload);
            }

            if ($db->transStatus() === false) {
                $db->transRollback();

                return ['success' => false, 'message' => lang('ModuleMng.manager.install_err', [lang('ModuleMng.conn_error')])];
            }
            $db->transCommit();

            ModuleManager::clearCache();

            // 2. Execute migrations on fresh install; rollback systemmodules registration if fresh install fails
            $syncRes = ModuleSyncSetupLibrary::syncModuleSetup($moduleKey, 'all', true);
            if (empty($syncRes['success'])) {
                if (! $wasInstalled) {
                    if ($existing) {
                        $db->table('systemmodules')->where('id', $existing['id'])->update([
                            'is_installed' => (int) ($existing['is_installed'] ?? 0),
                            'is_active'    => (int) ($existing['is_active'] ?? 0),
                            'updated_at'   => date('Y-m-d H:i:s'),
                        ]);
                    } else {
                        $db->table('systemmodules')->where('module_key', $moduleKey)->delete();
                    }
                    ModuleManager::clearCache();
                }

                return $syncRes;
            }
            if ($hasStagedUpdate && $db->tableExists('migrations')) {
                $db->table('migrations')->where('namespace', 'Modules\\' . $folder)->like('class', 'Update', 'both')->delete();
            }

            // Ensure sidebar menu items for this module are active
            if ($db->tableExists('shield_menu_items') && ! empty($mod['routePrefixes'])) {
                $db->transBegin();
                self::syncMenuItemsVisibility($db, (array) $mod['routePrefixes'], 1);
                if ($db->transStatus() === false) {
                    $db->transRollback();

                    return ['success' => false, 'message' => lang('ModuleMng.manager.install_err', [lang('ModuleMng.conn_error')])];
                }
                $db->transCommit();
            }

            ModuleManager::clearCache();

            return [
                'success' => true,
                'message' => lang('ModuleMng.manager.install_success_msg', [$rowPayload['title'], $rowPayload['version']]),
            ];
        } catch (\Throwable $e) {
            return self::failWithRollback($db ?? null, 'installModule', $moduleKey, $e, 'ModuleMng.manager.install_err');
        }
    }

    /**
     * Update an already-installed module when `Config/Module.php` has a newer version (phpBB-style `Update` step):
     * - Preserves customized module metadata (`title`, `description`, `icon`, `color`, etc.) in `systemmodules`
     * - Runs schema, menu, and RBAC synchronization
     * - Updates `version` in `systemmodules` to match `fileVersion`.
     *
     * @param string $moduleKey
     *
     * @return array{success: bool, message: string}
     */
    public static function updateModule(string $moduleKey): array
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

        $oldVersion = (string) ($mod['installedVersion'] ?? $mod['version'] ?? '1.0.0');
        $newVersion = (string) ($mod['fileVersion'] ?? $oldVersion);
        $folder     = (string) ($mod['folder'] ?? $mod['name'] ?? ucfirst($moduleKey));

        try {
            $syncRes = ModuleSyncSetupLibrary::syncModuleSetup($moduleKey, 'all');
            if (empty($syncRes['success'])) {
                return $syncRes;
            }

            $db = \Config\Database::connect();
            if ($db->tableExists('systemmodules')) {
                $existingRow = $db->table('systemmodules')
                    ->groupStart()
                    ->where('module_key', $moduleKey)
                    ->orWhere('folder', $folder)
                    ->groupEnd()
                    ->get()
                    ->getRowArray();

                $updatePayload = [
                    'version'    => $newVersion,
                    'updated_at' => date('Y-m-d H:i:s'),
                ];

                // Automatically activate any newly added AddTabs / Landing / Menus introduced in the new version
                $autoActivateMap = [
                    'landing'         => 'is_landing_active',
                    'hasDashboardTab' => 'is_dashboard_active',
                    'hasProfileTab'   => 'is_profile_active',
                    'hasUsermngTab'   => 'is_usermng_active',
                    'hasUsermenuTab'  => 'is_usermenu_active',
                    'hasSettingsTab'  => 'is_settings_active',
                    'menus'           => 'is_menu_active',
                ];
                foreach ($autoActivateMap as $modProp => $colName) {
                    if (! empty($mod[$modProp]) && (int) ($existingRow[$colName] ?? 0) === 0) {
                        $updatePayload[$colName] = 1;
                    }
                }

                $db->table('systemmodules')
                    ->groupStart()
                    ->where('module_key', $moduleKey)
                    ->orWhere('folder', $folder)
                    ->groupEnd()
                    ->update($updatePayload);
            }

            ModuleManager::clearCache();

            return [
                'success' => true,
                'message' => lang('ModuleMng.manager.update_version_msg', [($mod['title'] ?? ucfirst($moduleKey)), $oldVersion, $newVersion]),
            ];
        } catch (\Throwable $e) {
            return self::failWithRollback(null, 'updateModule', $moduleKey, $e, 'ModuleMng.manager.update_err');
        }
    }

    /**
     * Update module metadata (`title`, `description`, `icon`, `color`, `site_title`, `site_slogan`)
     * directly in the `systemmodules` SQL table without modifying PHP files on disk.
     *
     * @param string               $moduleKey
     * @param array<string, mixed> $input
     *
     * @return array{success: bool, message: string}
     */
    public static function updateModuleInfo(string $moduleKey, array $input): array
    {
        return ModuleMetadataOpsLibrary::updateModuleInfo($moduleKey, $input);
    }

    /**
     * Enable or disable an installed non-core module in `systemmodules` without deleting its folder or database tables.
     *
     * @param string $moduleKey
     * @param bool   $enabled
     *
     * @return array{success: bool, enabled?: bool, message: string}
     */
    public static function setModuleEnabled(string $moduleKey, bool $enabled): array
    {
        $moduleKey = strtolower(trim($moduleKey));
        $all       = ModuleManager::getAllDiscoveredModules();

        if (! isset($all[$moduleKey])) {
            return ['success' => false, 'message' => lang('ModuleMng.manager.module_not_found', [$moduleKey])];
        }

        $mod = $all[$moduleKey];
        if (! empty($mod['isCore']) && ! $enabled) {
            return [
                'success' => false,
                'enabled' => true,
                'message' => lang('ModuleMng.manager.core_cannot_disable', [($mod['title'] ?? $mod['name'])]),
            ];
        }

        if (empty($mod['installed'])) {
            return [
                'success' => false,
                'enabled' => false,
                'message' => lang('ModuleMng.manager.not_installed_err', [($mod['title'] ?? $mod['name'])]),
            ];
        }

        $modTitle = (string) ($mod['title'] ?? $mod['name'] ?? ucfirst($moduleKey));

        if ($enabled) {
            $missingDeps = self::checkMissingDependencies($moduleKey);
            if ($missingDeps !== []) {
                return [
                    'success' => false,
                    'enabled' => false,
                    'message' => lang('ModuleMng.manager.missing_deps_err', [$modTitle, implode(', ', $missingDeps)]),
                ];
            }
        } else {
            $dependents = self::checkReverseDependents($moduleKey, true);
            if ($dependents !== []) {
                return [
                    'success' => false,
                    'enabled' => true,
                    'message' => lang('ModuleMng.manager.reverse_deps_disable_err', [$modTitle, implode(', ', $dependents)]),
                ];
            }
        }

        try {
            $db = \Config\Database::connect();
            $db->transBegin();
            if ($db->tableExists('systemmodules')) {
                $db->table('systemmodules')
                    ->groupStart()
                    ->where('module_key', $moduleKey)
                    ->orWhere('folder', (string) ($mod['folder'] ?? $mod['name'] ?? ''))
                    ->groupEnd()
                    ->update(['is_active' => $enabled ? 1 : 0, 'updated_at' => date('Y-m-d H:i:s')]);
            }

            // Also toggle module's sidebar menu items active state respecting menuActive feature flag
            if ($db->tableExists('shield_menu_items') && ! empty($mod['routePrefixes'])) {
                $effectiveMenuState = ($enabled && ! empty($mod['features']['menuActive'])) ? 1 : 0;
                self::syncMenuItemsVisibility($db, (array) $mod['routePrefixes'], $effectiveMenuState);
            }

            if ($db->transStatus() === false) {
                $db->transRollback();

                return ['success' => false, 'message' => lang('ModuleMng.manager.status_update_err', [lang('ModuleMng.conn_error')])];
            }
            $db->transCommit();

            ModuleManager::clearCache();

            $statusText = $enabled
                ? lang('ModuleMng.manager.status_enabled_text')
                : lang('ModuleMng.manager.status_disabled_text');

            return [
                'success' => true,
                'enabled' => $enabled,
                'message' => lang('ModuleMng.manager.status_changed_msg', [($mod['title'] ?? ucfirst($moduleKey)), $statusText]),
            ];
        } catch (\Throwable $e) {
            return self::failWithRollback($db ?? null, 'setModuleEnabled', $moduleKey, $e, 'ModuleMng.manager.status_update_err');
        }
    }

    /**
     * Uninstall a non-core module (`Uninstall` step):
     * 1. Rejects core modules, un-installed modules, active modules, or modules required by another installed module
     * 2. Removes this module's sidebar menu entries (`shield_menu_items`)
     * 3. Removes saved `AuthGroups.matrix` overrides, direct permissions, and module settings
     * 4. Deletes the module row from `systemmodules` (and rolls back only that module's migrations when `$purgeData` is true).
     *
     * @param string $moduleKey
     * @param bool   $purgeData When true, rolls back only the target module namespace migrations after commit
     *
     * @return array{success: bool, message: string}
     */
    public static function uninstallModule(string $moduleKey, bool $purgeData = false): array
    {
        $moduleKey = strtolower(trim($moduleKey));
        $all       = ModuleManager::getAllDiscoveredModules();

        if (! isset($all[$moduleKey])) {
            return ['success' => false, 'message' => lang('ModuleMng.manager.module_not_found', [$moduleKey])];
        }

        $mod      = $all[$moduleKey];
        $modTitle = (string) ($mod['title'] ?? $mod['name'] ?? ucfirst($moduleKey));
        $folder   = (string) ($mod['folder'] ?? $mod['name'] ?? ucfirst($moduleKey));

        if (! empty($mod['isCore'])) {
            return [
                'success' => false,
                'message' => lang('ModuleMng.manager.core_cannot_uninstall', [$modTitle]),
            ];
        }

        if (empty($mod['installed'])) {
            return [
                'success' => false,
                'message' => lang('ModuleMng.manager.not_installed_err', [$modTitle]),
            ];
        }

        if (! empty($mod['enabled'])) {
            return [
                'success' => false,
                'message' => lang('ModuleMng.manager.must_disable_before_uninstall', [$modTitle]),
            ];
        }

        $dependents = self::checkReverseDependents($moduleKey, false);
        if ($dependents !== []) {
            return [
                'success' => false,
                'message' => lang('ModuleMng.manager.reverse_deps_uninstall_err', [$modTitle, implode(', ', $dependents)]),
            ];
        }

        try {
            $db = \Config\Database::connect();
            if ($purgeData) {
                $purgeRes = self::rollbackModuleMigrations($db, $folder);
                if (! $purgeRes['ok']) {
                    return [
                        'success' => false,
                        'message' => lang('ModuleMng.manager.uninstall_purge_err', [$modTitle]),
                    ];
                }
            }

            $db->transBegin();

            // 1. Remove sidebar menu items belonging to this module
            if ($db->tableExists('shield_menu_items')) {
                $menuPaths = [];
                foreach ((array) ($mod['menus'] ?? []) as $mGroup) {
                    foreach ((array) ($mGroup['items'] ?? []) as $mItem) {
                        $p = trim((string) ($mItem['path'] ?? ''));
                        if ($p !== '') {
                            $menuPaths[] = '/' . ltrim($p, '/');
                        }
                    }
                }
                if (! empty($menuPaths)) {
                    $db->table('shield_menu_items')
                        ->where('is_header', 0)
                        ->whereIn('route_path', array_values(array_unique($menuPaths)))
                        ->delete();
                }
                foreach ((array) ($mod['routePrefixes'] ?? []) as $prefix) {
                    $builder = $db->table('shield_menu_items')->where('is_header', 0);
                    if (ModuleMetadataOpsLibrary::applyRoutePrefixFilter($builder, (string) $prefix)) {
                        $builder->delete();
                    }
                }

                // Clean up unused module group headers (never prune core headers or direct-link headers with a route_path)
                $coreHeaders = array_values(array_filter(array_unique([
                    'Ana Sayfa', 'Ana sayfa', 'Kullanıcı Yönetimi', 'Ayarlar', 'Sistem Yönetimi',
                    'Home', 'User Management', 'Settings', 'System Management',
                    'Startseite', 'Benutzerverwaltung', 'Einstellungen', 'Systemverwaltung',
                    (string) lang('MenuMng.seed.header_home'),
                    (string) lang('MenuMng.seed.header_usermng'),
                    (string) lang('MenuMng.seed.header_settings'),
                ]), static fn (string $v): bool => $v !== '' && ! str_starts_with($v, 'MenuMng.')));
                $headers = $db->table('shield_menu_items')->where('is_header', 1)->get()->getResultArray();
                foreach ($headers as $h) {
                    if (trim((string) ($h['route_path'] ?? '')) !== '') {
                        continue;
                    }
                    $hTitle = (string) ($h['title'] ?? '');
                    if (in_array($hTitle, $coreHeaders, true)) {
                        continue;
                    }
                    $hId      = (int) ($h['id'] ?? 0);
                    $childCnt = (int) $db->table('shield_menu_items')->where('parent_id', $hId)->countAllResults();
                    if ($childCnt === 0 && $hId > 0) {
                        $db->table('shield_menu_items')->where('id', $hId)->delete();
                    }
                }

                if (class_exists(\Modules\MenuMng\Models\MenuModel::class)) {
                    \Modules\MenuMng\Models\MenuModel::clearCache();
                }
            }

            // 2. Remove this module's permission overrides from saved `setting('AuthGroups.matrix')` if present
            $authDef  = is_array($mod['auth'] ?? null) ? $mod['auth'] : [];
            $modPerms = array_keys(is_array($authDef['permissions'] ?? null) ? $authDef['permissions'] : []);
            $permKeysAndWildcards = [];
            if (! empty($modPerms)) {
                $exclusiveWildcards   = ModuleSyncSetupLibrary::resolveExclusiveModuleWildcards($moduleKey, $modPerms);
                $permKeysAndWildcards = array_values(array_unique(array_merge($modPerms, $exclusiveWildcards)));
            }
            ModuleSyncSetupLibrary::purgeUninstalledModuleArtifacts($db, $moduleKey, $folder, $mod, $modPerms);

            // 3. Delete module record from `systemmodules` so it returns to Uninstalled state
            if ($db->tableExists('systemmodules')) {
                $db->table('systemmodules')
                    ->groupStart()
                    ->where('module_key', $moduleKey)
                    ->orWhere('folder', $folder)
                    ->groupEnd()
                    ->delete();
            }

            // 4. If module defines a staged update (installVersion < version), reset sample update migration record so Install -> Update can be re-tested cleanly
            $defaults   = (array) ($mod['manifestDefaults'] ?? []);
            $installVer = (string) ($defaults['installVersion'] ?? $defaults['version'] ?? '1.0.0');
            $fileVer    = (string) ($defaults['version'] ?? $mod['fileVersion'] ?? '1.0.0');
            if (version_compare($fileVer, $installVer, '>') && $db->tableExists('migrations')) {
                $db->table('migrations')
                    ->where('namespace', 'Modules\\' . $folder)
                    ->like('class', 'Update', 'both')
                    ->delete();
            }

            if ($db->transStatus() === false) {
                $db->transRollback();

                return ['success' => false, 'message' => lang('ModuleMng.manager.uninstall_err', [lang('ModuleMng.conn_error')])];
            }
            $db->transCommit();

            if ($permKeysAndWildcards !== []) {
                $settingsTable     = (string) (config('Settings')->database['table'] ?? 'settings');
                $hasMatrixOverride = $db->tableExists($settingsTable)
                    && $db->table($settingsTable)
                        ->where('class', \Config\AuthGroups::class)
                        ->where('key', 'matrix')
                        ->countAllResults() > 0;
                if ($hasMatrixOverride) {
                    ModuleSyncSetupLibrary::withAuthMatrixLock($db, static function () use ($permKeysAndWildcards): void {
                        $savedMatrix = setting('AuthGroups.matrix');
                        if (is_array($savedMatrix)) {
                            foreach ($savedMatrix as $gName => $perms) {
                                $savedMatrix[$gName] = array_values(array_filter(
                                    (array) $perms,
                                    static fn ($p): bool => ! in_array((string) $p, $permKeysAndWildcards, true)
                                ));
                            }
                            service('settings')->set('AuthGroups.matrix', $savedMatrix);
                        }
                    });
                }
            }

            ModuleManager::clearCache();

            return [
                'success' => true,
                'message' => lang($purgeData ? 'ModuleMng.manager.uninstall_purge_msg' : 'ModuleMng.manager.uninstall_success_msg', [$modTitle]),
            ];
        } catch (\Throwable $e) {
            return self::failWithRollback($db ?? null, 'uninstallModule', $moduleKey, $e, 'ModuleMng.manager.uninstall_err');
        }
    }

    /**
     * Rolls back executed database migrations strictly belonging to `Modules\{Folder}` in reverse order.
     * Avoids `MigrationRunner::regress(0)` which resets `$this->namespace = null` and regresses the entire DB.
     *
     * @param \CodeIgniter\Database\BaseConnection $db     Active database connection
     * @param string                               $folder PascalCase module folder name
     *
     * @return array{ok: bool, error: string}
     */
    private static function rollbackModuleMigrations(\CodeIgniter\Database\BaseConnection $db, string $folder): array
    {
        $namespace = 'Modules\\' . $folder;
        try {
            $runner = \Config\Services::migrations();
            $runner->setNamespace($namespace);

            $discovered = $runner->findMigrations();
            $dbGroup    = (string) (config(\Config\Database::class)->defaultGroup ?? 'default');
            $history    = $runner->getHistory($dbGroup);
            if ($history === []) {
                $db->listTables(false);

                return ['ok' => true, 'error' => ''];
            }

            foreach (array_reverse($history) as $historyRow) {
                if (($historyRow->namespace ?? '') !== $namespace) {
                    continue;
                }

                $uid = $runner->getObjectUid($historyRow);
                if (isset($discovered[$uid]) && is_file((string) $discovered[$uid]->path)) {
                    $runner->setNamespace($namespace);
                    $runner->force((string) $discovered[$uid]->path, $namespace, $dbGroup);
                } elseif (isset($historyRow->id) && $db->tableExists('migrations')) {
                    $db->table('migrations')
                        ->where('id', (int) $historyRow->id)
                        ->where('namespace', $namespace)
                        ->delete();
                }
            }

            $db->listTables(false);

            return ['ok' => true, 'error' => ''];
        } catch (\Throwable $e) {
            log_message('error', '[ModuleLifecycleLibrary] Purge rollback failed ({ns}): {msg}', [
                'ns'  => $namespace,
                'msg' => $e->getMessage(),
            ]);

            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Toggle a specific sub-feature (`landing`, `profile`, `settings`, `menu`) of a module in `systemmodules`.
     *
     * @param string    $moduleKey
     * @param string    $feature
     * @param bool|null $targetState
     *
     * @return array{success: bool, feature?: string, active?: bool, message: string}
     */
    public static function toggleModuleFeature(string $moduleKey, string $feature, ?bool $targetState = null): array
    {
        return ModuleMetadataOpsLibrary::toggleModuleFeature($moduleKey, $feature, $targetState);
    }

    /**
     * Updates active status across `shield_menu_items` rows matching any module route prefix.
     *
     * @param \CodeIgniter\Database\BaseConnection $db            Active database connection
     * @param list<string>                         $routePrefixes Module route prefixes
     * @param int                                  $activeFlag    Target `is_active` flag (`0` or `1`)
     *
     * @return void
     */
    private static function syncMenuItemsVisibility(\CodeIgniter\Database\BaseConnection $db, array $routePrefixes, int $activeFlag): void
    {
        ModuleMetadataOpsLibrary::syncMenuItemsVisibility($db, $routePrefixes, $activeFlag);
    }

    /**
     * Rolls back an open transaction when present, logs the underlying exception, and returns a safe error envelope.
     *
     * @param \CodeIgniter\Database\BaseConnection|null $db        Active database connection or null
     * @param string                                    $context   Calling operation name
     * @param string                                    $moduleKey Target module key
     * @param \Throwable                                $e         Caught throwable
     * @param string                                    $langKey   Error message language key
     *
     * @return array{success: false, message: string}
     */
    private static function failWithRollback(?\CodeIgniter\Database\BaseConnection $db, string $context, string $moduleKey, \Throwable $e, string $langKey): array
    {
        return ModuleMetadataOpsLibrary::failWithRollback($db, $context, $moduleKey, $e, $langKey);
    }
}
