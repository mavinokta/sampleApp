<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

/**
 * ModuleScaffoldTemplateLibrary — Starter File Templates for `php spark module:make`.
 *
 * Encapsulates isolated Dual-Engine (`HTML + Alpine.js` & `Vue 3 MPA`) boilerplate builders
 * conforming to the Official CI4 User Guide, Shield RBAC standards, and UI Design System cards.
 */
final class ModuleScaffoldTemplateLibrary
{
    /**
     * Builds the `Config/Module.php` manifest source with the required top 9 key order.
     *
     * @param string $moduleName PascalCase module name
     * @param string $moduleKey  Lowercase module key
     *
     * @return string
     */
    public static function buildManifestSource(string $moduleName, string $moduleKey): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

/**
 * {$moduleName} Module Manifest (`app/Modules/{$moduleName}/Config/Module.php`)
 *
 * Defines module metadata, route prefixes, sidebar navigation menus, and permission categories
 * for Plug-and-Play discovery (`ModuleMng`, `MenuMng`, `RoleMng`).
 */
return [
    'key'            => '{$moduleKey}',
    'name'           => '{$moduleName}',
    'isCore'         => false,
    'title'          => lang('{$moduleName}.manifest.title'),
    'description'    => lang('{$moduleName}.manifest.description'),
    'installVersion' => '1.0.0',
    'version'        => '1.0.0',
    'icon'           => 'pi pi-box',
    'color'          => 'sky',
    'routePrefixes'  => [
        '{$moduleKey}',
    ],
    'tables'         => [],
    'menus'          => [
        [
            'header' => lang('{$moduleName}.manifest.menu_header'),
            'items'  => [
                ['title' => lang('{$moduleName}.manifest.menu_list'), 'path' => '/{$moduleKey}', 'icon' => 'pi pi-box', 'perm' => '{$moduleKey}.access'],
            ],
        ],
    ],
    'auth'           => [
        'categories' => [
            '{$moduleKey}' => ['label' => lang('{$moduleName}.manifest.auth_cat'), 'icon' => 'pi pi-box'],
        ],
    ],
];
PHP;
    }

    /**
     * Builds the `Config/Registrar.php` source with `access -> view -> action` permissions.
     *
     * @param string $moduleName PascalCase module name
     * @param string $moduleKey  Lowercase module key
     *
     * @return string
     */
    public static function buildRegistrarSource(string $moduleName, string $moduleKey): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

namespace Modules\\{$moduleName}\\Config;

/**
 * Official CodeIgniter 4 Config Registrar for the {$moduleName} module.
 */
final class Registrar
{
    /**
     * Registers Shield permissions and role matrix entries for the {$moduleName} module.
     *
     * @return array{permissions: array<string, string>, matrix: array<string, list<string>>}
     */
    public static function AuthGroups(): array
    {
        return [
            'permissions' => [
                '{$moduleKey}.access' => lang('{$moduleName}.registrar.{$moduleKey}_access'),
                '{$moduleKey}.view'   => lang('{$moduleName}.registrar.{$moduleKey}_view'),
                '{$moduleKey}.action' => lang('{$moduleName}.registrar.{$moduleKey}_action'),
            ],
            'matrix' => [
                'superadmin' => ['{$moduleKey}.*'],
                'admin'      => ['{$moduleKey}.*'],
            ],
        ];
    }
}
PHP;
    }

    /**
     * Builds the `Config/Routes.php` source with `session`, `csrf`, `custom_permission`, and named `throttle`.
     *
     * @param string $moduleName PascalCase module name
     * @param string $moduleKey  Lowercase module key
     *
     * @return string
     */
    public static function buildRoutesSource(string $moduleName, string $moduleKey): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/**
 * {$moduleName} Module Routes (`app/Modules/{$moduleName}/Config/Routes.php`)
 *
 * @var RouteCollection \$routes
 */
\$routes->group('{$moduleKey}', ['namespace' => 'Modules\\{$moduleName}\\Controllers', 'filter' => ['csrf']], static function (RouteCollection \$routes): void {
    \$routes->get('', '{$moduleName}Controller::index', ['filter' => ['custom_permission:{$moduleKey}.access', 'session', 'throttle:60,60,{$moduleKey}_read']]);
});
PHP;
    }

    /**
     * Builds the Turkish language pack (`Language/tr/{ModuleName}.php`).
     *
     * @param string $moduleName PascalCase module name
     * @param string $moduleKey  Lowercase module key
     *
     * @return string
     */
    public static function buildLanguageTrSource(string $moduleName, string $moduleKey): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

/**
 * {$moduleName} Module — Localization Language File (Turkish - tr)
 *
 * Shared by `lang('{$moduleName}.xxx')` (PHP / HTML) and `useI18n().t('{$moduleName}.xxx')` (Vue 3 SPA).
 */
return [
    // Module manifest metadata
    'manifest' => [
        'title'       => '{$moduleName} Modülü',
        'description' => '{$moduleName} yönetimi için tak-çıkar iş modülü.',
        'menu_header' => '{$moduleName} Yönetimi',
        'menu_list'   => '{$moduleName} Listesi',
        'auth_cat'    => '{$moduleName} Yönetimi',
    ],

    // Shield Registrar permissions
    'registrar' => [
        '{$moduleKey}_access' => '{$moduleName} modülüne erişim yetkisi',
        '{$moduleKey}_view'   => '{$moduleName} kayıt detaylarını görüntüleme yetkisi',
        '{$moduleKey}_action' => '{$moduleName} kayıt ekleme, düzenleme ve silme yetkisi',
    ],

    // Screen strings
    'home'        => 'Ana Sayfa',
    'title'       => '{$moduleName} Modülü',
    'description' => 'Bu modül app/Modules/{$moduleName} altında %100 izole olarak çalışmaktadır.',
];
PHP;
    }

    /**
     * Builds the English language pack (`Language/en/{ModuleName}.php`) matching `tr` key order.
     *
     * @param string $moduleName PascalCase module name
     * @param string $moduleKey  Lowercase module key
     *
     * @return string
     */
    public static function buildLanguageEnSource(string $moduleName, string $moduleKey): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

/**
 * {$moduleName} Module — Localization Language File (English - en)
 *
 * Shared by `lang('{$moduleName}.xxx')` (PHP / HTML) and `useI18n().t('{$moduleName}.xxx')` (Vue 3 SPA).
 */
return [
    // Module manifest metadata
    'manifest' => [
        'title'       => '{$moduleName} Module',
        'description' => 'Plug-and-play business module for {$moduleName} management.',
        'menu_header' => '{$moduleName} Management',
        'menu_list'   => '{$moduleName} List',
        'auth_cat'    => '{$moduleName} Management',
    ],

    // Shield Registrar permissions
    'registrar' => [
        '{$moduleKey}_access' => 'Access permission for {$moduleName} module',
        '{$moduleKey}_view'   => 'View details permission for {$moduleName} records',
        '{$moduleKey}_action' => 'Create, update, and delete permission for {$moduleName} records',
    ],

        // Screen strings
    'home'        => 'Home',
    'title'       => '{$moduleName} Module',
    'description' => 'This module runs 100% isolated under app/Modules/{$moduleName}.',
];
PHP;
    }

    /**
     * Builds the German language pack (`Language/de/{ModuleName}.php`) matching `tr` and `en` key order.
     *
     * @param string $moduleName PascalCase module name
     * @param string $moduleKey  Lowercase module key
     *
     * @return string
     */
    public static function buildLanguageDeSource(string $moduleName, string $moduleKey): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

/**
 * {$moduleName} Module — Localization Language File (German - de)
 *
 * Shared by `lang('{$moduleName}.xxx')` (PHP / HTML) and `useI18n().t('{$moduleName}.xxx')` (Vue 3 SPA).
 */
return [
    // Module manifest metadata
    'manifest' => [
        'title'       => '{$moduleName}-Modul',
        'description' => 'Plug-and-Play-Geschäftsmodul für die {$moduleName}-Verwaltung.',
        'menu_header' => '{$moduleName}-Verwaltung',
        'menu_list'   => '{$moduleName}-Liste',
        'auth_cat'    => '{$moduleName}-Verwaltung',
    ],

    // Shield Registrar permissions
    'registrar' => [
        '{$moduleKey}_access' => 'Zugriffsberechtigung für das {$moduleName}-Modul',
        '{$moduleKey}_view'   => 'Berechtigung zum Anzeigen von {$moduleName}-Datensatzdetails',
        '{$moduleKey}_action' => 'Berechtigung zum Erstellen, Bearbeiten und Löschen von {$moduleName}-Datensätzen',
    ],

    // Screen strings
    'home'        => 'Startseite',
    'title'       => '{$moduleName}-Modul',
    'description' => 'Dieses Modul läuft zu 100 % isoliert unter app/Modules/{$moduleName}.',
];
PHP;
    }

    /**
     * Builds the primary Dual-Engine `Controllers/{ModuleName}Controller.php` source.
     *
     * @param string $moduleName PascalCase module name
     * @param string $moduleKey  Lowercase module key
     *
     * @return string
     */
    public static function buildControllerSource(string $moduleName, string $moduleKey): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

namespace Modules\\{$moduleName}\\Controllers;

use Modules\ThemeMng\Controllers\WebBaseController;

/**
 * {$moduleName}Controller — Primary Dual-Engine controller for the {$moduleName} module.
 */
final class {$moduleName}Controller extends WebBaseController
{
    /**
     * Module view directory name.
     *
     * @var string
     */
    protected string \$viewFolder = '{$moduleKey}';

    /**
     * Sub-view directory name.
     *
     * @var string
     */
    protected string \$subViewFolder = 'list';

    /**
     * Renders the {$moduleName} list screen (HTML + Alpine.js or Vue 3 MPA).
     *
     * @return string
     */
    public function index(): string
    {
        return \$this->render("Modules\\\\{$moduleName}\\\\Views\\\\{\$this->viewFolder}\\\\{\$this->subViewFolder}\\\\index", [
            'viewFolder'    => \$this->viewFolder,
            'subViewFolder' => \$this->subViewFolder,
            'title'         => lang('{$moduleName}.title'),
            'description'   => lang('{$moduleName}.description'),
        ]);
    }
}
PHP;
    }

    /**
     * Builds the Vue 3 SSR hydration bridge (`Views/{moduleKey}/list/content.php`) without duplicate `#app`.
     *
     * @param string $moduleName PascalCase module name
     * @param string $moduleKey  Lowercase module key
     *
     * @return string
     */
    public static function buildContentPhpSource(string $moduleName, string $moduleKey): string
    {
        return <<<PHP
<?php
/**
 * {$moduleName} List View — Vue 3 (MPA) SSR Hydration Bridge
 *
 * Hydrates: `app/Modules/{$moduleName}/Frontend/views/{$moduleName}List.vue`
 *
 * @var \CodeIgniter\View\View \$this
 * @var string|null            \$title
 * @var string|null            \$description
 */
\$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = '{$moduleKey}';
    window.vuePage = 'list';
    window.vueComponent = '{$moduleName}List';
    window.vueData = {
        title: <?= json_encode(\$title ?? lang('{$moduleName}.title'), \$jsonFlags) ?>,
        description: <?= json_encode(\$description ?? lang('{$moduleName}.description'), \$jsonFlags) ?>
    };
</script>
PHP;
    }

    /**
     * Builds the Dual-Engine HTML + Alpine.js list view (`Views/{moduleKey}/list/index.php`).
     *
     * @param string $moduleName PascalCase module name
     *
     * @return string
     */
    public static function buildIndexPhpSource(string $moduleName): string
    {
        return <<<PHP
<?= \$this->extend('Modules\\ThemeMng\\Views\\layout\\tailwind') ?>

<?= \$this->section('title') ?><?= esc(lang('{$moduleName}.title')) ?> - <?= esc(\$siteTitle ?? '') ?><?= \$this->endSection() ?>

<?= \$this->section('content') ?>
<?php
/**
 * {$moduleName} List View — Dual-Engine (HTML + Alpine.js / Vue 3 MPA)
 *
 * Called By: `Modules\\{$moduleName}\\Controllers\\{$moduleName}Controller::index()`
 *
 * @var \CodeIgniter\View\View \$this
 * @var string                 \$viewFolder
 * @var string                 \$subViewFolder
 * @var string|null            \$frontendEngine
 * @var string|null            \$siteTitle
 */
\$currentEngine = session()->get('frontend_engine') ?? (\$frontendEngine ?? 'html');
?>
<?php if (\$currentEngine === 'vue'): ?>
    <?= \$this->include("Modules\\\\{$moduleName}\\\\Views\\\\{\$viewFolder}\\\\{\$subViewFolder}\\\\content"); ?>
<?php else: ?>
    <div class="py-4 space-y-6 font-sans text-ld">
        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <div class="section-icon-box"><i class="pi pi-box text-base"></i></div>
                    <span><?= esc(lang('{$moduleName}.title')) ?></span>
                </h1>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('{$moduleName}.home')) ?></a></li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium"><?= esc(lang('{$moduleName}.title')) ?></li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="card card-body p-5 sm:p-6">
            <h2 class="text-base font-semibold text-ld"><?= esc(lang('{$moduleName}.title')) ?></h2>
            <p class="mt-1.5 text-xs text-muted dark:text-darklink"><?= esc(lang('{$moduleName}.description')) ?></p>
        </div>
    </div>
<?php endif; ?>
<?= \$this->endSection() ?>
PHP;
    }

    /**
     * Builds the Vue 3 (MPA) list component (`Frontend/views/{ModuleName}List.vue`).
     *
     * @param string $moduleName PascalCase module name
     * @param string $moduleKey  Lowercase module key
     *
     * @return string
     */
    public static function buildVueListSource(string $moduleName, string $moduleKey): string
    {
        return <<<VUE
<script setup>
/**
 * {$moduleName}List.vue (Standalone Vue 3 MPA View for {$moduleName})
 *
 * - Backend Route : `GET /{$moduleKey}`
 * - SSR Hydration : `window.vueModule === '{$moduleKey}'`, `window.vueData`
 */
import { ref } from 'vue'
import PageBreadcrumb from '@/components/common/PageBreadcrumb.vue'
import { useI18n } from '@/composables/useI18n'

const { t } = useI18n()
const ssrData = window.vueModule === '{$moduleKey}' && window.vueData && typeof window.vueData === 'object' ? window.vueData : null
if (ssrData !== null) {
  window.vueData = null
  window.vueModule = null
}

const title = ref(ssrData?.title || t('{$moduleName}.title'))
const description = ref(ssrData?.description || t('{$moduleName}.description'))
</script>

<template>
  <div class="py-4 space-y-6">
    <PageBreadcrumb icon="pi pi-box" :pageTitle="title" :items="[{ title }]" />
    <div class="card card-body p-5 sm:p-6">
      <h2 class="text-base font-semibold text-ld">{{ title }}</h2>
      <p class="mt-1.5 text-xs text-muted dark:text-darklink">{{ description }}</p>
    </div>
  </div>
</template>
VUE;
    }

    /**
     * Builds the module self-test CLI command (`Commands/{ModuleName}SelfTest.php`).
     *
     * @param string $moduleName PascalCase module name
     * @param string $moduleKey  Lowercase module key
     *
     * @return string
     */
    public static function buildSelfTestSource(string $moduleName, string $moduleKey): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

namespace Modules\\{$moduleName}\\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use Modules\\{$moduleName}\\Config\\Registrar;

/**
 * {$moduleName}SelfTest Command (`php spark {$moduleKey}:selftest`)
 *
 * Runs read-only architectural, permission, localization, and runtime Dual-Engine DOM
 * verification checks for the {$moduleName} module.
 */
final class {$moduleName}SelfTest extends BaseCommand
{
    /**
     * Spark command group.
     *
     * @var string
     */
    protected \$group = 'Modules';

    /**
     * Spark command name.
     *
     * @var string
     */
    protected \$name = '{$moduleKey}:selftest';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected \$description = 'Runs {$moduleName} integrity, RBAC, i18n, and Dual-Engine DOM self-test checks.';

    /**
     * Spark command usage syntax.
     *
     * @var string
     */
    protected \$usage = '{$moduleKey}:selftest';

    /**
     * Passed check counter.
     *
     * @var int
     */
    private int \$passed = 0;

    /**
     * Failed check counter.
     *
     * @var int
     */
    private int \$failed = 0;

    /**
     * Executes all {$moduleName} module self-test checks.
     *
     * @param array<int|string, string|null> \$params CLI parameters
     *
     * @return int EXIT_SUCCESS when all checks pass, EXIT_ERROR otherwise
     */
    public function run(array \$params): int
    {
        \$this->passed = 0;
        \$this->failed = 0;

        \$modPath  = APPPATH . 'Modules/{$moduleName}/';
        \$manifest = is_file(\$modPath . 'Config/Module.php') ? require \$modPath . 'Config/Module.php' : [];
        \$this->assertCheck(
            is_array(\$manifest) && (\$manifest['key'] ?? '') === '{$moduleKey}' && (\$manifest['icon'] ?? '') === 'pi pi-box',
            '1. Config/Module.php manifest integrity'
        );

        \$reg = Registrar::AuthGroups();
        \$this->assertCheck(
            isset(\$reg['permissions']['{$moduleKey}.access'], \$reg['permissions']['{$moduleKey}.view'], \$reg['permissions']['{$moduleKey}.action']),
            '2. Registrar::AuthGroups() permissions structure'
        );

        \$tr = is_file(\$modPath . 'Language/tr/{$moduleName}.php') ? require \$modPath . 'Language/tr/{$moduleName}.php' : [];
        \$en = is_file(\$modPath . 'Language/en/{$moduleName}.php') ? require \$modPath . 'Language/en/{$moduleName}.php' : [];
        \$de = is_file(\$modPath . 'Language/de/{$moduleName}.php') ? require \$modPath . 'Language/de/{$moduleName}.php' : [];
        \$trKeys = \$this->flattenKeys(\$tr);
        \$this->assertCheck(
            \$tr !== [] && \$trKeys === \$this->flattenKeys(\$en) && \$trKeys === \$this->flattenKeys(\$de),
            '3. TR/EN/DE language file key & order parity'
        );

        \$origReq    = service('request');
        \$prevEngine = session()->get('frontend_engine');
        try {
            Services::injectMock('request', Services::incomingrequest(null, false));
            Services::resetSingle('security');

            session()->set('frontend_engine', 'html');
            \$htmlOut  = view('Modules\\\\{$moduleName}\\\\Views\\\\{$moduleKey}\\\\list\\\\index', [
                'viewFolder' => '{$moduleKey}', 'subViewFolder' => 'list', 'frontendEngine' => 'html', 'siteTitle' => 'Test',
            ], ['saveData' => false]);
            \$htmlResp = clone service('response');
            \$htmlResp->setStatusCode(200)->setBody(\$htmlOut);
            \$trHtml = new TestResponse(\$htmlResp);
            \$htmlOk = \$trHtml->isOK() && \$trHtml->seeElement('#ci4-html-main') && \$trHtml->seeXPath('//meta[@name="' . csrf_header() . '"]');

            session()->set('frontend_engine', 'vue');
            \$vueOut  = view('Modules\\\\{$moduleName}\\\\Views\\\\{$moduleKey}\\\\list\\\\index', [
                'viewFolder' => '{$moduleKey}', 'subViewFolder' => 'list', 'frontendEngine' => 'vue', 'siteTitle' => 'Test',
            ], ['saveData' => false]);
            \$vueResp = clone service('response');
            \$vueResp->setStatusCode(200)->setBody(\$vueOut);
            \$trVue = new TestResponse(\$vueResp);
            \$vueOk = \$trVue->isOK() && \$trVue->seeElement('#app') && \$trVue->dontSeeElement('#ci4-html-main');

            \$this->assertCheck(\$htmlOk && \$vueOk, '4. Runtime Dual-Engine DOM assertions (`TestResponse`)');
        } finally {
            \$prevEngine === null ? session()->remove('frontend_engine') : session()->set('frontend_engine', \$prevEngine);
            Services::injectMock('request', \$origReq);
            Services::resetSingle('validation');
            Services::resetSingle('security');
            Services::resetSingle('renderer');
        }

        return \$this->failed === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }

    /**
     * Records and prints a single self-test assertion result.
     *
     * @param bool   \$ok    Assertion outcome
     * @param string \$label Check description
     *
     * @return void
     */
    private function assertCheck(bool \$ok, string \$label): void
    {
        if (\$ok) {
            \$this->passed++;
            CLI::write("  [PASS] {\$label}", 'green');
        } else {
            \$this->failed++;
            CLI::write("  [FAIL] {\$label}", 'red');
        }
    }

    /**
     * Flattens nested language arrays into ordered dot-notated keys.
     *
     * @param array<string, mixed> \$arr    Language array
     * @param string               \$prefix Key prefix
     *
     * @return list<string>
     */
    private function flattenKeys(array \$arr, string \$prefix = ''): array
    {
        \$keys = [];
        foreach (\$arr as \$k => \$v) {
            \$key = \$prefix === '' ? (string) \$k : \$prefix . '.' . \$k;
            if (is_array(\$v)) {
                \$keys = array_merge(\$keys, \$this->flattenKeys(\$v, \$key));
            } else {
                \$keys[] = \$key;
            }
        }

        return \$keys;
    }
}
PHP;
    }

    /**
     * Builds the starter `README.md` file for the scaffolded module.
     *
     * @param string $moduleName PascalCase module name
     * @param string $moduleKey  Lowercase module key
     *
     * @return string
     */
    public static function buildReadmeSource(string $moduleName, string $moduleKey): string
    {
        return <<<MD
# {$moduleName} Module (`app/Modules/{$moduleName}`)

100% isolated Dual-Engine (`HTML + Alpine.js` & `Vue 3 MPA`) module generated via `php spark module:make {$moduleName}`.

## Directory Map
```text
app/Modules/{$moduleName}/
├── Commands/{$moduleName}SelfTest.php
├── Config/{Module,Registrar,Routes}.php
├── Controllers/{$moduleName}Controller.php
├── Frontend/views/{$moduleName}List.vue
├── Language/{tr,en,de}/{$moduleName}.php
└── Views/{$moduleKey}/list/{index,content}.php
```

## Verification Commands
```bash
npm --prefix frontend run build
php spark {$moduleKey}:selftest
php spark ci4:audit
```
MD;
    }
}
