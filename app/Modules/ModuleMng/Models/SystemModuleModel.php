<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Models;

use CodeIgniter\Model;

/**
 * SystemModuleModel (`app/Modules/ModuleMng/Models/SystemModuleModel.php`)
 *
 * Encapsulates persistence and lookup queries for the `systemmodules` registry table.
 */
final class SystemModuleModel extends Model
{
    /** @var string Database table name */
    protected $table = 'systemmodules';

    /** @var string Primary key column */
    protected $primaryKey = 'id';

    /** @var bool Auto-increment primary key flag */
    protected $useAutoIncrement = true;

    /** @var string Default return type */
    protected $returnType = 'array';

    /** @var bool Soft delete toggle */
    protected $useSoftDeletes = false;

    /** @var bool Mass-assignment protection toggle */
    protected $protectFields = true;

    /** @var list<string> Mass-assignable columns */
    protected $allowedFields = [
        'folder',
        'module_key',
        'title',
        'description',
        'icon',
        'color',
        'site_title',
        'site_slogan',
        'version',
        'is_core',
        'is_installed',
        'is_active',
        'is_landing_active',
        'is_dashboard_active',
        'is_profile_active',
        'is_usermng_active',
        'is_usermenu_active',
        'is_settings_active',
        'is_menu_active',
    ];

    /** @var bool Automatic timestamps flag */
    protected $useTimestamps = true;

    /** @var string Timestamp column format */
    protected $dateFormat = 'datetime';

    /** @var string Creation timestamp column */
    protected $createdField = 'created_at';

    /** @var string Update timestamp column */
    protected $updatedField = 'updated_at';

    /**
     * CI4 Cache key storing the raw `systemmodules` table rows snapshot.
     *
     * @var string
     */
    public const CACHE_KEY = 'module_manifests_db_rows_v1';

    /**
     * Cache TTL in seconds for raw `systemmodules` rows (matches `BOOTSTRAP_MAP_TTL`).
     *
     * @var int
     */
    private const CACHE_TTL = 300;

    /**
     * Fetches all registered module rows from `systemmodules` without a preliminary `SHOW TABLES` query.
     *
     * @return list<array<string, mixed>>
     */
    public function getAllRows(): array
    {
        try {
            $rows = $this->findAll();

            return is_array($rows) ? $rows : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Returns all `systemmodules` rows served from CI4 Cache when warm, falling back to `getAllRows()`.
     *
     * @return list<array<string, mixed>>
     */
    public static function getCachedAllRows(): array
    {
        try {
            $cached = cache()->get(self::CACHE_KEY);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (\Throwable $e) {
            // Fall through to DB query when cache backend is unavailable
        }

        $rows = (new self())->getAllRows();
        if ($rows !== []) {
            try {
                cache()->save(self::CACHE_KEY, $rows, self::CACHE_TTL);
            } catch (\Throwable $e) {
                // Non-fatal if cache write fails
            }
        }

        return $rows;
    }
}
