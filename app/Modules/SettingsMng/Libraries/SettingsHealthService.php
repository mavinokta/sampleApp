<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

use CodeIgniter\CodeIgniter;
use Config\Database;

/**
 * SettingsHealthService (`app/Modules/SettingsMng/Libraries/SettingsHealthService.php`)
 *
 * Provides read-only server, database, directory permission, and OWASP filter
 * health metrics for the Central Site Settings diagnostics panel.
 */
final class SettingsHealthService
{
    /**
     * Collects runtime server, database, directory permission, and OWASP security filter health metrics.
     *
     * @return array<string, mixed>
     */
    public function getSystemHealthData(): array
    {
        $dbMetrics     = $this->getDatabaseHealthMetrics();
        $filtersConfig = config('Filters');

        $freeBytes  = (float) (@disk_free_space(FCPATH) ?: 0);
        $totalBytes = (float) (@disk_total_space(FCPATH) ?: 0);

        return [
            'phpVersion'    => PHP_VERSION,
            'ciVersion'     => CodeIgniter::CI_VERSION,
            'environment'   => ENVIRONMENT,
            'memoryLimit'   => (string) (ini_get('memory_limit') ?: '-'),
            'uploadMaxSize' => (string) (ini_get('upload_max_filesize') ?: '-'),
            'dbDriver'      => $dbMetrics['dbDriver'],
            'dbVersion'     => $dbMetrics['dbVersion'],
            'tableCount'    => $dbMetrics['tableCount'],
            'cacheHandler'  => (string) (config('Cache')->handler ?? 'file'),
            'cacheSizeKb'   => $this->getDirectorySizeKb(WRITEPATH . 'cache'),
            'logsSizeKb'    => $this->getDirectorySizeKb(WRITEPATH . 'logs'),
            'diskFreeGb'    => $freeBytes > 0 ? round($freeBytes / 1073741824, 1) : 0,
            'diskTotalGb'   => $totalBytes > 0 ? round($totalBytes / 1073741824, 1) : 0,
            'checks'        => [
                'gd_webp'          => extension_loaded('gd') && function_exists('imagewebp'),
                'extensions'       => extension_loaded('mbstring') && extension_loaded('intl') && extension_loaded('curl') && extension_loaded('openssl'),
                'writable_cache'   => is_dir(WRITEPATH . 'cache') && is_writable(WRITEPATH . 'cache'),
                'writable_logs'    => is_dir(WRITEPATH . 'logs') && is_writable(WRITEPATH . 'logs'),
                'writable_uploads' => is_dir(FCPATH . 'uploads') ? is_writable(FCPATH . 'uploads') : is_writable(FCPATH),
                'csrf'             => isset($filtersConfig->aliases['csrf']),
                'throttle'         => isset($filtersConfig->aliases['throttle']) && in_array('throttle', $filtersConfig->methods['POST'] ?? [], true),
                'invalidchars'     => in_array('invalidchars', array_merge($filtersConfig->required['before'] ?? [], $filtersConfig->globals['before'] ?? []), true),
                'secureheaders'    => in_array('secureheaders', array_merge($filtersConfig->required['after'] ?? [], $filtersConfig->globals['after'] ?? []), true),
                'opcache'          => $this->isOpcacheEnabled(),
            ],
        ];
    }

    /**
     * Returns database driver, version, and table count metrics for the System Settings health panel.
     *
     * @return array{dbDriver: string, dbVersion: string, tableCount: int}
     */
    public function getDatabaseHealthMetrics(): array
    {
        $db = Database::connect();

        return [
            'dbDriver'   => (string) $db->DBDriver,
            'dbVersion'  => (string) $db->getVersion(),
            'tableCount' => count($db->listTables()),
        ];
    }

    /**
     * Checks whether PHP OPcache bytecode acceleration is currently enabled.
     *
     * @return bool
     */
    public function isOpcacheEnabled(): bool
    {
        $status = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;

        return is_array($status) && ! empty($status['opcache_enabled']);
    }

    /**
     * Calculates total file storage footprint inside a directory in kilobytes.
     *
     * @param string $dirPath Absolute target directory path
     *
     * @return float Directory size in KB rounded to 1 decimal place
     */
    public function getDirectorySizeKb(string $dirPath): float
    {
        $cleanDir = rtrim($dirPath, '/\\');
        if (! is_dir($cleanDir)) {
            return 0.0;
        }

        $totalBytes = 0;
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($cleanDir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $totalBytes += (int) $file->getSize();
                }
            }
        } catch (\Throwable $e) {
            return 0.0;
        }

        return round($totalBytes / 1024, 1);
    }
}
