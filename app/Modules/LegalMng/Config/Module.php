<?php

declare(strict_types=1);

use Modules\LegalMng\Database\Seeds\LegalInitSeeder;

/**
 * LegalMng Module Manifest (`app/Modules/LegalMng/Config/Module.php`).
 *
 * Defines module metadata, initial seeder, route prefixes, database tables,
 * sidebar menu items, and permission category metadata for the Legal Texts module.
 */
return [
    'key'            => 'legalmng',
    'name'           => 'LegalMng',
    'isCore'         => true,
    'title'          => lang('LegalMng.manifest.title'),
    'description'    => lang('LegalMng.manifest.description'),
    'installVersion' => '1.0.0',
    'version'        => '1.0.0',
    'icon'           => 'pi pi-shield',
    'color'          => 'indigo',
    'seeder'         => LegalInitSeeder::class,
    'routePrefixes'  => [
        'legalmng',
        'legal',
    ],
    'tables' => [
        'legalpages',
    ],
    'menus' => [
        [
            'header' => lang('LegalMng.manifest.menu_header'),
            'items'  => [
                [
                    'title' => lang('LegalMng.manifest.menu_item'),
                    'path'  => '/legalmng',
                    'icon'  => 'pi pi-shield',
                    'perm'  => 'legalmng.access',
                ],
            ],
        ],
    ],
    'auth' => [
        'categories' => [
            'legalmng' => ['label' => lang('LegalMng.manifest.cat_title'), 'icon' => 'pi pi-shield'],
        ],
    ],
];
