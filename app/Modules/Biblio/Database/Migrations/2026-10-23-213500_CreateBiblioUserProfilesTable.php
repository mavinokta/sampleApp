<?php

declare(strict_types=1);

namespace Modules\Biblio\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Sample Migration: Creating a 1:1 user profile extension table (`biblio_user_profiles`)
 * for the Biblio `profileTabs` integration with a unique key on `user_id`.
 */
final class CreateBiblioUserProfilesTable extends Migration
{
    /**
     * Creates the `biblio_user_profiles` table if it does not already exist.
     *
     * @return void
     */
    public function up(): void
    {
        if ($this->db->tableExists('biblio_user_profiles')) {
            return;
        }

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
            ],
            'member_card_no' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
                'null'       => true,
            ],
            'favorite_category_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'favorite_author_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
            ],
            'reading_goal_annual' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => false,
                'default'    => 12,
            ],
            'curator_notes' => [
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
        $this->forge->addUniqueKey('user_id', 'user_id');
        $this->forge->createTable('biblio_user_profiles', true);
    }

    /**
     * Drops the `biblio_user_profiles` table if it exists.
     *
     * @return void
     */
    public function down(): void
    {
        $this->forge->dropTable('biblio_user_profiles', true);
    }
}
