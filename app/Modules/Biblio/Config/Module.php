<?php

declare(strict_types=1);

use Modules\Biblio\Controllers\BiblioTabDashboardController;
use Modules\Biblio\Controllers\BiblioTabProfileController;
use Modules\Biblio\Database\Seeds\BiblioDemoSeeder;

/**
 * Biblio Module Manifest (`app/Modules/Biblio/Config/Module.php`)
 *
 * Defines module metadata, database tables, sidebar navigation menus, landing theme
 * configuration, permission categories, and dashboard/profile/settings tabs for
 * Plug-and-Play discovery (`ModuleMng`, `MenuMng`, `SettingsMng`, `Profile`, `UserMng`).
 * All user-facing labels are resolved via `lang('BiblioSystem.manifest.*')` and `lang('BiblioAddTabs.*')`.
 */
return [
    'key'            => 'biblio',
    'name'           => 'Biblio',
    'isCore'         => false,
    'title'          => lang('BiblioSystem.manifest.title'),
    'description'    => lang('BiblioSystem.manifest.description'),
    'installVersion' => '1.0.0',
    'version'        => '1.2.0',
    'icon'           => 'pi pi-book',
    'color'          => 'sky',
    'seeder'         => BiblioDemoSeeder::class,
    'routePrefixes'  => [
        'bibliobook',
        'biblioauthor',
        'bibliocategory',
        'bibliosystem',
        'api/v1/biblio',
    ],
    'tables' => [
        'biblio_books',
        'biblio_book_images',
        'biblio_singing_days',
        'biblio_authors',
        'biblio_categories',
        'biblio_user_profiles',
    ],
    'menus' => [
        [
            'header' => lang('BiblioSystem.manifest.menu_header'),
            'items'  => [
                ['title' => lang('BiblioSystem.manifest.menu_books'), 'path' => '/bibliobook', 'icon' => 'pi pi-book', 'perm' => 'book.access'],
                ['title' => lang('BiblioSystem.manifest.menu_authors'), 'path' => '/biblioauthor', 'icon' => 'pi pi-user-edit', 'perm' => 'author.access'],
                ['title' => lang('BiblioSystem.manifest.menu_categories'), 'path' => '/bibliocategory', 'icon' => 'pi pi-tags', 'perm' => 'category.access'],
                ['title' => lang('BiblioSystem.manifest.menu_logs'), 'path' => '/bibliosystem/logs', 'icon' => 'pi pi-history', 'perm' => 'admin.access'],
                ['title' => lang('BiblioSystem.manifest.menu_trash'), 'path' => '/bibliosystem/trash', 'icon' => 'pi pi-trash', 'perm' => 'admin.access'],
            ],
        ],
    ],
    'landing' => [
        'key'            => 'biblio',
        'label'          => lang('BiblioSystem.manifest.landing_label'),
        'shortTitle'     => lang('BiblioSystem.manifest.landing_short_title'),
        'badge'          => lang('BiblioSystem.manifest.landing_badge'),
        'description'    => lang('BiblioSystem.manifest.landing_desc'),
        'siteTitle'      => 'Biblio',
        'siteSlogan'     => lang('BiblioSystem.manifest.landing_slogan'),
        'view'           => 'Modules\Biblio\Views\biblio\landing\index',
        'logoView'       => 'Modules\Biblio\Views\biblio\landing\logo',
        'domainKeywords' => ['biblio', 'library'],
        'color'          => 'sky',
    ],
    'auth'    => [
        'categories' => [
            'book'     => ['label' => lang('BiblioSystem.manifest.cat_book'), 'icon' => 'pi pi-book'],
            'author'   => ['label' => lang('BiblioSystem.manifest.cat_author'), 'icon' => 'pi pi-pencil'],
            'category' => ['label' => lang('BiblioSystem.manifest.cat_category'), 'icon' => 'pi pi-bookmark'],
        ],
    ],
    'dashboardTabs' => [
        [
            'key'          => 'biblio_dashboard',
            'title'        => lang('BiblioAddTabs.dashboard_tab.title'),
            'subtitle'     => lang('BiblioAddTabs.dashboard_tab.subtitle'),
            'icon'         => 'pi pi-book',
            'badge'        => lang('BiblioAddTabs.dashboard_tab.badge'),
            'permission'   => 'book.access',
            'handler'      => BiblioTabDashboardController::class,
            'view'         => 'Modules\Biblio\Views\addtabs\dashboard\index',
            'vueComponent' => 'BiblioTabDashboard',
        ],
    ],
    'profileTabs' => [
        [
            'key'          => 'biblio_reader',
            'title'        => lang('BiblioAddTabs.profile_tab.title'),
            'subtitle'     => lang('BiblioAddTabs.profile_tab.subtitle'),
            'icon'         => 'pi pi-book',
            'scopes'       => ['profile', 'usermng'],
            'handler'      => BiblioTabProfileController::class,
            'view'         => 'Modules\Biblio\Views\addtabs\profile\index',
            'vueComponent' => 'BiblioTabProfile',
        ],
    ],
    'settingsTabs' => [
        [
            'key'      => 'biblio_settings',
            'title'    => lang('BiblioAddTabs.settings_tab.title'),
            'subtitle' => lang('BiblioAddTabs.settings_tab.subtitle'),
            'icon'     => 'pi pi-book',
            'badge'    => lang('BiblioAddTabs.settings_tab.badge'),
            'fields'   => [
                [
                    'name'       => 'defaultPerPage',
                    'settingKey' => 'Biblio.defaultPerPage',
                    'label'      => lang('BiblioAddTabs.settings_tab.per_page_label'),
                    'type'       => 'select',
                    'default'    => '10',
                    'rules'      => 'permit_empty|in_list[10,15,20,50,100]',
                    'options'    => [
                        ['value' => '10', 'label' => lang('BiblioAddTabs.settings_tab.opt_10_records')],
                        ['value' => '15', 'label' => lang('BiblioAddTabs.settings_tab.opt_15_records')],
                        ['value' => '20', 'label' => lang('BiblioAddTabs.settings_tab.opt_20_records')],
                        ['value' => '50', 'label' => lang('BiblioAddTabs.settings_tab.opt_50_records')],
                        ['value' => '100', 'label' => lang('BiblioAddTabs.settings_tab.opt_100_records')],
                    ],
                ],
                [
                    'name'        => 'logRetentionDays',
                    'settingKey'  => 'Biblio.logRetentionDays',
                    'label'       => lang('BiblioAddTabs.settings_tab.log_retention_label'),
                    'type'        => 'text',
                    'default'     => '90',
                    'rules'       => 'permit_empty|is_natural_no_zero|greater_than_equal_to[1]|less_than_equal_to[3650]',
                    'placeholder' => lang('BiblioAddTabs.settings_tab.log_retention_ph'),
                ],
                [
                    'name'        => 'enablePublicCatalog',
                    'settingKey'  => 'Biblio.enablePublicCatalog',
                    'label'       => lang('BiblioAddTabs.settings_tab.public_cat_label'),
                    'description' => lang('BiblioAddTabs.settings_tab.public_cat_desc'),
                    'type'        => 'switch',
                    'default'     => true,
                    'rules'       => 'permit_empty|in_list[0,1,true,false]',
                ],
            ],
        ],
    ],
];
