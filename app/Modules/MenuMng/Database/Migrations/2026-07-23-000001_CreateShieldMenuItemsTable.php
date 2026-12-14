<?php

declare(strict_types=1);

namespace Modules\MenuMng\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Initial schema migration for the MenuMng module (`shield_menu_items`).
 */
final class CreateShieldMenuItemsTable extends Migration
{
    /**
     * Creates the `shield_menu_items` table if it does not already exist.
     *
     * @return void
     */
    public function up(): void
    {
        if ($this->db->tableExists('shield_menu_items')) {
            return;
        }

        $this->db->disableForeignKeyChecks();
        try {
            $this->forge->addField([
                'id' => [
                    'type'           => 'INT',
                    'constraint'     => 11,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'parent_id' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'null'       => true,
                    'default'    => null,
                ],
                'title' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => false,
                ],
                'title_lang' => [
                    'type'    => 'TEXT',
                    'null'    => true,
                    'default' => null,
                ],
                'route_path' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'default'    => null,
                ],
                'icon' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'default'    => null,
                ],
                'icon_color' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 24,
                    'null'       => true,
                    'default'    => null,
                ],
                'permission_name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 100,
                    'null'       => true,
                    'default'    => null,
                ],
                'sort_order' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'default'    => 0,
                    'null'       => false,
                ],
                'is_header' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 0,
                    'null'       => false,
                ],
                'is_active' => [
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
            $this->forge->addKey('parent_id', false, false, 'idx_shield_menu_parent_id');
            $this->forge->createTable('shield_menu_items', true);
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Drops the `shield_menu_items` table if it exists.
     *
     * @return void
     */
    public function down(): void
    {
        $this->db->disableForeignKeyChecks();
        try {
            $this->forge->dropTable('shield_menu_items', true);
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }
}
