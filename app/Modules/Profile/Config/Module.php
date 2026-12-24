<?php

declare(strict_types=1);

/**
 * Profile Module Manifest (`app/Modules/Profile/Config/Module.php`).
 *
 * Defines module metadata, route prefixes, database tables, sidebar menu items,
 * and permission category metadata for the User Profile & Security module.
 */
return [
    'key'            => 'profile',
    'name'           => 'Profile',
    'isCore'         => true,
    'title'          => lang('Profile.manifest.title'),
    'description'    => lang('Profile.manifest.description'),
    'installVersion' => '1.0.0',
    'version'        => '1.0.0',
    'icon'           => 'pi pi-user',
    'color'          => 'purple',
    'routePrefixes'  => [
        'profile',
    ],
    'tables' => [
        'profiles',
        'user_email_verifications',
        'user_devices',
    ],
    'menus' => [
        [
            'header' => lang('Profile.manifest.menu_header'),
            'items'  => [
                ['title' => lang('Profile.manifest.menu_item'), 'path' => '/profile', 'icon' => 'pi pi-user', 'perm' => 'profile.access'],
            ],
        ],
    ],
    'auth' => [
        'categories' => [
            'profile' => ['label' => lang('Profile.manifest.cat_label'), 'icon' => 'pi pi-user'],
        ],
    ],
];
