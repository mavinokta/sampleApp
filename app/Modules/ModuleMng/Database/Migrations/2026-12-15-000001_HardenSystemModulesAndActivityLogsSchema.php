<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Restores explicit `NOT NULL` constraints on `systemmodules` and `activity_logs`
 * (which previously defaulted to `NULL` via `Forge::modifyColumn()`) and ensures
 * core `activity_logs` composite indexes exist independently of optional modules.
 */
final class HardenSystemModulesAndActivityLogsSchema extends Migration
{
    /**
     * Composite `(module, created_at)` index name for `SystemActivityLogModel::getModuleActivityHistory()`.
     *
     * @var string
     */
    private const IDX_MODULE_CREATED = 'idx_logs_module_created';

    /**
     * Composite `(user_id, created_at)` index name for per-actor audit lookups.
     *
     * @var string
     */
    private const IDX_USER_CREATED = 'idx_logs_user_created';

    /**
     * Enforces `NOT NULL` constraints on `systemmodules` and `activity_logs` and adds missing core indexes.
     *
     * @return void
     */
    public function up(): void
    {
        $this->db->disableForeignKeyChecks();

        try {
            if ($this->db->tableExists('systemmodules') && $this->db->fieldExists('module_key', 'systemmodules')) {
                $this->forge->modifyColumn('systemmodules', [
                    'folder'              => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
                    'module_key'          => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
                    'title'               => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => false],
                    'icon'                => ['type' => 'VARCHAR', 'constraint' => 64, 'default' => 'box', 'null' => false],
                    'color'               => ['type' => 'VARCHAR', 'constraint' => 32, 'default' => 'brand', 'null' => false],
                    'version'             => ['type' => 'VARCHAR', 'constraint' => 32, 'default' => '1.0.0', 'null' => false],
                    'is_core'             => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'null' => false],
                    'is_installed'        => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1, 'null' => false],
                    'is_active'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1, 'null' => false],
                    'is_landing_active'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1, 'null' => false],
                    'is_dashboard_active' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1, 'null' => false],
                    'is_profile_active'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1, 'null' => false],
                    'is_usermng_active'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1, 'null' => false],
                    'is_usermenu_active'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1, 'null' => false],
                    'is_settings_active'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1, 'null' => false],
                    'is_menu_active'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1, 'null' => false],
                ]);
            }

            if ($this->db->tableExists('activity_logs') && $this->db->fieldExists('module', 'activity_logs')) {
                $this->forge->modifyColumn('activity_logs', [
                    'module'     => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
                    'action'     => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => false],
                    'record_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
                    'created_at' => ['type' => 'DATETIME', 'null' => false],
                ]);

                $added = false;
                $this->forge->reset();

                if (! $this->indexExists('activity_logs', self::IDX_MODULE_CREATED)) {
                    $this->forge->addKey(['module', 'created_at'], false, false, self::IDX_MODULE_CREATED);
                    $added = true;
                }

                if (! $this->indexExists('activity_logs', self::IDX_USER_CREATED) && $this->db->fieldExists('user_id', 'activity_logs')) {
                    $this->forge->addKey(['user_id', 'created_at'], false, false, self::IDX_USER_CREATED);
                    $added = true;
                }

                if ($added) {
                    $this->forge->processIndexes('activity_logs');
                }
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Preserves `NOT NULL` constraints and shared `activity_logs` indexes on rollback (`DBM-03`).
     *
     * @return void
     */
    public function down(): void
    {
        // Shared cross-module core constraints and indexes are intentionally preserved on rollback.
    }

    /**
     * Checks whether a given index exists on the target table (MySQL and SQLite/DBPrefix safe).
     *
     * @param string $table     Unprefixed table name
     * @param string $indexName Index name to inspect
     *
     * @return bool
     */
    private function indexExists(string $table, string $indexName): bool
    {
        $indexes = $this->db->getIndexData($table);

        return isset($indexes[$indexName]) || isset($indexes[$this->db->DBPrefix . $indexName]);
    }
}
