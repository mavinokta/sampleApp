<?php

declare(strict_types=1);

namespace Modules\LegalMng\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Initial schema migration for the LegalMng module (`legalpages`).
 */
final class CreateLegalPagesTable extends Migration
{
    /**
     * Creates the `legalpages` table if it does not already exist.
     *
     * @return void
     */
    public function up(): void
    {
        if ($this->db->tableExists('legalpages')) {
            return;
        }

        $this->db->disableForeignKeyChecks();

        try {
            $this->forge->addField([
                'id' => [
                    'type'           => 'INT',
                    'constraint'     => 10,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'module_key' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 64,
                    'default'    => 'global',
                    'null'       => false,
                ],
                'slug' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 64,
                    'null'       => false,
                ],
                'title_tr' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => false,
                ],
                'content_tr' => [
                    'type' => 'MEDIUMTEXT',
                    'null' => false,
                ],
                'title_en' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                ],
                'content_en' => [
                    'type' => 'MEDIUMTEXT',
                    'null' => true,
                ],
                'show_in_footer' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 1,
                    'null'       => false,
                ],
                'show_in_register' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 0,
                    'null'       => false,
                ],
                'sort_order' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'default'    => 1,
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
            $this->forge->addKey(['module_key', 'slug'], false, true, 'uq_legalpages_module_slug');
            $this->forge->addKey(['is_active', 'sort_order'], false, false, 'idx_legalpages_active_order');
            $this->forge->createTable('legalpages', true);
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Drops the `legalpages` table if it exists.
     *
     * @return void
     */
    public function down(): void
    {
        $this->db->disableForeignKeyChecks();

        try {
            $this->forge->dropTable('legalpages', true);
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }
}
