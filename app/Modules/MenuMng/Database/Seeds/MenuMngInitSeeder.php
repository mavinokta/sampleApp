<?php

declare(strict_types=1);

namespace Modules\MenuMng\Database\Seeds;

use CodeIgniter\Database\Seeder;
use Modules\MenuMng\Models\MenuModel;
use Modules\ModuleMng\Libraries\ModuleManager;

/**
 * MenuMngInitSeeder
 *
 * Seeds the default sidebar menu hierarchy (`User Management`, `Settings`, etc.) and installed
 * module menu groups on a fresh installation, populates multi-language (`TR`, `EN`, `DE`)
 * `title_lang` translations for all menu items, and initializes the `MenuMng.languages`
 * setting. Leaves existing menu trees untouched if the table is not empty. Invoked during
 * module installation (`ModuleSyncSetupLibrary`) and initial core module registration (`ModuleManager`).
 */
final class MenuMngInitSeeder extends Seeder
{
    /**
     * Executes the sidebar menu initialization seeder.
     *
     * @return void
     */
    public function run(): void
    {
        if (! $this->db->tableExists('shield_menu_items')) {
            return;
        }

        $menuModel = new MenuModel($this->db);
        $this->db->transBegin();
        try {
            if ((int) $this->db->table('shield_menu_items')->countAllResults() === 0) {
                $menuModel->syncModuleMenuGroups($this->coreStructure());

                foreach (ModuleManager::getInstalledModules() as $mod) {
                    if (! empty($mod['menus']) && is_array($mod['menus'])) {
                        $menuModel->syncModuleMenuGroups($mod['menus']);
                    }
                }

                MenuModel::clearCache();
            }

            $menuModel->ensureMenuTranslationsPopulated();

            $settingsTable = (string) (config('Settings')->database['table'] ?? 'settings');
            if ($this->db->tableExists($settingsTable) && function_exists('setting') && setting('MenuMng.languages') === null) {
                $langs = $menuModel->getMenuLanguages(false);
                if (! empty($langs)) {
                    $menuModel->saveMenuLanguages($langs);
                }
            }

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                log_message('error', '[MenuMngInitSeeder::run] Transaction rolled back due to database error.');

                return;
            }

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', '[MenuMngInitSeeder::run] ' . $e->getMessage());
        }
    }

    /**
     * Returns the default core sidebar menu groups.
     *
     * @return list<array{header: string, items: list<array{title: string, path: string, icon: string, perm: string|null}>}>
     */
    private function coreStructure(): array
    {
        return [
            [
                'header' => lang('MenuMng.seed.header_home'),
                'items'  => [
                    ['title' => lang('MenuMng.seed.item_dashboard'), 'path' => '/', 'icon' => 'pi pi-th-large', 'perm' => null],
                ],
            ],
            [
                'header' => lang('MenuMng.seed.header_usermng'),
                'items'  => [
                    ['title' => lang('MenuMng.seed.item_users'), 'path' => '/usermng', 'icon' => 'pi pi-users', 'perm' => 'usermng.access'],
                    ['title' => lang('MenuMng.seed.item_roles'), 'path' => '/rolemng', 'icon' => 'pi pi-shield', 'perm' => 'rolemng.access'],
                ],
            ],
            [
                'header' => lang('MenuMng.seed.header_settings'),
                'items'  => [
                    ['title' => lang('MenuMng.seed.item_settings'), 'path' => '/settings', 'icon' => 'pi pi-sliders-h', 'perm' => 'settings.access'],
                    ['title' => lang('MenuMng.seed.item_modules'), 'path' => '/modulemng', 'icon' => 'pi pi-box', 'perm' => 'modulemng.access'],
                    ['title' => lang('MenuMng.seed.item_menus'), 'path' => '/menumng', 'icon' => 'pi pi-bars', 'perm' => 'menu.access'],
                    ['title' => lang('MenuMng.seed.item_menulang'), 'path' => '/menulangmng', 'icon' => 'pi pi-globe', 'perm' => 'menu.access'],
                    ['title' => lang('MenuMng.seed.item_legal'), 'path' => '/legalmng', 'icon' => 'pi pi-shield', 'perm' => 'legalmng.access'],
                ],
            ],
        ];
    }
}
