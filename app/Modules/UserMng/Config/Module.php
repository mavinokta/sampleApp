<?php

declare(strict_types=1);

/**
 * UserMng Module Manifest (`app/Modules/UserMng/Config/Module.php`).
 *
 * Defines module metadata, route prefixes, database tables, sidebar menu items,
 * and permission category metadata for the User Management module.
 */
return [
    'key'            => 'usermng',
    'name'           => 'UserMng',
    'isCore'         => true,
    'title'          => lang('UserMng.manifest.title'),
    'description'    => lang('UserMng.manifest.description'),
    'installVersion' => '1.0.0',
    'version'        => '1.0.0',
    'icon'           => 'pi pi-users',
    'color'          => 'brand',
    'routePrefixes'  => [
        'usermng',
    ],
    'tables' => [],
    'menus' => [
        [
            'header' => lang('UserMng.manifest.menu_header'),
            'items'  => [
                ['title' => lang('UserMng.manifest.menu_item'), 'path' => '/usermng', 'icon' => 'pi pi-users', 'perm' => 'usermng.access'],
            ],
        ],
    ],
    'auth' => [
        'categories' => [
            'usermng' => ['label' => lang('UserMng.manifest.cat_label'), 'icon' => 'pi pi-users'],
        ],
    ],
];
