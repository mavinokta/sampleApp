<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

use Modules\ModuleMng\Models\SystemActivityLogModel;

/**
 * ModuleViewPayloadLibrary — RBAC Flag Resolution, Audit History & View/API State Assembly.
 *
 * Centralizes Shield actor capability derivation (`modulemng.access`, `modulemng.view`,
 * `modulemng.action`, `superadmin`, `auditmng`), audit trail lookup, and SSR/SPA payload
 * construction so `ModuleMngController` remains focused on HTTP request orchestration.
 */
final class ModuleViewPayloadLibrary
{
    /**
     * Resolves granular Shield authorization flags for the active operator.
     *
     * @param object|null $user Active Shield user entity
     *
     * @return array{
     *     canAccess: bool,
     *     canViewDetails: bool,
     *     canAction: bool,
     *     isSuperadmin: bool,
     *     canAccessAuditMng: bool,
     *     canAccessMenuMng: bool,
     *     canAccessRoleMng: bool,
     *     canAccessUserMng: bool
     * }
     */
    public static function resolveActorFlags(?object $user): array
    {
        if ($user === null) {
            return [
                'canAccess'         => false,
                'canViewDetails'    => false,
                'canAction'         => false,
                'isSuperadmin'      => false,
                'canAccessAuditMng' => false,
                'canAccessMenuMng'  => false,
                'canAccessRoleMng'  => false,
                'canAccessUserMng'  => false,
            ];
        }

        $isSuperadmin   = method_exists($user, 'inGroup') && $user->inGroup('superadmin') === true;
        $canAction      = method_exists($user, 'can') && $user->can('modulemng.action') === true;
        $canViewDetails = $canAction || (method_exists($user, 'can') && $user->can('modulemng.view') === true);
        $canAccess      = $canViewDetails || (method_exists($user, 'can') && $user->can('modulemng.access') === true);

        return [
            'canAccess'         => $canAccess,
            'canViewDetails'    => $canViewDetails,
            'canAction'         => $canAction,
            'isSuperadmin'      => $isSuperadmin,
            'canAccessAuditMng' => $canViewDetails && self::isModuleAvailableForHost('auditmng') && method_exists($user, 'can') && $user->can('auditmng.access') === true,
            'canAccessMenuMng'  => $canViewDetails && self::isModuleAvailableForHost('menumng') && method_exists($user, 'can') && $user->can('menu.access') === true,
            'canAccessRoleMng'  => $canViewDetails && self::isModuleAvailableForHost('rolemng') && method_exists($user, 'can') && $user->can('rolemng.access') === true,
            'canAccessUserMng'  => $canViewDetails && self::isModuleAvailableForHost('usermng') && method_exists($user, 'can') && $user->can('usermng.access') === true,
        ];
    }

    /**
     * Checks whether a sibling module is installed and allowed on the active host profile.
     *
     * @param string $moduleKey Target sibling module key
     *
     * @return bool
     */
    private static function isModuleAvailableForHost(string $moduleKey): bool
    {
        if (! ModuleManager::isInstalled($moduleKey)) {
            return false;
        }

        if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)
            && ! \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost($moduleKey)
        ) {
            return false;
        }

        return true;
    }

    /**
     * Fetches recent `modulemng` activity log entries sanitized for browser UI consumption.
     *
     * @param int $limit Maximum number of rows to fetch
     *
     * @return list<array<string, mixed>>
     */
    public static function getActivityHistory(int $limit = 20): array
    {
        if (! class_exists(SystemActivityLogModel::class)) {
            return [];
        }

        $rows = SystemActivityLogModel::getModuleActivityHistory(
            'modulemng',
            $limit,
            lang('ModuleMng.audit_system_user')
        );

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
     * Builds the unified state payload shared by HTML SSR rendering, Vue SSR hydration, and JSON endpoints.
     *
     * @param object|null $user          Active Shield user entity
     * @param bool        $includeCounts Whether to include category summary counts for HTML initial render
     *
     * @return array<string, mixed>
     */
    public static function buildStatePayload(?object $user, bool $includeCounts = false): array
    {
        $flags            = self::resolveActorFlags($user);
        $canViewDetails   = $flags['canViewDetails'];
        $modulesList      = array_values(ModuleManager::getInstalledModulesWithStatus($canViewDetails));
        $landingOptions   = array_values(ModuleManager::getLandingOptions());
        $settingsTabs     = array_values(ModuleManager::getSettingsTabs());
        $auditHistory     = $canViewDetails ? self::getActivityHistory(20) : [];

        $payload = [
            'landingOptions'     => $landingOptions,
            'installedModules'   => $modulesList,
            'moduleSettingsTabs' => $settingsTabs,
            'auditHistory'       => $auditHistory,
            'canAction'          => $flags['canAction'],
            'canViewDetails'     => $canViewDetails,
            'isSuperadmin'       => $flags['isSuperadmin'],
            'canAccessAuditMng'  => $flags['canAccessAuditMng'],
            'canAccessMenuMng'   => $flags['canAccessMenuMng'],
            'canAccessRoleMng'   => $flags['canAccessRoleMng'],
            'canAccessUserMng'   => $flags['canAccessUserMng'],
        ];

        if ($includeCounts) {
            $payload['coreCount'] = count(array_filter(
                $modulesList,
                static fn (array $m): bool => ! empty($m['isCore'])
            ));
            $payload['activeCount'] = count(array_filter(
                $modulesList,
                static fn (array $m): bool => empty($m['isCore']) && ($m['installed'] ?? true) !== false && ! empty($m['enabled'])
            ));
            $payload['passiveCount'] = count(array_filter(
                $modulesList,
                static fn (array $m): bool => empty($m['isCore']) && ($m['installed'] ?? true) !== false && empty($m['enabled'])
            ));
            $payload['uninstalledCount'] = count(array_filter(
                $modulesList,
                static fn (array $m): bool => empty($m['isCore']) && ($m['installed'] ?? true) === false
            ));
        }

        return $payload;
    }
}
