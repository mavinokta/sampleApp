<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migration to create the `systemmodules` and `activity_logs` tables for the ModuleMng module.
 */
final class CreateSystemModulesTable extends Migration
{
    /**
     * Creates the `systemmodules` and `activity_logs` tables with canonical `snake_case` columns if absent.
     *
     * @return void
     */
    public function up(): void
    {
        $this->db->disableForeignKeyChecks();
        try {
            if (! $this->db->tableExists('systemmodules')) {
                $this->forge->addField([
                    'id' => [
                        'type'           => 'INT',
                        'constraint'     => 11,
                        'unsigned'       => true,
                        'auto_increment' => true,
                    ],
                    'folder' => [
                        'type'       => 'VARCHAR',
                        'constraint' => 100,
                        'null'       => false,
                    ],
                    'module_key' => [
                        'type'       => 'VARCHAR',
                        'constraint' => 100,
                        'null'       => false,
                    ],
                    'title' => [
                        'type'       => 'VARCHAR',
                        'constraint' => 191,
                        'null'       => false,
                    ],
                    'description' => [
                        'type' => 'TEXT',
                        'null' => true,
                    ],
                    'icon' => [
                        'type'       => 'VARCHAR',
                        'constraint' => 64,
                        'default'    => 'box',
                        'null'       => false,
                    ],
                    'color' => [
                        'type'       => 'VARCHAR',
                        'constraint' => 32,
                        'default'    => 'brand',
                        'null'       => false,
                    ],
                    'site_title' => [
                        'type'       => 'VARCHAR',
                        'constraint' => 191,
                        'null'       => true,
                    ],
                    'site_slogan' => [
                        'type'       => 'VARCHAR',
                        'constraint' => 255,
                        'null'       => true,
                    ],
                    'version' => [
                        'type'       => 'VARCHAR',
                        'constraint' => 32,
                        'default'    => '1.0.0',
                        'null'       => false,
                    ],
                    'is_core' => [
                        'type'       => 'TINYINT',
                        'constraint' => 1,
                        'default'    => 0,
                        'null'       => false,
                    ],
                    'is_installed' => [
                        'type'       => 'TINYINT',
                        'constraint' => 1,
                        'default'    => 1,
                        'null'       => false,
                    ],
                    'is_active' => [
                        'type'       => 'TINYINT',
                        'constraint' => 1,
                        'default'    => 1,
                        'null'       => false,
                    ],
                    'is_landing_active' => [
                        'type'       => 'TINYINT',
                        'constraint' => 1,
                        'default'    => 1,
                        'null'       => false,
                    ],
                    'is_dashboard_active' => [
                        'type'       => 'TINYINT',
                        'constraint' => 1,
                        'default'    => 1,
                        'null'       => false,
                    ],
                    'is_profile_active' => [
                        'type'       => 'TINYINT',
                        'constraint' => 1,
                        'default'    => 1,
                        'null'       => false,
                    ],
                    'is_usermng_active' => [
                        'type'       => 'TINYINT',
                        'constraint' => 1,
                        'default'    => 1,
                        'null'       => false,
                    ],
                    'is_usermenu_active' => [
                        'type'       => 'TINYINT',
                        'constraint' => 1,
                        'default'    => 1,
                        'null'       => false,
                    ],
                    'is_settings_active' => [
                        'type'       => 'TINYINT',
                        'constraint' => 1,
                        'default'    => 1,
                        'null'       => false,
                    ],
                    'is_menu_active' => [
                        'type'       => 'TINYINT',
                        'constraint' => 1,
                        'default'    => 1,
                        'null'       => false,
                    ],
                    'created_at' => [
                        'type' => 'DATETIME',
                        'null' => true,
                    ],
                    'updated_at' => [
                        'type' => 'DATETIME',
                        'null' => true,
                    ],
                ]);

                $this->forge->addKey('id', true);
                $this->forge->addUniqueKey('folder', 'uk_systemmodules_folder');
                $this->forge->addUniqueKey('module_key', 'uk_systemmodules_key');
                $this->forge->createTable('systemmodules', true);
            }

            if (! $this->db->tableExists('activity_logs')) {
                $this->forge->addField([
                    'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                    'user_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                    'module'     => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
                    'action'     => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => false],
                    'record_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
                    'details'    => ['type' => 'TEXT', 'null' => true],
                    'ip_address' => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
                    'created_at' => ['type' => 'DATETIME', 'null' => false],
                ]);
                $this->forge->addKey('id', true);
                $this->forge->addKey(['module', 'record_id', 'created_at'], false, false, 'idx_logs_module_record');
                $this->forge->addKey(['module', 'created_at'], false, false, 'idx_logs_module_created');
                $this->forge->addKey(['user_id', 'created_at'], false, false, 'idx_logs_user_created');
                $this->forge->addKey('created_at', false, false, 'idx_logs_created');
                $this->forge->createTable('activity_logs', true);
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Drops the `systemmodules` table.
     *
     * @return void
     */
    public function down(): void
    {
        $this->db->disableForeignKeyChecks();
        try {
            $this->forge->dropTable('systemmodules', true);
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }
}
