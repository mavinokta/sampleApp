<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Modules\ModuleMng\Libraries\ModuleScaffoldTemplateLibrary;

/**
 * ModuleMake Command (`php spark module:make`)
 *
 * Scaffolds a 100% isolated Dual-Engine (HTML + Vue 3 MPA) module skeleton under `app/Modules/{ModuleName}`
 * conforming to the Official CodeIgniter 4 User Guide and all `ci4:audit` checks.
 */
final class ModuleMake extends BaseCommand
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
    protected $name = 'module:make';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Scaffolds a 100% isolated Dual-Engine (HTML + Vue 3 MPA) module skeleton under app/Modules/{ModuleName}.';

    /**
     * Spark command usage syntax.
     *
     * @var string
     */
    protected $usage = 'module:make [ModuleName]';

    /**
     * Command-line arguments description for `php spark help module:make`.
     *
     * @var array<string, string>
     */
    protected $arguments = [
        'ModuleName' => 'PascalCase module directory and namespace name (2-40 alphanumeric characters, e.g. Invoice).',
    ];

    /**
     * Generates the module directory structure and boilerplate files.
     *
     * @param array<int|string, string|null> $params CLI parameters
     *
     * @return int `EXIT_SUCCESS` when scaffolded, `EXIT_ERROR` on invalid input or existing directory
     */
    public function run(array $params): int
    {
        $rawName = trim((string) ($params[0] ?? ''));
        if ($rawName === '') {
            $rawName = (string) CLI::prompt('Module Name (PascalCase, e.g. Invoice, Crm, Blog)');
        }

        $moduleName = ucfirst(preg_replace('/[^a-zA-Z0-9]/', '', $rawName) ?? '');
        if ($moduleName === '' || ! preg_match('/^[A-Z][a-zA-Z0-9]{1,39}$/', $moduleName)) {
            CLI::error('A valid PascalCase module name (starting with a letter, 2-40 alphanumeric characters) is required.');

            return EXIT_ERROR;
        }

        $moduleKey  = strtolower($moduleName);
        $moduleBase = APPPATH . 'Modules' . DIRECTORY_SEPARATOR . $moduleName;

        if (is_dir($moduleBase)) {
            CLI::error("Directory `app/Modules/{$moduleName}` already exists!");

            return EXIT_ERROR;
        }

        // Stateless starter: omit Database/, Models/, Entities/, and Validation/ until tables are added (ci4:audit #21/#22)
        $dirs = [
            $moduleBase . '/Commands',
            $moduleBase . '/Config',
            $moduleBase . '/Controllers',
            $moduleBase . '/Language/tr',
            $moduleBase . '/Language/en',
            $moduleBase . '/Language/de',
            $moduleBase . "/Views/{$moduleKey}/list",
            $moduleBase . '/Frontend/views',
        ];

        foreach ($dirs as $dir) {
            if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
                CLI::error("Could not create module directory: {$dir}");

                return EXIT_ERROR;
            }
        }

        $this->writeModuleFile($moduleBase . '/Config/Module.php', ModuleScaffoldTemplateLibrary::buildManifestSource($moduleName, $moduleKey));
        $this->writeModuleFile($moduleBase . '/Config/Registrar.php', ModuleScaffoldTemplateLibrary::buildRegistrarSource($moduleName, $moduleKey));
        $this->writeModuleFile($moduleBase . '/Config/Routes.php', ModuleScaffoldTemplateLibrary::buildRoutesSource($moduleName, $moduleKey));
        $this->writeModuleFile($moduleBase . "/Language/tr/{$moduleName}.php", ModuleScaffoldTemplateLibrary::buildLanguageTrSource($moduleName, $moduleKey));
        $this->writeModuleFile($moduleBase . "/Language/en/{$moduleName}.php", ModuleScaffoldTemplateLibrary::buildLanguageEnSource($moduleName, $moduleKey));
        $this->writeModuleFile($moduleBase . "/Language/de/{$moduleName}.php", ModuleScaffoldTemplateLibrary::buildLanguageDeSource($moduleName, $moduleKey));
        $this->writeModuleFile($moduleBase . "/Controllers/{$moduleName}Controller.php", ModuleScaffoldTemplateLibrary::buildControllerSource($moduleName, $moduleKey));
        $this->writeModuleFile($moduleBase . "/Views/{$moduleKey}/list/content.php", ModuleScaffoldTemplateLibrary::buildContentPhpSource($moduleName, $moduleKey));
        $this->writeModuleFile($moduleBase . "/Views/{$moduleKey}/list/index.php", ModuleScaffoldTemplateLibrary::buildIndexPhpSource($moduleName));
        $this->writeModuleFile($moduleBase . "/Frontend/views/{$moduleName}List.vue", ModuleScaffoldTemplateLibrary::buildVueListSource($moduleName, $moduleKey));
        $this->writeModuleFile($moduleBase . "/Commands/{$moduleName}SelfTest.php", ModuleScaffoldTemplateLibrary::buildSelfTestSource($moduleName, $moduleKey));
        $this->writeModuleFile($moduleBase . '/README.md', ModuleScaffoldTemplateLibrary::buildReadmeSource($moduleName, $moduleKey));

        CLI::write("Module `app/Modules/{$moduleName}` scaffolded successfully!", 'green');
        CLI::write("  * Route      : /{$moduleKey}", 'cyan');
        CLI::write("  * Manifest   : app/Modules/{$moduleName}/Config/Module.php", 'cyan');
        CLI::write("  * Languages  : app/Modules/{$moduleName}/Language/{tr,en,de}/{$moduleName}.php", 'cyan');
        CLI::write("  * Vue 3 View : app/Modules/{$moduleName}/Frontend/views/{$moduleName}List.vue", 'cyan');
        CLI::write("  * Self-Test  : php spark {$moduleKey}:selftest", 'cyan');

        return EXIT_SUCCESS;
    }

    /**
     * Normalizes line endings to LF and writes a generated module file.
     *
     * @param string $path    Absolute destination path
     * @param string $content Generated file content
     *
     * @return void
     */
    private function writeModuleFile(string $path, string $content): void
    {
        file_put_contents($path, str_replace(["\r\n", "\r"], "\n", rtrim($content)) . "\n");
    }
}
