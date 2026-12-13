<?php

declare(strict_types=1);

namespace Modules\MenuMng\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds composite visibility/ordering index `(is_active, sort_order)` to `shield_menu_items`.
 */
final class AddActiveSortIndexToShieldMenuItems extends Migration
{
    /**
     * Index name added on `shield_menu_items`.
     *
     * @var string
     */
    private const INDEX_NAME = 'idx_shield_menu_active_sort';

    /**
     * Adds the composite `(is_active, sort_order)` index if it does not already exist.
     *
     * @return void
     */
    public function up(): void
    {
        $table = 'shield_menu_items';
        if (! $this->db->tableExists($table) || $this->indexExists($table, self::INDEX_NAME)) {
            return;
        }

        $this->forge->reset();
        $this->forge->addKey(['is_active', 'sort_order'], false, false, self::INDEX_NAME);
        $this->forge->processIndexes($table);
    }

    /**
     * Drops the composite `(is_active, sort_order)` index during migration rollback.
     *
     * @return void
     */
    public function down(): void
    {
        $table = 'shield_menu_items';
        if (! $this->db->tableExists($table) || ! $this->indexExists($table, self::INDEX_NAME)) {
            return;
        }

        $this->forge->dropKey($table, self::INDEX_NAME, false);
    }

    /**
     * Checks whether a given index exists on the target table (MySQL and SQLite safe).
     *
     * @param string $table     Unprefixed table name
     * @param string $indexName Index name to look up
     *
     * @return bool True when the index exists
     */
    private function indexExists(string $table, string $indexName): bool
    {
        $indexes = $this->db->getIndexData($table);

        return isset($indexes[$indexName]) || isset($indexes[$this->db->DBPrefix . $indexName]);
    }
}
