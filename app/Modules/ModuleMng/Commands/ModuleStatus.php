<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Commands;

use Modules\ModuleMng\Libraries\ModuleManager;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * ModuleStatus Command (`php spark module:status`)
 *
 * Lists installation, enabled/disabled, and database table readiness states for all modules.
 */
final class ModuleStatus extends BaseCommand
{
    /**
     * Spark command group.
     *
     * @var string
     */
    protected $group = 'Modules';

    /**
     * Spark command name.
     *
     * @var string
     */
    protected $name = 'module:status';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Lists installation, activation, and database table readiness states for all modules.';

    /**
     * Spark command usage syntax.
     *
     * @var string
     */
    protected $usage = 'module:status [enable|disable|install|uninstall|sync] [module_key]';

    /**
     * Runs module lifecycle actions or prints the module status table.
     *
     * @param array<int|string, string|null> $params CLI parameters
     *
     * @return int `EXIT_SUCCESS` when completed
     */
    public function run(array $params): int
    {
        $action    = strtolower(trim((string) ($params[0] ?? '')));
        $moduleKey = strtolower(trim((string) ($params[1] ?? '')));

        if (in_array($action, ['enable', 'disable'], true) && $moduleKey !== '') {
            $res = ModuleManager::setModuleEnabled($moduleKey, $action === 'enable');
            if ($res['success']) {
                CLI::write('✔ ' . $res['message'], 'green');
            } else {
                CLI::error('✖ ' . $res['message']);
            }
            CLI::newLine();
        } elseif ($action === 'install' && $moduleKey !== '') {
            $res = ModuleManager::installModule($moduleKey);
            if ($res['success']) {
                CLI::write('✔ ' . $res['message'], 'green');
            } else {
                CLI::error('✖ ' . $res['message']);
            }
            CLI::newLine();
        } elseif ($action === 'uninstall' && $moduleKey !== '') {
            $purge = in_array('--purge', $params, true) || CLI::getOption('purge') !== null;
            $res   = ModuleManager::uninstallModule($moduleKey, $purge);
            if ($res['success']) {
                CLI::write('✔ ' . $res['message'], 'green');
            } else {
                CLI::error('✖ ' . $res['message']);
            }
            CLI::newLine();
        } elseif ($action === 'sync' && $moduleKey !== '') {
            $res = ModuleManager::syncModuleSetup($moduleKey);
            if ($res['success']) {
                CLI::write('✔ ' . $res['message'], 'green');
            } else {
                CLI::error('✖ ' . $res['message']);
            }
            CLI::newLine();
        }

        $modules = ModuleManager::getInstalledModulesWithStatus();

        $thead = ['Anahtar (Key)', 'Modül Başlığı', 'Tür', 'Durum', 'Veritabanı Tabloları', 'Sürüm'];
        $tbody = [];

        foreach ($modules as $key => $mod) {
            $isCore    = ! empty($mod['isCore']);
            $installed = ($mod['installed'] ?? true) !== false;
            $enabled   = ! empty($mod['enabled']);
            $dbStatus  = $mod['dbStatus'] ?? [];
            $instCnt   = (int) ($dbStatus['installedTables'] ?? 0);
            $totCnt    = (int) ($dbStatus['totalTables'] ?? 0);
            $dbReady   = ! empty($dbStatus['ready']);

            $statusText = 'KURULMAMIŞ (Hazır)';
            if ($installed) {
                $statusText = $enabled ? 'AKTİF' : 'PASİF (Devre Dışı)';
            }

            $tbody[] = [
                $key,
                (string) ($mod['title'] ?? $mod['name'] ?? $key),
                $isCore ? 'ÇEKİRDEK (Core)' : 'İsteğe Bağlı',
                $statusText,
                "{$instCnt}/{$totCnt} Tablo " . ($dbReady ? '(Hazır)' : '(Eksik Var)'),
                'v' . ($mod['version'] ?? '1.0.0'),
            ];
        }

        CLI::write('================================================================================', 'cyan');
        CLI::write('  CI4SHIELD — TAK-ÇIKAR (PLUG & PLAY) MODÜL MERKEZİ DURUM RAPORU', 'cyan');
        CLI::write('================================================================================', 'cyan');
        CLI::table($tbody, $thead);
        CLI::write('İpucu: Modül aç/kapat: `php spark module:status enable|disable {key}` | Kur/Kaldır/Sıfırla: `php spark module:status install|uninstall|sync {key}`', 'yellow');

        return EXIT_SUCCESS;
    }
}
