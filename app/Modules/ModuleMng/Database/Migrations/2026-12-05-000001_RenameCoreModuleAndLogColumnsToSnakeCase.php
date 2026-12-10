<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Renames legacy `camelCase` columns on `systemmodules` and `activity_logs` to `snake_case`.
 *
 * Idempotent: inspects `fieldExists()` before invoking `Forge::modifyColumn()`
 * so existing module states and audit logs remain intact.
 */
final class RenameCoreModuleAndLogColumnsToSnakeCase extends Migration
{
    /**
     * Renames `systemmodules` and `activity_logs` columns from `camelCase` to `snake_case`.
     *
     * @return void
     */
    public function up(): void
    {
        foreach ($this->getForwardSchemas() as $table => $columns) {
            $this->renameTableColumns($table, $columns);
        }
    }

    /**
     * Reverts `systemmodules` and `activity_logs` columns from `snake_case` back to legacy `camelCase`.
     *
     * @return void
     */
    public function down(): void
    {
        foreach ($this->getForwardSchemas() as $table => $columns) {
            $reverse = [];
            foreach ($columns as $oldName => $definition) {
                $newName           = (string) $definition['name'];
                $revDef            = $definition;
                $revDef['name']    = $oldName;
                $reverse[$newName] = $revDef;
            }
            $this->renameTableColumns($table, $reverse);
        }
    }

    /**
     * Applies `Forge::modifyColumn()` safely for each mapped column on a table.
     *
     * @param string                              $table   Target table name
     * @param array<string, array<string, mixed>> $columns Source column name => Forge definition (with `'name'`)
     *
     * @return void
     */
    private function renameTableColumns(string $table, array $columns): void
    {
        if (! $this->db->tableExists($table)) {
            return;
        }

        foreach ($columns as $sourceName => $definition) {
            $targetName = (string) $definition['name'];
            if ($this->db->fieldExists($sourceName, $table) && ! $this->db->fieldExists($targetName, $table)) {
                $this->forge->modifyColumn($table, [$sourceName => $definition]);
            }
        }
    }

    /**
     * Returns the canonical `camelCase` -> `snake_case` Forge column definitions per table.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function getForwardSchemas(): array
    {
        return [
            'systemmodules' => [
                'moduleId'              => ['name' => 'id', 'type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'moduleFolder'          => ['name' => 'folder', 'type' => 'VARCHAR', 'constraint' => 100],
                'moduleKey'             => ['name' => 'module_key', 'type' => 'VARCHAR', 'constraint' => 100],
                'moduleTitle'           => ['name' => 'title', 'type' => 'VARCHAR', 'constraint' => 191],
                'moduleDescription'     => ['name' => 'description', 'type' => 'TEXT', 'null' => true],
                'moduleIcon'            => ['name' => 'icon', 'type' => 'VARCHAR', 'constraint' => 64, 'default' => 'box'],
                'moduleColor'           => ['name' => 'color', 'type' => 'VARCHAR', 'constraint' => 32, 'default' => 'brand'],
                'moduleSiteTitle'       => ['name' => 'site_title', 'type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
                'moduleSiteSlogan'      => ['name' => 'site_slogan', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'moduleVersion'         => ['name' => 'version', 'type' => 'VARCHAR', 'constraint' => 32, 'default' => '1.0.0'],
                'moduleIsCore'          => ['name' => 'is_core', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'moduleInstalled'       => ['name' => 'is_installed', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'moduleActive'          => ['name' => 'is_active', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'moduleLandingActive'   => ['name' => 'is_landing_active', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'moduleDashboardActive' => ['name' => 'is_dashboard_active', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'moduleProfileActive'   => ['name' => 'is_profile_active', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'moduleUsermngActive'   => ['name' => 'is_usermng_active', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'moduleUsermenuActive'  => ['name' => 'is_usermenu_active', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'moduleSettingsActive'  => ['name' => 'is_settings_active', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'moduleMenuActive'      => ['name' => 'is_menu_active', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'moduleCreatedAt'       => ['name' => 'created_at', 'type' => 'DATETIME', 'null' => true],
                'moduleUpdatedAt'       => ['name' => 'updated_at', 'type' => 'DATETIME', 'null' => true],
            ],
            'activity_logs' => [
                'logId'        => ['name' => 'id', 'type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'logUserId'    => ['name' => 'user_id', 'type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'logModule'    => ['name' => 'module', 'type' => 'VARCHAR', 'constraint' => 100],
                'logAction'    => ['name' => 'action', 'type' => 'VARCHAR', 'constraint' => 50],
                'logRecordId'  => ['name' => 'record_id', 'type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'logDetails'   => ['name' => 'details', 'type' => 'TEXT', 'null' => true],
                'logIpAddress' => ['name' => 'ip_address', 'type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
                'logCreatedAt' => ['name' => 'created_at', 'type' => 'DATETIME'],
            ],
        ];
    }
}
