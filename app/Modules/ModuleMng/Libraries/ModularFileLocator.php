<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

use CodeIgniter\Autoloader\FileLocator;

/**
 * Extends CodeIgniter's native FileLocator so that:
 * 1. Non-namespaced view() and $this->include() calls automatically discover files
 *    inside app/Modules/{ModuleName}/Views/
 * 2. Disabled or uninstalled modules (tracked via `systemmodules`) have their
 *    `Config/Routes.php`, `Config/Events.php`, and `Config/Registrar.php`
 *    skipped automatically during namespace discovery.
 */
final class ModularFileLocator extends FileLocator
{
    /**
     * Checks the main app/ folder first; if not found, searches all
     * registered PSR-4 module directories (app/Modules/*).
     *
     * @param string                $file
     * @param non-empty-string|null $folder
     *
     * @return false|string
     */
    protected function legacyLocate(string $file, ?string $folder = null)
    {
        $located = parent::legacyLocate($file, $folder);
        if ($located !== false) {
            return $located;
        }

        $searchPath = $folder === null ? $file : $folder . '/' . $file;
        $found      = $this->search($searchPath, '');

        return $found[0] ?? false;
    }

    /**
     * Searches through all defined namespaces for a file, filtering out
     * `Config/{Routes,Events,Registrar}.php` belonging to modules
     * that are currently disabled or uninstalled via ModuleManager.
     * (`Config/Services.php` is excluded to avoid re-entrant `BaseService` discovery.)
     *
     * @param string $path
     * @param string $ext
     * @param bool   $prioritizeApp
     *
     * @return list<non-empty-string>
     */
    public function search(string $path, string $ext = 'php', bool $prioritizeApp = true): array
    {
        $found = parent::search($path, $ext, $prioritizeApp);

        $normalizedQuery = str_replace('\\', '/', trim($path, '/\\'));
        $isolatedConfigs = [
            'Config/Routes', 'Config/Routes.php',
            'Config/Events', 'Config/Events.php',
            'Config/Registrar', 'Config/Registrar.php',
        ];
        if (in_array($normalizedQuery, $isolatedConfigs, true)) {
            $modulesBase = realpath(APPPATH . 'Modules');
            if ($modulesBase !== false) {
                $normBase = rtrim(str_replace('\\', '/', $modulesBase), '/') . '/';
                $isWin    = DIRECTORY_SEPARATOR === '\\';
                $cmpBase  = $isWin ? strtolower($normBase) : $normBase;
                $found    = array_values(array_filter($found, static function (string $filePath) use ($cmpBase, $isWin): bool {
                    $normPath = str_replace('\\', '/', $filePath);
                    $cmpPath  = $isWin ? strtolower($normPath) : $normPath;
                    if (str_starts_with($cmpPath, $cmpBase)) {
                        $rel       = substr($normPath, strlen($cmpBase));
                        $parts     = explode('/', $rel);
                        $modFolder = $parts[0] ?? '';
                        if ($modFolder !== '' && class_exists(ModuleManager::class)) {
                            return ModuleManager::isModuleFolderEnabled($modFolder);
                        }
                    }

                    return true;
                }));
            }
        }

        return $found;
    }
}
