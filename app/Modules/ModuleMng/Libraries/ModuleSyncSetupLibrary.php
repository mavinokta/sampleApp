<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * Module Setup & Synchronization Library (`syncModuleSetup`) for ModuleManager.
 *
 * Handles official CI4 Migrations (`Database/Migrations`), Seeders (`Database/Seeds`),
 * Sidebar Menu (`shield_menu_items`), and Shield RBAC (`setting('AuthGroups.matrix')`) synchronization.
 */
final class ModuleSyncSetupLibrary
{
    /**
     * Resolves wildcard permission patterns (`<prefix>.*`) that belong exclusively to `$moduleKey`.
     * Protects stock `Config\AuthGroups` permissions (`admin.*`, `users.*`, `beta.*`) and sibling
     * module permissions sharing the same scope prefix from being stripped during sync or uninstall.
     *
     * @param string       $moduleKey Lowercase module key being synced or uninstalled
     * @param list<string> $modPerms  Concrete permission keys declared by `$moduleKey`
     *
     * @return list<string> Exclusive `<prefix>.*` wildcard patterns owned solely by `$moduleKey`
     */
    public static function resolveExclusiveModuleWildcards(string $moduleKey, array $modPerms): array
    {
        if ($modPerms === []) {
            return [];
        }

        $targetKey    = strtolower(trim($moduleKey));
        $externalKeys = [];

        try {
            $stockDefaults = (new \ReflectionClass(\Config\AuthGroups::class))->getDefaultProperties();
            foreach (array_keys((array) ($stockDefaults['permissions'] ?? [])) as $stockPerm) {
                $externalKeys[] = (string) $stockPerm;
            }
        } catch (\Throwable $e) {
            $externalKeys = ['admin.access', 'users.create', 'beta.access'];
        }

        foreach (ModuleManager::getAllDiscoveredModules() as $otherKey => $otherMod) {
            if (strtolower((string) $otherKey) === $targetKey) {
                continue;
            }
            $otherPerms = is_array($otherMod['auth']['permissions'] ?? null) ? array_keys($otherMod['auth']['permissions']) : [];
            foreach ($otherPerms as $op) {
                $externalKeys[] = (string) $op;
            }
        }

        $externalPrefixes = [];
        foreach ($externalKeys as $extPerm) {
            $prefix = explode('.', $extPerm, 2)[0];
            if ($prefix !== '') {
                $externalPrefixes[$prefix] = true;
            }
        }

        $exclusiveWildcards = [];
        foreach ($modPerms as $pk) {
            $prefix = explode('.', (string) $pk, 2)[0];
            if ($prefix !== '' && ! isset($externalPrefixes[$prefix])) {
                $exclusiveWildcards[] = $prefix . '.*';
            }
        }

        return array_values(array_unique($exclusiveWildcards));
    }

    /**
     * Executes an `AuthGroups.matrix` read-modify-write callback under a MySQL advisory lock
     * while resetting the `settings` singleton so `DatabaseHandler` re-hydrates the latest DB row.
     *
     * @param \CodeIgniter\Database\BaseConnection $db       Active database connection
     * @param callable                             $callback Critical-section mutation callback
     *
     * @return mixed Callback return value
     */
    public static function withAuthMatrixLock(\CodeIgniter\Database\BaseConnection $db, callable $callback): mixed
    {
        $lockName   = 'ci4shield_auth_matrix';
        $isMySql    = stripos((string) ($db->DBDriver ?? ''), 'mysql') !== false;
        $lockHeld   = false;

        if ($isMySql) {
            try {
                $row      = $db->query('SELECT GET_LOCK(?, 5) AS acquired', [$lockName])->getRowArray();
                $lockHeld = (int) ($row['acquired'] ?? 0) === 1;
            } catch (\Throwable $e) {
                $lockHeld = false;
            }
        }

        try {
            if (class_exists(\Config\Services::class)) {
                \Config\Services::resetSingle('settings');
            }

            return $callback();
        } finally {
            if ($lockHeld) {
                try {
                    $db->query('SELECT RELEASE_LOCK(?)', [$lockName]);
                } catch (\Throwable $e) {
                    // Best-effort advisory lock release
                }
            }
        }
    }

    /**
     * Executes deferred core module seeders discovered during initial state hydration.
     *
     * @param list<string> $seederClasses FQCN list of Seeder classes
     *
     * @return void
     */
    public static function runPendingSeeders(array $seederClasses): void
    {
        foreach ($seederClasses as $seederClass) {
            if (is_string($seederClass) && $seederClass !== '' && class_exists($seederClass)) {
                try {
                    \Config\Database::seeder()->call($seederClass);
                } catch (\Throwable $e) {
                    log_message('error', '[ModuleManager] Core seeder failed (' . $seederClass . '): ' . $e->getMessage());
                }
            }
        }
    }

    /**
     * Synchronize or reset a module's SQL tables (`sql`), sidebar menu items (`menu`),
     * or RBAC permissions (`rbac`).
     *
     * @param string $moduleKey
     * @param string $scope         'all' | 'sql' | 'menu' | 'rbac'
     * @param bool   $runMigrations
     *
     * @return array{success: bool, message: string}
     */
    public static function syncModuleSetup(string $moduleKey, string $scope = 'all', bool $runMigrations = true): array
    {
        $moduleKey = strtolower(trim($moduleKey));
        $scope     = strtolower(trim($scope)) ?: 'all';
        $modules   = ModuleManager::getAllDiscoveredModules();

        if (! isset($modules[$moduleKey])) {
            return ['success' => false, 'message' => lang('ModuleMng.manager.module_not_found', [$moduleKey])];
        }

        $mod      = $modules[$moduleKey];
        $modTitle = (string) ($mod['title'] ?? ucfirst($moduleKey));
        $db       = \Config\Database::connect();

        try {
            // 1. SQL Tables & Seeds Reset / Sync
            $createdCnt = 0;
            if ($scope === 'all' || $scope === 'sql') {
                // Run official CodeIgniter 4 Migrations (`app/Modules/{Folder}/Database/Migrations`)
                $migrationsDir  = ($mod['dir'] ?? '') . DIRECTORY_SEPARATOR . 'Database' . DIRECTORY_SEPARATOR . 'Migrations';
                $migrationFiles = is_dir($migrationsDir) ? (glob($migrationsDir . DIRECTORY_SEPARATOR . '*.php') ?: []) : [];

                if ($runMigrations && $migrationFiles !== []) {
                    try {
                        $folderName = (string) ($mod['folder'] ?? $mod['name'] ?? ucfirst($moduleKey));
                        $migrations = \Config\Services::migrations();
                        $migrations->setNamespace('Modules\\' . $folderName);
                        $migrations->latest();
                        $db->listTables(false);
                        $createdCnt = count($migrationFiles);
                    } catch (\Throwable $migErr) {
                        log_message('error', '[ModuleManager] Migration execution failed for ' . $moduleKey . ': ' . $migErr->getMessage());

                        return [
                            'success' => false,
                            'message' => lang('ModuleMng.manager.sync_err', [lang('ModuleMng.conn_error')]),
                        ];
                    }
                }

                // Run module-declared initial seeders (`seeder` / `seeders` in `Config/Module.php`)
                $seederClasses = (array) ($mod['seeders'] ?? (! empty($mod['seeder']) ? [$mod['seeder']] : []));
                foreach ($seederClasses as $seederClass) {
                    if (is_string($seederClass) && $seederClass !== '' && class_exists($seederClass)) {
                        try {
                            $seeder = \Config\Database::seeder();
                            $seeder->call($seederClass);
                        } catch (\Throwable $e) {
                            log_message('warning', '[ModuleSyncSetupLibrary] Seeder failed ({seeder}): {msg}', [
                                'seeder' => $seederClass,
                                'msg'    => $e->getMessage(),
                            ]);
                        }
                    }
                }

                /**
                 * Official CI4 Event Point (`module.sql_synced` — `extending/events.html`):
                 * ------------------------------------------------------------------------
                 * Instead of hardcoding optional module class names (such as `FaqMng`) inside
                 * core `ModuleMng`, an official CI4 Event is triggered here.
                 * Listening modules subscribe via `Events::on('module.sql_synced', ...)` in their
                 * own `app/Modules/{ModuleName}/Config/Events.php` to seed initial data (e.g.
                 * general FAQ entries) for the newly synchronized module.
                 */
                \CodeIgniter\Events\Events::trigger('module.sql_synced', $moduleKey, $mod);

                if ($scope === 'sql') {
                    ModuleManager::clearCache();

                    return [
                        'success' => true,
                        'message' => lang('ModuleMng.manager.sync_sql_msg', [$modTitle]),
                    ];
                }
            }

            // 2. Sidebar Menu Reset / Sync
            $menuSynced = 0;
            if ($scope === 'all' || $scope === 'menu') {
                if (! empty($mod['installed']) && ! empty($mod['menus']) && is_array($mod['menus']) && $db->tableExists('shield_menu_items')) {
                    // Clean up deprecated/removed menu items under this module's routePrefixes that are no longer in Config/Module.php
                    $declaredPaths = [];
                    foreach ($mod['menus'] as $mGroup) {
                        foreach ((array) ($mGroup['items'] ?? []) as $mItem) {
                            $p = trim((string) ($mItem['path'] ?? ''));
                            if ($p !== '') {
                                $declaredPaths[] = '/' . ltrim($p, '/');
                            }
                        }
                    }
                    if (! empty($declaredPaths) && ! empty($mod['routePrefixes'])) {
                        foreach ((array) $mod['routePrefixes'] as $prefix) {
                            $builder = $db->table('shield_menu_items')->where('is_header', 0);
                            if (ModuleMetadataOpsLibrary::applyRoutePrefixFilter($builder, (string) $prefix)) {
                                $builder->whereNotIn('route_path', $declaredPaths)->delete();
                            }
                        }
                    }

                    $menuModel  = new \Modules\MenuMng\Models\MenuModel();
                    $menuSynced = $menuModel->syncModuleMenuGroups($mod['menus'], true);

                    // If module is currently passive, keep its menu items inactive until enabled
                    if (empty($mod['enabled']) && ! empty($mod['routePrefixes'])) {
                        foreach ((array) $mod['routePrefixes'] as $prefix) {
                            $builder = $db->table('shield_menu_items');
                            if (ModuleMetadataOpsLibrary::applyRoutePrefixFilter($builder, (string) $prefix)) {
                                $builder->update(['is_active' => 0]);
                            }
                        }
                        if (class_exists(\Modules\MenuMng\Models\MenuModel::class)) {
                            \Modules\MenuMng\Models\MenuModel::clearCache();
                        }
                    }
                } elseif (empty($mod['installed']) && $db->tableExists('shield_menu_items') && ! empty($mod['routePrefixes'])) {
                    foreach ((array) $mod['routePrefixes'] as $prefix) {
                        $builder = $db->table('shield_menu_items')->where('is_header', 0);
                        if (ModuleMetadataOpsLibrary::applyRoutePrefixFilter($builder, (string) $prefix)) {
                            $builder->delete();
                        }
                    }
                    \Modules\MenuMng\Models\MenuModel::clearCache();
                }

                if (! empty($mod['installed']) && $db->tableExists('systemmodules')) {
                    $db->table('systemmodules')
                        ->groupStart()
                        ->where('module_key', $moduleKey)
                        ->orWhere('folder', (string) ($mod['folder'] ?? $mod['name'] ?? ''))
                        ->groupEnd()
                        ->update([
                            'is_menu_active' => ! empty($mod['menus']) ? 1 : 0,
                            'updated_at'     => date('Y-m-d H:i:s'),
                        ]);
                }

                if ($scope === 'menu') {
                    ModuleManager::clearCache();

                    return [
                        'success' => true,
                        'message' => lang('ModuleMng.manager.sync_menu_msg', [$modTitle, $menuSynced]),
                    ];
                }
            }

            // 3. RBAC Matrix Sync via Official Shield `setting('AuthGroups.matrix')`
            $rbacCount = 0;
            if ($scope === 'all' || $scope === 'rbac') {
                $authDef   = is_array($mod['auth'] ?? null) ? $mod['auth'] : [];
                $modPerms  = is_array($authDef['permissions'] ?? null) ? $authDef['permissions'] : [];
                $modMatrix = is_array($authDef['matrix'] ?? null) ? $authDef['matrix'] : [];
                $rbacCount = count($modPerms);

                $settingsTable = (string) (config('Settings')->database['table'] ?? 'settings');
                $hasMatrixOverride = $db->tableExists($settingsTable)
                    && $db->table($settingsTable)
                        ->where('class', \Config\AuthGroups::class)
                        ->where('key', 'matrix')
                        ->countAllResults() > 0;

                if ($hasMatrixOverride && ! empty($modMatrix)) {
                    $modPermKeys         = array_map('strval', array_keys($modPerms));
                    $exclusiveWildcards  = self::resolveExclusiveModuleWildcards($moduleKey, $modPermKeys);
                    $modKeysAndWildcards = array_values(array_unique(array_merge($modPermKeys, $exclusiveWildcards)));

                    self::withAuthMatrixLock($db, static function () use ($modKeysAndWildcards, $modMatrix, $modPermKeys): void {
                        $currentMatrix = setting('AuthGroups.matrix');
                        if (! is_array($currentMatrix)) {
                            $currentMatrix = (array) (config('AuthGroups')->matrix ?? []);
                        }

                        // Remove previous permissions of this module before applying factory matrix defaults
                        foreach ($currentMatrix as $gName => $perms) {
                            $currentMatrix[$gName] = array_values(array_filter(
                                (array) $perms,
                                static fn ($p): bool => ! in_array((string) $p, $modKeysAndWildcards, true)
                            ));
                        }

                        foreach ($modMatrix as $gName => $permsList) {
                            $gNameStr = (string) $gName;
                            if (! isset($currentMatrix[$gNameStr])) {
                                $currentMatrix[$gNameStr] = [];
                            }
                            foreach ((array) $permsList as $pPattern) {
                                $expanded = [];
                                if (str_ends_with((string) $pPattern, '.*')) {
                                    $pfx = substr((string) $pPattern, 0, -2) . '.';
                                    foreach ($modPermKeys as $mpk) {
                                        if (str_starts_with($mpk, $pfx)) {
                                            $expanded[] = $mpk;
                                        }
                                    }
                                } else {
                                    $expanded[] = (string) $pPattern;
                                }
                                foreach ($expanded as $pName) {
                                    if (! in_array($pName, $currentMatrix[$gNameStr], true)) {
                                        $currentMatrix[$gNameStr][] = $pName;
                                    }
                                }
                            }
                        }

                        service('settings')->set('AuthGroups.matrix', $currentMatrix);
                    });
                }

                if ($scope === 'rbac') {
                    ModuleManager::clearCache();

                    return [
                        'success' => true,
                        'message' => lang('ModuleMng.manager.sync_rbac_msg', [$modTitle, $rbacCount]),
                    ];
                }
            }

            ModuleManager::clearCache();

            return [
                'success' => true,
                'message' => lang('ModuleMng.manager.sync_all_msg', [$modTitle, $createdCnt, $menuSynced]),
            ];
        } catch (\Throwable $e) {
            log_message('error', '[ModuleSyncSetupLibrary] syncModuleSetup failed: {msg}', ['msg' => $e->getMessage()]);

            return [
                'success' => false,
                'message' => lang('ModuleMng.manager.sync_err', [lang('ModuleMng.conn_error')]),
            ];
        }
    }

    /**
     * Hydrate installed module records from `systemmodules` SQL table and auto-seed mandatory core modules.
     *
     * @param array<string, array<string, mixed>>  $discoveredModules
     * @param list<array<string, mixed>>           $rawRows
     * @param \CodeIgniter\Database\BaseConnection $db
     *
     * @return array{states: array<string, array<string, mixed>>, pendingSeeders: list<string>}
     */
    public static function hydrateDbModuleStates(array $discoveredModules, array $rawRows, \CodeIgniter\Database\BaseConnection $db): array
    {
        $states         = [];
        $pendingSeeders = [];
        $byFolder       = [];
        $byKey          = [];

        foreach ($rawRows as $r) {
            $byFolder[strtolower((string) ($r['folder'] ?? ''))]   = $r;
            $byKey[strtolower((string) ($r['module_key'] ?? ''))] = $r;
        }

        foreach ($discoveredModules as $key => $mod) {
            $folder      = (string) ($mod['folder'] ?? $mod['name'] ?? ucfirst($key));
            $folderLower = strtolower($folder);
            $row         = $byFolder[$folderLower] ?? ($byKey[$key] ?? null);

            if ($row !== null) {
                if (($row['description'] ?? null) === null) {
                    $initUpdate = [
                        'description' => (string) ($mod['description'] ?? ''),
                        'icon'        => (string) ($mod['icon'] ?? 'box'),
                        'color'       => (string) ($mod['color'] ?? 'brand'),
                        'site_title'  => (string) ($mod['landing']['siteTitle'] ?? ($row['title'] ?? $mod['title'] ?? '')),
                        'site_slogan' => (string) ($mod['landing']['siteSlogan'] ?? ''),
                    ];
                    $db->table('systemmodules')->where('id', $row['id'])->update($initUpdate);
                    $row = array_merge($row, $initUpdate);
                }
                $states[$key] = $row;
                continue;
            }

            if (empty($mod['isCore'])) {
                continue;
            }

            $now     = date('Y-m-d H:i:s');
            $seedRow = [
                'folder'              => $folder,
                'module_key'          => $key,
                'title'               => (string) ($mod['title'] ?? $mod['name'] ?? ucfirst($key)),
                'description'         => (string) ($mod['description'] ?? ''),
                'icon'                => (string) ($mod['icon'] ?? 'box'),
                'color'               => (string) ($mod['color'] ?? 'brand'),
                'site_title'          => (string) ($mod['landing']['siteTitle'] ?? ($mod['title'] ?? ucfirst($key))),
                'site_slogan'         => (string) ($mod['landing']['siteSlogan'] ?? ''),
                'version'             => (string) ($mod['version'] ?? '1.0.0'),
                'is_core'             => 1,
                'is_installed'        => 1,
                'is_active'           => 1,
                'is_landing_active'   => ! empty($mod['landing']) ? 1 : 0,
                'is_dashboard_active' => ! empty($mod['hasDashboardTab']) ? 1 : 0,
                'is_profile_active'   => ! empty($mod['hasProfileTab']) ? 1 : 0,
                'is_usermng_active'   => ! empty($mod['hasUsermngTab']) ? 1 : 0,
                'is_usermenu_active'  => ! empty($mod['hasUsermenuTab']) ? 1 : 0,
                'is_settings_active'  => ! empty($mod['hasSettingsTab']) ? 1 : 0,
                'is_menu_active'      => ! empty($mod['menus']) ? 1 : 0,
                'created_at'          => $now,
                'updated_at'          => $now,
            ];

            $tablesReady = true;
            foreach ((array) ($mod['tables'] ?? []) as $tblName) {
                if (is_string($tblName) && $tblName !== '' && ! $db->tableExists($tblName)) {
                    $tablesReady = false;
                    break;
                }
            }

            if (! $tablesReady) {
                $states[$key] = $seedRow;
                continue;
            }

            $db->table('systemmodules')->ignore(true)->insert($seedRow);
            $states[$key] = $seedRow;

            if ($db->affectedRows() > 0) {
                foreach ((array) ($mod['seeders'] ?? (! empty($mod['seeder']) ? [$mod['seeder']] : [])) as $seederClass) {
                    if (is_string($seederClass) && $seederClass !== '') {
                        $pendingSeeders[] = $seederClass;
                    }
                }
            }
        }

        return ['states' => $states, 'pendingSeeders' => $pendingSeeders];
    }

    /**
     * Merge `systemmodules` database states into discovered module manifests.
     *
     * @param array<string, array<string, mixed>> $allModulesCache
     * @param array<string, array<string, mixed>> $dbStates
     *
     * @return array<string, array<string, mixed>>
     */
    public static function mergeDbStatesIntoDiscoveredModules(array $allModulesCache, array $dbStates): array
    {
        $result = [];

        foreach ($allModulesCache as $key => $mod) {
            $isCore      = ! empty($mod['isCore']);
            $dbRow       = $dbStates[$key] ?? null;
            $fileVersion = (string) ($mod['manifestDefaults']['version'] ?? $mod['version'] ?? '1.0.0');
            $isInstalled = $isCore ? true : ($dbRow !== null && (int) ($dbRow['is_installed'] ?? 1) === 1);

            if ($isInstalled && $dbRow !== null) {
                $installedVersion = ! empty($dbRow['version']) ? (string) $dbRow['version'] : $fileVersion;

                if (! empty($dbRow['title'])) {
                    $mod['title'] = (string) $dbRow['title'];
                }
                if (($dbRow['description'] ?? null) !== null && $dbRow['description'] !== '') {
                    $mod['description'] = (string) $dbRow['description'];
                }
                $mod['icon'] = ! empty($dbRow['icon'])
                    ? ModuleManager::normalizeIconClass((string) $dbRow['icon'])
                    : ModuleManager::normalizeIconClass((string) ($mod['icon'] ?? 'pi pi-box'));

                if (! empty($dbRow['color'])) {
                    $mod['color'] = (string) $dbRow['color'];
                }

                $mod['siteTitle'] = ! empty($dbRow['site_title'])
                    ? (string) $dbRow['site_title']
                    : (string) ($mod['landing']['siteTitle'] ?? $mod['title']);
                $mod['siteSlogan'] = ($dbRow['site_slogan'] ?? null) !== null && $dbRow['site_slogan'] !== ''
                    ? (string) $dbRow['site_slogan']
                    : (string) ($mod['landing']['siteSlogan'] ?? '');

                if (! empty($mod['landing']) && is_array($mod['landing'])) {
                    $mod['landing']['siteTitle']  = $mod['siteTitle'];
                    $mod['landing']['siteSlogan'] = $mod['siteSlogan'];
                    $mod['landing']['color']      = $mod['color'];
                }

                $mod['installed']        = true;
                $mod['enabled']          = $isCore ? true : ((int) ($dbRow['is_active'] ?? 1) === 1);
                $mod['version']          = $installedVersion;
                $mod['installedVersion'] = $installedVersion;
                $mod['fileVersion']      = $fileVersion;
                $mod['hasUpdate']        = version_compare($fileVersion, $installedVersion, '>');
                $mod['updatedAt']        = (string) ($dbRow['updated_at'] ?? '');
            } else {
                $installVersion          = (string) ($mod['manifestDefaults']['installVersion'] ?? $fileVersion);
                $mod['installed']        = false;
                $mod['enabled']          = false;
                $mod['version']          = $installVersion;
                $mod['installedVersion'] = null;
                $mod['fileVersion']      = $fileVersion;
                $mod['hasUpdate']        = false;
                $mod['updatedAt']        = '';
                $mod['siteTitle']        = (string) ($mod['landing']['siteTitle'] ?? $mod['title']);
                $mod['siteSlogan']       = (string) ($mod['landing']['siteSlogan'] ?? '');
            }

            $mod['features'] = [
                'landingActive'   => ($isInstalled && $dbRow !== null) ? ((int) ($dbRow['is_landing_active'] ?? 1) === 1) : ! empty($mod['landing']),
                'dashboardActive' => ($isInstalled && $dbRow !== null && array_key_exists('is_dashboard_active', $dbRow))
                    ? ((int) ($dbRow['is_dashboard_active'] ?? 1) === 1)
                    : ! empty($mod['hasDashboardTab']),
                'profileActive'   => ($isInstalled && $dbRow !== null) ? ((int) ($dbRow['is_profile_active'] ?? 1) === 1) : ! empty($mod['hasProfileTab']),
                'usermngActive'   => ($isInstalled && $dbRow !== null && array_key_exists('is_usermng_active', $dbRow))
                    ? ((int) ($dbRow['is_usermng_active'] ?? 1) === 1)
                    : ! empty($mod['hasUsermngTab']),
                'usermenuActive'  => ($isInstalled && $dbRow !== null && array_key_exists('is_usermenu_active', $dbRow))
                    ? ((int) ($dbRow['is_usermenu_active'] ?? 1) === 1)
                    : ! empty($mod['hasUsermenuTab']),
                'settingsActive'  => ($isInstalled && $dbRow !== null) ? ((int) ($dbRow['is_settings_active'] ?? 1) === 1) : ! empty($mod['hasSettingsTab']),
                'menuActive'      => ($isInstalled && $dbRow !== null) ? ((int) ($dbRow['is_menu_active'] ?? 1) === 1) : ! empty($mod['menus']),
            ];

            $result[$key] = $mod;
        }

        return $result;
    }

    /**
     * Purges saved Settings rows and direct Shield user permissions belonging to an uninstalled module.
     *
     * @param \CodeIgniter\Database\BaseConnection $db        Active database connection
     * @param string                               $moduleKey Lowercase module key
     * @param string                               $folder    PascalCase module folder name
     * @param array<string, mixed>                 $mod       Module metadata array
     * @param list<string>                         $modPerms  Module permission keys
     *
     * @return void
     */
    public static function purgeUninstalledModuleArtifacts(\CodeIgniter\Database\BaseConnection $db, string $moduleKey, string $folder, array $mod, array $modPerms): void
    {
        $permsUsersTbl = config('Auth')->tables['permissions_users'] ?? 'shield_auth_permissions_users';
        if (! empty($modPerms) && $db->tableExists($permsUsersTbl)) {
            model(\CodeIgniter\Shield\Models\PermissionModel::class)
                ->whereIn('permission', $modPerms)
                ->delete();
        }

        // Purge Shield Bearer PATs whose scope list references uninstalled module permissions via UserIdentityModel
        if (! empty($modPerms) && class_exists(\CodeIgniter\Shield\Models\UserIdentityModel::class)
            && class_exists(\CodeIgniter\Shield\Authentication\Authenticators\AccessTokens::class)
        ) {
            $scopeSet = array_flip($modPerms);
            foreach (self::resolveExclusiveModuleWildcards($moduleKey, $modPerms) as $exclusiveWildcard) {
                $scopeSet[$exclusiveWildcard] = true;
            }
            $identityModel = model(\CodeIgniter\Shield\Models\UserIdentityModel::class);
            $identitiesTbl = config('Auth')->tables['identities'] ?? 'shield_auth_identities';
            if ($db->tableExists($identitiesTbl)) {
                $patRows = $identityModel
                    ->where('type', \CodeIgniter\Shield\Authentication\Authenticators\AccessTokens::ID_TYPE_ACCESS_TOKEN)
                    ->findAll();
                foreach ($patRows as $tokenIdentity) {
                    $extraData = is_string($tokenIdentity->extra ?? null)
                        ? json_decode($tokenIdentity->extra, true)
                        : (array) ($tokenIdentity->extra ?? []);
                    $scopes = (array) ($extraData['scopes'] ?? (is_array($extraData) && array_is_list($extraData) ? $extraData : []));
                    foreach ($scopes as $sc) {
                        if (isset($scopeSet[(string) $sc])) {
                            $identityModel->delete($tokenIdentity->id);
                            break;
                        }
                    }
                }
            }
        }

        foreach ((array) ($mod['settingsTabs'] ?? []) as $sTab) {
            foreach ((array) ($sTab['fields'] ?? []) as $sField) {
                $sKey = (string) ($sField['settingKey'] ?? '');
                if ($sKey !== '') {
                    service('settings')->forget($sKey);
                }
            }
        }

        $settingsTbl = (string) (config('Settings')->database['table'] ?? 'settings');
        if ($db->tableExists($settingsTbl)) {
            $db->table($settingsTbl)->groupStart()
                ->whereIn('class', [ucfirst($moduleKey), $folder, 'Config\\' . ucfirst($moduleKey)])
                ->orLike('class', 'Modules\\' . $folder . '\\Config\\', 'after')
                ->groupEnd()
                ->delete();
        }

        if (class_exists(\Config\Services::class)) {
            \Config\Services::resetSingle('settings');
        }
    }
}
