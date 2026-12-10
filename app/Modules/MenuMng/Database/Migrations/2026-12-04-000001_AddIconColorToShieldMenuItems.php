<?php

declare(strict_types=1);

namespace Modules\MenuMng\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds the optional `icon_color` column to `shield_menu_items` for per-item and inherited sidebar theming.
 */
final class AddIconColorToShieldMenuItems extends Migration
{
    /**
     * Adds the `icon_color` column to `shield_menu_items` if it does not already exist.
     *
     * @return void
     */
    public function up(): void
    {
        if (! $this->db->tableExists('shield_menu_items') || $this->db->fieldExists('icon_color', 'shield_menu_items')) {
            return;
        }

        $this->db->disableForeignKeyChecks();
        try {
            $this->forge->addColumn('shield_menu_items', [
                'icon_color' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 24,
                    'null'       => true,
                    'default'    => null,
                    'after'      => 'icon',
                ],
            ]);
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Removes the `icon_color` column from `shield_menu_items` when rolling back.
     *
     * @return void
     */
    public function down(): void
    {
        if (! $this->db->tableExists('shield_menu_items') || ! $this->db->fieldExists('icon_color', 'shield_menu_items')) {
            return;
        }

        $this->db->disableForeignKeyChecks();
        try {
            $this->forge->dropColumn('shield_menu_items', 'icon_color');
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }
}
