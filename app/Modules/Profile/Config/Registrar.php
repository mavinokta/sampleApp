<?php

declare(strict_types=1);

namespace Modules\Profile\Config;

use Modules\Profile\Filters\DeviceSessionFilter;

/**
 * CodeIgniter 4 Official Config Registrar for the Profile Module.
 *
 * Automatically registers `profile.*` permissions into `Config\AuthGroups`
 * and the `device_guard` pre-controller filter into `Config\Filters`.
 */
final class Registrar
{
    /**
     * Registers Profile permissions and default role matrix into `Config\AuthGroups`.
     *
     * @return array{permissions: array<string, string>, matrix: array<string, list<string>>}
     */
    public static function AuthGroups(): array
    {
        return [
            'permissions' => [
                'profile.access' => lang('Profile.registrar.profile_access'),
                'profile.view'   => lang('Profile.registrar.profile_view'),
                'profile.action' => lang('Profile.registrar.profile_action'),
            ],
            'matrix' => [
                'superadmin' => ['profile.*'],
                'admin'      => ['profile.*'],
                'developer'  => ['profile.*'],
                'user'       => ['profile.*'],
            ],
        ];
    }

    /**
     * Registers the `device_guard` alias and path filter without modifying `globals`.
     *
     * @return array{aliases: array<string, class-string>, filters: array<string, array{before: list<string>}>}
     */
    public static function Filters(): array
    {
        return [
            'aliases' => [
                'device_guard' => DeviceSessionFilter::class,
            ],
            'filters' => [
                'device_guard' => [
                    'before' => ['*'],
                ],
            ],
        ];
    }
}
