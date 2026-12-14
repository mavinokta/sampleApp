<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Modules\ModuleMng\Libraries\ModuleManager;

/**
 * ModuleSelfTestAll Command (`php spark module:selftest-all`)
 *
 * Dynamically discovers `:selftest` commands of all active installed modules alongside
 * the `ci4:audit` official guide audit, executes them in a single pass, and prints
 * a summary table report.
 */
final class ModuleSelfTestAll extends BaseCommand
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
    protected $name = 'module:selftest-all';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Dynamically discovers and runs all active module :selftest suites alongside ci4:audit.';

    /**
     * Spark command usage syntax.
     *
     * @var string
     */
    protected $usage = 'module:selftest-all';

    /**
     * Runs all dynamically discovered module self-tests and the CI4 guide audit.
     *
     * @param array<int|string, string|null> $params CLI parameters
     *
     * @return int Exit status code
     */
    public function run(array $params): int
    {
        $commandsToRun = $this->discoverSelfTestCommands();

        CLI::write('================================================================================', 'cyan');
        CLI::write('  CI4SHIELD — TÜM MODÜLLER & ÇEKİRDEK ÖZ-DENETİM PAKETİ (module:selftest-all)', 'cyan');
        CLI::write('================================================================================', 'cyan');

        $summaryRows   = [];
        $passedCount   = 0;
        $failedCount   = 0;
        $totalStart    = microtime(true);
        $origRequest   = service('request');
        $origAppLocale = (string) service('language')->getLocale();
        $origPhpLocale = class_exists(\Locale::class) ? \Locale::getDefault() : 'en';

        foreach ($commandsToRun as $cmd => $label) {
            $t0       = microtime(true);
            $exitCode = EXIT_SUCCESS;

            try {
                $result = $this->call($cmd);
                if (is_int($result) && $result !== EXIT_SUCCESS) {
                    $exitCode = $result;
                }
            } catch (\Throwable $e) {
                $exitCode = EXIT_ERROR;
                CLI::error("  [HATA] {$cmd}: " . $e->getMessage());
            } finally {
                \Config\Services::injectMock('request', $origRequest);
                \Config\Services::resetSingle('validation');
                \Config\Services::resetSingle('renderer');
                \Config\Services::resetSingle('security');
                \Config\Services::resetSingle('response');
                \Config\Services::resetSingle('csp');
                if ($origAppLocale !== '') {
                    service('language')->setLocale($origAppLocale);
                }
                if (class_exists(\Locale::class)) {
                    \Locale::setDefault($origPhpLocale);
                }
                if (class_exists(\Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::class)) {
                    \Modules\ThemeMng\Libraries\PublicLayoutContextLibrary::clearCache();
                }
            }

            $elapsedMs = (microtime(true) - $t0) * 1000;
            $isOk      = ($exitCode === EXIT_SUCCESS);

            if ($isOk) {
                $passedCount++;
            } else {
                $failedCount++;
            }

            $summaryRows[] = [
                $cmd,
                $label,
                $isOk ? 'BAŞARILI (PASS)' : 'BAŞARISIZ (FAIL)',
                sprintf('%.1f ms', $elapsedMs),
            ];
        }

        $totalMs = (microtime(true) - $totalStart) * 1000;

        CLI::newLine();
        CLI::write('================================================================================', 'cyan');
        CLI::write('  GENEL ÖZ-DENETİM ÖZET TABLOSU (' . count($commandsToRun) . ' Test Paketi)', 'cyan');
        CLI::write('================================================================================', 'cyan');
        CLI::table($summaryRows, ['Komut', 'Modül / Kapsam', 'Durum', 'Süre']);

        if ($failedCount === 0) {
            CLI::write(
                sprintf('✔ SONUÇ: %d/%d TÜM MODÜL VE ÇEKİRDEK DENETİMLERİ BAŞARIYLA GEÇTİ! (Toplam: %.0f ms)', $passedCount, count($commandsToRun), $totalMs),
                'green'
            );

            return EXIT_SUCCESS;
        }

        CLI::write(
            sprintf('✖ SONUÇ: %d başarılı, %d başarısız!', $passedCount, $failedCount),
            'red'
        );

        return EXIT_ERROR;
    }

    /**
     * Discovers `:selftest` commands for all active installed modules via `ModuleManager`.
     * Always places `ci4:audit` first, followed by active modules sorted alphabetically by key.
     *
     * @return array<string, string> Map of Spark command name => human-readable description
     */
    private function discoverSelfTestCommands(): array
    {
        $commands = [
            'ci4:audit' => 'Resmi CI4 User Guide & Çekirdek Kilit Denetimi',
        ];

        $registeredCommands = $this->commands->getCommands();
        $installedModules   = ModuleManager::getInstalledModules();
        ksort($installedModules);

        foreach ($installedModules as $key => $mod) {
            $folder = (string) ($mod['folder'] ?? ucfirst((string) $key));
            $title  = (string) ($mod['title'] ?? $folder);
            $prefix = 'Modules\\' . $folder . '\\Commands\\';

            foreach ($registeredCommands as $cmdName => $meta) {
                $className = (string) ($meta['class'] ?? '');
                if (
                    str_starts_with($className, $prefix)
                    && str_ends_with((string) $cmdName, ':selftest')
                    && ! isset($commands[$cmdName])
                ) {
                    $commands[(string) $cmdName] = sprintf('%s (%s)', $folder, $title);
                }
            }
        }

        return $commands;
    }
}
