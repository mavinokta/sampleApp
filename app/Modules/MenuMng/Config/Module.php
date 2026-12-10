<?php

declare(strict_types=1);

use Modules\MenuMng\Database\Seeds\MenuMngInitSeeder;

/**
 * MenuMng Module Manifest (`app/Modules/MenuMng/Config/Module.php`).
 *
 * Defines module metadata, initial seeder, route prefixes, database tables,
 * sidebar menu items, and permission categories for the Menu & Language Manager module.
 */
return [
    'key'            => 'menumng',
    'name'           => 'MenuMng',
    'isCore'         => true,
    'title'          => lang('MenuMng.manifest.title'),
    'description'    => lang('MenuMng.manifest.description'),
    'installVersion' => '1.0.0',
    'version'        => '1.0.0',
    'icon'           => 'pi pi-bars',
    'color'          => 'sky',
    'seeder'         => MenuMngInitSeeder::class,
    'routePrefixes'  => [
        'menumng',
        'menulangmng',
    ],
    'tables' => [
        'shield_menu_items',
    ],
    'menus' => [
        [
            'header' => lang('MenuMng.manifest.menu_header'),
            'items'  => [
                ['title' => lang('MenuMng.manifest.menu_item'), 'path' => '/menumng', 'icon' => 'pi pi-list', 'perm' => 'menu.access'],
                ['title' => lang('MenuMng.manifest.menu_lang_item'), 'path' => '/menulangmng', 'icon' => 'pi pi-globe', 'perm' => 'menu.access'],
            ],
        ],
    ],
    'auth' => [
        'categories' => [
            'menu' => ['label' => lang('MenuMng.manifest.cat_menu'), 'icon' => 'pi pi-bars'],
        ],
    ],
];
