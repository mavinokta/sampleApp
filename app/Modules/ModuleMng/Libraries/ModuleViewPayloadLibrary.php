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
            'canAccessAuditMng' => $canViewDetails && self::canAccessAuditMng($user),
            'canAccessMenuMng'  => $canViewDetails && self::canAccessModule($user, 'menumng', 'menu.access'),
            'canAccessRoleMng'  => $canViewDetails && self::canAccessModule($user, 'rolemng', 'rolemng.access'),
            'canAccessUserMng'  => $canViewDetails && self::canAccessModule($user, 'usermng', 'usermng.access'),
        ];
    }

    /**
     * Determines whether the active operator may navigate from ModuleMng to a sibling core module.
     *
     * @param object|null $user       Active Shield user entity
     * @param string      $moduleKey  Target sibling module key
     * @param string      $permission Required Shield permission key
     *
     * @return bool
     */
    public static function canAccessModule(?object $user, string $moduleKey, string $permission): bool
    {
        if ($user === null || ! ModuleManager::isInstalled($moduleKey)) {
            return false;
        }

        if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)
            && ! \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost($moduleKey)
        ) {
            return false;
        }

        return method_exists($user, 'can') && $user->can($permission) === true;
    }

    /**
     * Determines whether the active operator may navigate from ModuleMng to the AuditMng center.
     *
     * @param object|null $user Active Shield user entity
     *
     * @return bool
     */
    public static function canAccessAuditMng(?object $user): bool
    {
        return self::canAccessModule($user, 'auditmng', 'auditmng.access');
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
