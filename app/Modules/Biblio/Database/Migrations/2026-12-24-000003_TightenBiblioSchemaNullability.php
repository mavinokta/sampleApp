<?php

declare(strict_types=1);

namespace Modules\Biblio\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tightens nullability on `biblio_books.is_active` and `biblio_user_profiles.reading_goal_annual`
 * so live database schemas strictly match `InstallBiblioSchema` (`NOT NULL` with explicit defaults).
 */
final class TightenBiblioSchemaNullability extends Migration
{
    /**
     * Enforces `NOT NULL` constraints with defaults via pure CI4 Forge DDL.
     *
     * @return void
     */
    public function up(): void
    {
        if ($this->db->tableExists('biblio_books') && $this->db->fieldExists('is_active', 'biblio_books')) {
            $this->forge->modifyColumn('biblio_books', [
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 4,
                    'null'       => false,
                    'default'    => 0,
                ],
            ]);
        }

        if ($this->db->tableExists('biblio_user_profiles') && $this->db->fieldExists('reading_goal_annual', 'biblio_user_profiles')) {
            $this->forge->modifyColumn('biblio_user_profiles', [
                'reading_goal_annual' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'null'       => false,
                    'default'    => 12,
                ],
            ]);
        }
    }

    /**
     * Reverts `biblio_books.is_active` and `biblio_user_profiles.reading_goal_annual` back to nullable columns.
     *
     * @return void
     */
    public function down(): void
    {
        if ($this->db->tableExists('biblio_books') && $this->db->fieldExists('is_active', 'biblio_books')) {
            $this->forge->modifyColumn('biblio_books', [
                'is_active' => [
                    'type'       => 'TINYINT',
                    'constraint' => 4,
                    'null'       => true,
                    'default'    => 0,
                ],
            ]);
        }

        if ($this->db->tableExists('biblio_user_profiles') && $this->db->fieldExists('reading_goal_annual', 'biblio_user_profiles')) {
            $this->forge->modifyColumn('biblio_user_profiles', [
                'reading_goal_annual' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'null'       => true,
                    'default'    => 12,
                ],
            ]);
        }
    }
}
