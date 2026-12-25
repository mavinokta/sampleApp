<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * Module RBAC Matrix, User Page Discovery & Status Inspection Library for ModuleManager.
 *
 * Handles:
 * - Enriched status inspection for `/modulemng` (`getInstalledModulesWithStatus`)
 * - Automatic user page discovery from `Config/Routes.php` (`discoverModuleUserPages`)
 * - Permission category metadata & translation resolution (`getPermissionCategoryMeta`, `resolvePermissionMeta`)
 * - Paginated 3-char search & revocation for direct user permissions (`getPermissionDirectUsersPaginated`, `revokeDirectPermissionFromUser`)
 */
final class ModuleRbacStatusLibrary
{
    /**
     * Return ALL discovered modules on disk enriched with `enabled`, `isCore`, and `dbStatus`
     * so `/modulemng` can manage every module's lifecycle and inspect RBAC/SQL/Menu status.
     *
     * @param bool $includeSystemDetails When false, omits direct-permission user PII and detailed system topology
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getInstalledModulesWithStatus(bool $includeSystemDetails = true): array
    {
        $modules         = ModuleManager::getAllDiscoveredModules();
        $db              = null;
        $dbMatrixByGroup = [];
        $directByPerm    = [];
        $actor           = (function_exists('auth') && auth()->loggedIn()) ? auth()->user() : null;
        $actorIsSuper    = $actor instanceof \CodeIgniter\Shield\Entities\User && $actor->inGroup('superadmin');
        $actorCanUserMng = $actor instanceof \CodeIgniter\Shield\Entities\User && $actor->can('usermng.access');

        try {
            $db = \Config\Database::connect();
            // Refresh table list cache so newly created tables in the same request are detected immediately
            $db->listTables(false);

            if ($includeSystemDetails) {
                $settingsTable     = (string) (config('Settings')->database['table'] ?? 'settings');
                $hasMatrixOverride = $db->tableExists($settingsTable)
                    && $db->table($settingsTable)
                        ->where('class', \Config\AuthGroups::class)
                        ->where('key', 'matrix')
                        ->countAllResults() > 0;

                if ($hasMatrixOverride) {
                    $savedMatrix = setting('AuthGroups.matrix');
                    if (is_array($savedMatrix)) {
                        foreach ($savedMatrix as $g => $perms) {
                            $dbMatrixByGroup[(string) $g] = array_values(array_map('strval', (array) $perms));
                        }
                    }
                }

                $shieldTables   = config('Auth')->tables;
                $permsUsersTbl  = $shieldTables['permissions_users'] ?? 'shield_auth_permissions_users';
                $groupsUsersTbl = $shieldTables['groups_users'] ?? 'shield_auth_groups_users';
                $usersTbl       = $shieldTables['users'] ?? 'shield_users';

                if ($db->tableExists($permsUsersTbl) && $db->tableExists($usersTbl)) {
                    $userGroupsMap = [];
                    if ($db->tableExists($groupsUsersTbl)) {
                        $gRows = $db->table($groupsUsersTbl)->select('user_id, group')->get()->getResultArray();
                        foreach ($gRows as $gRow) {
                            $gUid  = (int) ($gRow['user_id'] ?? 0);
                            $gName = (string) ($gRow['group'] ?? '');
                            if ($gUid > 0 && $gName !== '') {
                                $userGroupsMap[$gUid][] = $gName;
                            }
                        }
                    }

                    $hasProfiles = $db->tableExists('profiles');
                    $builder     = $db->table($permsUsersTbl . ' pu')
                        ->select('pu.permission, pu.user_id, u.username')
                        ->join($usersTbl . ' u', 'u.id = pu.user_id', 'inner')
                        ->where('u.deleted_at IS NULL');

                    if ($hasProfiles) {
                        $builder->select('p.full_name, p.first_name, p.last_name')
                            ->join('profiles p', 'p.user_id = pu.user_id', 'left');
                    }

                    $uRows = $builder->orderBy('u.username', 'ASC')->get()->getResultArray();
                    foreach ($uRows as $uRow) {
                        $permName = (string) ($uRow['permission'] ?? '');
                        $uid      = (int) ($uRow['user_id'] ?? 0);
                        if ($permName === '' || $uid <= 0) {
                            continue;
                        }
                        $uName         = (string) ($uRow['username'] ?? ('user#' . $uid));
                        $fullName      = trim((string) ($uRow['full_name'] ?? ''))
                            ?: trim(((string) ($uRow['first_name'] ?? '')) . ' ' . ((string) ($uRow['last_name'] ?? '')))
                            ?: $uName;
                        $uGroups       = array_values(array_unique($userGroupsMap[$uid] ?? []));
                        $targetIsSuper = in_array('superadmin', $uGroups, true);
                        $canEditTarget = $actorCanUserMng && (! $targetIsSuper || $actorIsSuper);
                        $directByPerm[$permName][$uid] = [
                            'userId'   => $uid,
                            'username' => $uName,
                            'fullName' => $fullName,
                            'groups'   => $uGroups,
                            'editUrl'  => $canEditTarget ? site_url('usermng/edit/' . $uid . '?tab=permissions') : '',
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            $db = null;
        }

        foreach ($modules as $modKey => &$mod) {
            $expectedTables = (array) ($mod['tables'] ?? []);
            $installedCount = 0;
            $missingTables  = [];

            if ($db !== null) {
                foreach ($expectedTables as $tbl) {
                    if ($db->tableExists((string) $tbl, false)) {
                        $installedCount++;
                    } else {
                        $missingTables[] = (string) $tbl;
                    }
                }
            }

            $migrationsDir   = ($mod['dir'] ?? '') . DIRECTORY_SEPARATOR . 'Database' . DIRECTORY_SEPARATOR . 'Migrations';
            $hasMigrations   = is_dir($migrationsDir) && (glob($migrationsDir . DIRECTORY_SEPARATOR . '*.php') ?: []) !== [];
            $mod['dbStatus'] = [
                'totalTables'   => count($expectedTables),
                'installedTables' => $installedCount,
                'missingTables' => $missingTables,
                'ready'         => $db !== null ? (count($missingTables) === 0) : ($expectedTables === []),
                'hasSchemaFile' => $hasMigrations,
            ];

            $menuCount = 0;
            $menuItems = [];
            foreach ((array) ($mod['menus'] ?? []) as $mGroup) {
                $gTitle = (string) ($mGroup['group'] ?? $mGroup['header'] ?? '');
                foreach ((array) ($mGroup['items'] ?? []) as $mItem) {
                    $menuCount++;
                    $menuItems[] = [
                        'group' => $gTitle, 'title' => (string) ($mItem['title'] ?? ''),
                        'path' => '/' . ltrim((string) ($mItem['path'] ?? ''), '/'), 'icon' => (string) ($mItem['icon'] ?? 'pi pi-circle'),
                    ];
                }
            }
            $dashboardTabs = ! empty($mod['hasDashboardTab']) ? ModuleAddTabsLibrary::loadModuleDashboardTabs($mod) : [];
            $profileTabs   = ! empty($mod['hasProfileTab']) ? ModuleAddTabsLibrary::loadModuleProfileTabs($mod) : [];
            $usermngTabs   = ! empty($mod['hasUsermngTab']) ? ModuleAddTabsLibrary::loadModuleUserMngTabs($mod) : [];
            $usermenuTabs  = ! empty($mod['hasUsermenuTab']) ? ModuleUserTabsLibrary::loadModuleUserMenuTabs($mod) : [];
            $settingsTabs  = ! empty($mod['hasSettingsTab']) ? ModuleAddTabsLibrary::loadModuleSettingsTabs($mod) : [];

            $rawPerms    = (array) ($mod['auth']['permissions'] ?? []);
            $rawMatrix   = (array) ($mod['auth']['matrix'] ?? []);
            $rawGroups   = (array) ($mod['auth']['groups'] ?? []);
            $permCount   = count($rawPerms);
            $modPermKeys = array_map('strval', array_keys($rawPerms));

            $modPrefixes = [];
            foreach ($modPermKeys as $pk) {
                $modPrefixes[] = explode('.', $pk)[0] . '.';
            }
            $modPrefixes = array_values(array_unique($modPrefixes));

            // Expand factory matrix per group for this module
            $factoryExpandedByGroup = [];
            foreach ($rawMatrix as $gName => $patterns) {
                $gNameStr    = (string) $gName;
                $matchedKeys = [];
                foreach ((array) $patterns as $pat) {
                    $patStr = (string) $pat;
                    if ($patStr === '*') {
                        $matchedKeys = array_merge($matchedKeys, $modPermKeys);
                    } elseif (str_ends_with($patStr, '.*')) {
                        $pfx = substr($patStr, 0, -1);
                        foreach ($modPermKeys as $pk) {
                            if (str_starts_with($pk, $pfx)) {
                                $matchedKeys[] = $pk;
                            }
                        }
                        if (empty($matchedKeys)) {
                            $matchedKeys[] = $patStr;
                        }
                    } else {
                        $matchedKeys[] = $patStr;
                    }
                }
                $factoryExpandedByGroup[$gNameStr] = array_values(array_unique($matchedKeys));
            }

            // Build effective live matrix combining factory Registrar::AuthGroups()['matrix'] + saved setting('AuthGroups.matrix')
            $allCandidateGroups = array_values(array_unique(array_merge(array_keys($rawMatrix), array_keys($dbMatrixByGroup))));
            $effectiveByGroup   = [];

            foreach ($allCandidateGroups as $gName) {
                $gNameStr = (string) $gName;
                if (isset($dbMatrixByGroup[$gNameStr])) {
                    $dbPermsForMod = [];
                    foreach ($dbMatrixByGroup[$gNameStr] as $dbPerm) {
                        if ($dbPerm === '*') {
                            $dbPermsForMod = array_merge($dbPermsForMod, $modPermKeys);
                        } elseif (str_ends_with($dbPerm, '.*')) {
                            $pfx = substr($dbPerm, 0, -1);
                            foreach ($modPermKeys as $pk) {
                                if (str_starts_with($pk, $pfx)) {
                                    $dbPermsForMod[] = $pk;
                                }
                            }
                        } elseif (in_array($dbPerm, $modPermKeys, true)) {
                            $dbPermsForMod[] = $dbPerm;
                        }
                    }
                    $dbPermsForMod = array_values(array_unique($dbPermsForMod));
                    $factoryPerms  = array_values(array_filter(
                        $factoryExpandedByGroup[$gNameStr] ?? [],
                        static fn(string $p): bool => in_array($p, $modPermKeys, true)
                    ));
                    $sortedDb  = $dbPermsForMod;
                    $sortedFac = $factoryPerms;
                    sort($sortedDb);
                    sort($sortedFac);
                    $isDbModified = ($sortedDb !== $sortedFac);

                    if (! empty($dbPermsForMod)) {
                        $effectiveByGroup[$gNameStr] = [
                            'rules' => $isDbModified ? $dbPermsForMod : array_values(array_map('strval', (array) ($rawMatrix[$gNameStr] ?? $dbPermsForMod))),
                            'permissions' => $dbPermsForMod, 'isDbModified' => $isDbModified,
                        ];
                    }
                } elseif (isset($rawMatrix[$gNameStr])) {
                    $effectiveByGroup[$gNameStr] = [
                        'rules' => array_values(array_map('strval', (array) $rawMatrix[$gNameStr])),
                        'permissions' => $factoryExpandedByGroup[$gNameStr] ?? [], 'isDbModified' => false,
                    ];
                }
            }

            $permissionList         = [];
            $directUserMapForModule = [];

            foreach ($rawPerms as $pKey => $pDesc) {
                $pKeyStr        = (string) $pKey;
                $assignedGroups = [];
                foreach ($effectiveByGroup as $gNameStr => $effData) {
                    if (in_array($pKeyStr, $effData['permissions'], true)) {
                        $assignedGroups[] = $gNameStr;
                    } else {
                        foreach ($effData['rules'] as $patStr) {
                            if ($patStr === '*' || $patStr === $pKeyStr || (str_ends_with($patStr, '.*') && str_starts_with($pKeyStr, substr($patStr, 0, -1)))) {
                                $assignedGroups[] = $gNameStr;
                                break;
                            }
                        }
                    }
                }

                $permDirectUsers = array_values($directByPerm[$pKeyStr] ?? []);
                foreach ($permDirectUsers as $du) {
                    $uid = (int) $du['userId'];
                    if (! isset($directUserMapForModule[$uid])) {
                        $directUserMapForModule[$uid] = [
                            'userId' => $uid, 'username' => $du['username'], 'fullName' => $du['fullName'],
                            'editUrl' => $du['editUrl'], 'permissions' => [],
                        ];
                    }
                    if (! in_array($pKeyStr, $directUserMapForModule[$uid]['permissions'], true)) {
                        $directUserMapForModule[$uid]['permissions'][] = $pKeyStr;
                    }
                }

                $permissionList[] = [
                    'key' => $pKeyStr, 'description' => ModulePermissionMetaLibrary::translateRegistrarLabel((string) $pDesc),
                    'groups' => array_values(array_unique($assignedGroups)),
                    'directUserCount' => count($permDirectUsers),
                    'directUsers' => array_slice($permDirectUsers, 0, 10),
                ];
            }

            $moduleGroupList = [];
            foreach ($rawGroups as $gKey => $gMeta) {
                $moduleGroupList[] = [
                    'key'         => (string) $gKey,
                    'title'       => ModulePermissionMetaLibrary::translateRegistrarLabel((string) ($gMeta['title'] ?? $gKey)),
                    'description' => ModulePermissionMetaLibrary::translateRegistrarLabel((string) ($gMeta['description'] ?? '')),
                ];
            }

            $coreGroupTitles = [
                'superadmin' => 'Super Admin', 'admin' => 'Admin', 'developer' => 'Developer',
                'user' => lang('ModuleMng.group_user_title'), 'beta' => lang('ModuleMng.group_beta_title'),
            ];
            $matrixList = [];
            foreach ($effectiveByGroup as $gNameStr => $effData) {
                $gTitle = isset($rawGroups[$gNameStr]['title'])
                    ? ModulePermissionMetaLibrary::translateRegistrarLabel((string) $rawGroups[$gNameStr]['title'])
                    : ($coreGroupTitles[$gNameStr] ?? ucfirst($gNameStr));

                $matrixList[] = [
                    'group' => $gNameStr, 'title' => $gTitle, 'isCustomGroup' => isset($rawGroups[$gNameStr]),
                    'isDbModified' => ! empty($effData['isDbModified']), 'rules' => $effData['rules'], 'permissions' => $effData['permissions'],
                ];
            }

            $directUserPermissions = array_values($directUserMapForModule);

            $tableList = [];
            foreach ($expectedTables as $tbl) {
                $tName       = (string) $tbl;
                $tableList[] = ['name' => $tName, 'installed' => ! in_array($tName, $missingTables, true)];
            }

            $userPages = self::discoverModuleUserPages($mod);

            $requiresList = [];
            foreach ((array) ($mod['requires'] ?? []) as $reqKey) {
                $reqKeyStr = strtolower(trim((string) $reqKey));
                if ($reqKeyStr === '') {
                    continue;
                }
                $reqMod         = $modules[$reqKeyStr] ?? null;
                $requiresList[] = [
                    'key' => $reqKeyStr,
                    'title' => $reqMod ? (string) ($reqMod['title'] ?? $reqMod['name'] ?? $reqKeyStr) : $reqKeyStr,
                    'installed' => $reqMod ? ! empty($reqMod['installed']) : false,
                    'enabled' => $reqMod ? (! empty($reqMod['installed']) && ! empty($reqMod['enabled'])) : false,
                ];
            }

            $requiredByList = [];
            foreach ($modules as $otherKey => $otherMod) {
                if ($otherKey === $modKey) {
                    continue;
                }
                if (in_array($modKey, (array) ($otherMod['requires'] ?? []), true)) {
                    $requiredByList[] = [
                        'key' => $otherKey, 'title' => (string) ($otherMod['title'] ?? $otherMod['name'] ?? $otherKey),
                        'installed' => ! empty($otherMod['installed']),
                        'enabled' => ! empty($otherMod['installed']) && ! empty($otherMod['enabled']),
                    ];
                }
            }

            $mod['capabilities'] = [
                'hasLanding' => ! empty($mod['landing']), 'landingKey' => (string) ($mod['landing']['key'] ?? ''),
                'requires' => $requiresList, 'requiredBy' => $requiredByList,
                'hasUserPages' => count($userPages) > 0, 'userPageCount' => count($userPages), 'userPages' => $userPages,
                'hasDashboardTab' => count($dashboardTabs) > 0, 'dashboardTabCount' => count($dashboardTabs),
                'dashboardTabFirst' => (string) ($dashboardTabs[0]['key'] ?? ''),
                'dashboardTabTitles' => array_values(array_filter(array_column($dashboardTabs, 'title'))),
                'hasProfileTab' => count($profileTabs) > 0, 'profileTabCount' => count($profileTabs),
                'profileTabFirst' => (string) ($profileTabs[0]['key'] ?? ''),
                'profileTabTitles' => array_values(array_filter(array_column($profileTabs, 'title'))),
                'hasUsermngTab' => count($usermngTabs) > 0, 'usermngTabCount' => count($usermngTabs),
                'usermngTabFirst' => (string) ($usermngTabs[0]['key'] ?? ''),
                'usermngTabTitles' => array_values(array_filter(array_column($usermngTabs, 'title'))),
                'hasUsermenuTab' => count($usermenuTabs) > 0, 'usermenuTabCount' => count($usermenuTabs),
                'usermenuTabFirst' => (string) ($usermenuTabs[0]['key'] ?? ''),
                'usermenuTabTitles' => array_values(array_filter(array_column($usermenuTabs, 'title'))),
                'hasSettingsTab' => count($settingsTabs) > 0, 'settingsTabCount' => count($settingsTabs),
                'settingsTabFirst' => (string) ($settingsTabs[0]['key'] ?? ''),
                'settingsTabTitles' => array_values(array_filter(array_column($settingsTabs, 'title'))),
                'hasMenu' => $menuCount > 0, 'menuCount' => $menuCount, 'menuItems' => $includeSystemDetails ? $menuItems : [],
                'hasPermissions' => $permCount > 0, 'permissionCount' => $permCount,
                'permissionList' => $includeSystemDetails ? $permissionList : [],
                'moduleGroups' => $includeSystemDetails ? $moduleGroupList : [],
                'matrixList' => $includeSystemDetails ? $matrixList : [],
                'directUserPermissions' => $includeSystemDetails ? $directUserPermissions : [],
                'tableList' => $includeSystemDetails ? $tableList : [],
            ];
        }
        unset($mod);

        return $modules;
    }

    /**
     * Automatically discover navigable user/panel GET pages from a module's `Config/Routes.php`
     * combined with human-readable labels from `Config/Module.php` (`menus`).
     *
     * @param array<string, mixed> $mod
     *
     * @return list<array{title: string, path: string, type: string}>
     */
    protected static function discoverModuleUserPages(array $mod): array
    {
        $menuTitles = [];
        foreach ((array) ($mod['menus'] ?? []) as $mGroup) {
            foreach ((array) ($mGroup['items'] ?? []) as $item) {
                $p = '/' . ltrim((string) ($item['path'] ?? ''), '/');
                if ($p !== '/') {
                    $menuTitles[$p] = (string) ($item['title'] ?? $p);
                }
            }
        }

        $discoveredPaths = [];
        $routesFile      = ($mod['dir'] ?? '') . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR . 'Routes.php';

        if (is_file($routesFile)) {
            $content = (string) file_get_contents($routesFile);
            // Strip comments so commented-out routes are ignored
            $content = preg_replace('/\/\*.*?\*\//s', '', $content) ?? $content;
            $content = preg_replace('/^\s*\/\/.*$/m', '', $content) ?? $content;

            // Strip reusable API route closure variables (e.g. $apiRoutes = static function ($routes) { ... };)
            $content = preg_replace('/\$[a-zA-Z0-9_]+\s*=\s*(?:static\s+)?function\s*\([^\)]*\)[^{]*\{.*?\}\s*;/s', '', $content) ?? $content;

            // 1. Parse $routes->group('prefix', ..., function ($routes) { ... }) blocks
            if (preg_match_all('/\$routes->group\(\s*[\'"]([^\'"]*)[\'"][^{]*\{(.*?)\}\s*\)\s*;/s', $content, $groupMatches, PREG_SET_ORDER)) {
                foreach ($groupMatches as $gMatch) {
                    $groupPrefix = trim($gMatch[1], '/');
                    $groupBody   = $gMatch[2];

                    if (str_starts_with($groupPrefix, 'api/') || $groupPrefix === 'api' || str_contains($groupPrefix, '/api/')) {
                        continue;
                    }

                    if (preg_match_all('/\$routes->get\(\s*[\'"]([^\'"]*)[\'"]\s*,\s*([^,\)\]]+)/', $groupBody, $getMatches, PREG_SET_ORDER)) {
                        foreach ($getMatches as $gm) {
                            $subRoute = $gm[1];
                            $target   = $gm[2];
                            if (stripos($target, 'Api\\') !== false) {
                                continue;
                            }
                            $sub              = trim($subRoute, '/');
                            $fullPath         = '/' . ltrim($groupPrefix . ($sub !== '' ? '/' . $sub : ''), '/');
                            $discoveredPaths[] = $fullPath;
                        }
                    }
                }

                // Remove matched group blocks to scan any remaining top-level $routes->get(...)
                $contentWithoutGroups = preg_replace('/\$routes->group\(\s*[\'"][^\'"]*[\'"][^{]*\{.*?\}\s*\)\s*;/s', '', $content) ?? $content;
            } else {
                $contentWithoutGroups = $content;
            }

            // 2. Parse top-level $routes->get('path', ...)
            if (preg_match_all('/\$routes->get\(\s*[\'"]([^\'"]*)[\'"]\s*,\s*([^,\)\]]+)/', $contentWithoutGroups, $topMatches, PREG_SET_ORDER)) {
                foreach ($topMatches as $tm) {
                    $topRoute = $tm[1];
                    $target   = $tm[2];
                    if (stripos($target, 'Api\\') !== false) {
                        continue;
                    }
                    $fullPath = '/' . ltrim(trim($topRoute, '/'), '/');
                    if ($fullPath !== '/') {
                        $discoveredPaths[] = $fullPath;
                    }
                }
            }
        }

        // Also include any menu paths not already in $discoveredPaths
        foreach (array_keys($menuTitles) as $mPath) {
            if (! in_array($mPath, $discoveredPaths, true)) {
                $discoveredPaths[] = $mPath;
            }
        }

        // Filter out non-page / dynamic-parameter / API / helper action routes
        $skipSuffixes = [
            '/api', '/csrf', '/state', '/reorder', '/toggle', '/sync',
            '/export', '/exportData', '/reset', '/delete', '/save', '/update', '/active',
            '/search', '/countries', '/landing', '/google/connect', '/google/callback',
            '/ajax-list', '/permission-users',
        ];

        $legacyAliasPaths = array_merge(['/forgot-password', '/mylogin', '/maintenance'], array_map('strval', (array) ($mod['hiddenRoutes'] ?? [])));

        $pages = [];
        $seen  = [];

        foreach ($discoveredPaths as $path) {
            if (str_contains($path, '(') || str_contains($path, ')') || str_starts_with($path, '/api/') || str_contains($path, '/api/')) {
                continue;
            }
            $skip = false;
            foreach ($skipSuffixes as $sfx) {
                if ($path === $sfx || str_ends_with($path, $sfx)) {
                    $skip = true;
                    break;
                }
            }
            if ($skip || preg_match('#/(?:search|remove)[A-Z_-]#', $path) === 1 || in_array($path, $legacyAliasPaths, true) || isset($seen[$path])) {
                continue;
            }
            $seen[$path] = true;

            $isAddPage = str_ends_with($path, '/add');
            $basePath  = $isAddPage ? substr($path, 0, -4) : $path;

            if (isset($menuTitles[$path])) {
                $title = $menuTitles[$path];
            } elseif ($isAddPage && isset($menuTitles[$basePath])) {
                $title = $menuTitles[$basePath] . lang('ModuleMng.manager.add_new_suffix');
            } elseif ($isAddPage) {
                $title = lang('ModuleMng.manager.add_new_record');
            } else {
                $title = (string) ($mod['title'] ?? ucfirst(ltrim($path, '/')));
            }

            $pages[] = ['title' => $title, 'path' => $path, 'type' => $isAddPage ? 'add' : 'page'];
        }

        return $pages;
    }

    /**
     * Return merged permission category labels and icons (Core + Enabled Modules).
     *
     * @return array<string, array{label: string, icon: string}>
     */
    public static function getPermissionCategoryMeta(): array
    {
        return ModulePermissionMetaLibrary::getPermissionCategoryMeta();
    }

    /**
     * Resolve localized title and description for a permission key (`{category}.{action}`).
     *
     * @param string $permName
     * @param string $registrarDesc
     *
     * @return array{name: string, title: string, description: string}
     */
    public static function resolvePermissionMeta(string $permName, string $registrarDesc = ''): array
    {
        return ModulePermissionMetaLibrary::resolvePermissionMeta($permName, $registrarDesc);
    }

    /**
     * Return paginated users directly assigned (`shield_auth_permissions_users`) to a specific RBAC permission.
     *
     * @param string $permission
     * @param string $search
     * @param int    $page
     * @param int    $perPage
     *
     * @return array{permission: string, overallTotal: int, total: int, page: int, perPage: int, totalPages: int, users: list<array<string, mixed>>}
     */
    public static function getPermissionDirectUsersPaginated(string $permission, string $search = '', int $page = 1, int $perPage = 10): array
    {
        return ModulePermissionMetaLibrary::getPermissionDirectUsersPaginated($permission, $search, $page, $perPage);
    }

    /**
     * Revoke a directly assigned permission (`shield_auth_permissions_users`) from a user.
     *
     * @param string $permission
     * @param int    $userId
     *
     * @return array{success: bool, message: string, remainingCount?: int}
     */
    public static function revokeDirectPermissionFromUser(string $permission, int $userId): array
    {
        return ModulePermissionMetaLibrary::revokeDirectPermissionFromUser($permission, $userId);
    }
}
