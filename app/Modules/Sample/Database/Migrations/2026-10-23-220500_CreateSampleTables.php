<?php

declare(strict_types=1);

namespace Modules\Sample\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Initial schema migration for the Sample reference module (`sample_items`, `sample_profiles`).
 */
final class CreateSampleTables extends Migration
{
    /**
     * Creates the `sample_items` and `sample_profiles` tables if they do not exist.
     *
     * @return void
     */
    public function up(): void
    {
        $this->db->disableForeignKeyChecks();

        if (! $this->db->tableExists('sample_items')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'INT',
                    'constraint'     => 11,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'name' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 191,
                    'null'       => false,
                    'default'    => 'Hello World!',
                ],
                'description' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'null'       => false,
                    'default'    => 1,
                ],
                'created_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
                'updated_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
                'deleted_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('is_active', false, false, 'idx_sample_items_active');
            $this->forge->addKey('deleted_at', false, false, 'idx_sample_items_deleted_at');
            $this->forge->createTable('sample_items', true);
        } else {
            $indexes = $this->db->getIndexData('sample_items');
            if (! isset($indexes['idx_sample_items_active'])) {
                $this->forge->addKey('is_active', false, false, 'idx_sample_items_active');
                $this->forge->processIndexes('sample_items');
            }
        }

        if (! $this->db->tableExists('sample_profiles')) {
            $this->forge->addField([
                'id' => [
                    'type'           => 'INT',
                    'constraint'     => 11,
                    'unsigned'       => true,
                    'auto_increment' => true,
                ],
                'user_id' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'null'       => false,
                ],
                'signature' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 191,
                    'null'       => false,
                    'default'    => 'Hello World!',
                ],
                'note' => [
                    'type' => 'TEXT',
                    'null' => true,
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
            $this->forge->addUniqueKey('user_id', 'uk_sample_profiles_user_id');
            $this->forge->createTable('sample_profiles', true);
        }

        $this->db->enableForeignKeyChecks();
    }

    /**
     * Drops the `sample_profiles` and `sample_items` tables if they exist.
     *
     * @return void
     */
    public function down(): void
    {
        $this->db->disableForeignKeyChecks();
        $this->forge->dropTable('sample_profiles', true);
        $this->forge->dropTable('sample_items', true);
        $this->db->enableForeignKeyChecks();
    }
}
