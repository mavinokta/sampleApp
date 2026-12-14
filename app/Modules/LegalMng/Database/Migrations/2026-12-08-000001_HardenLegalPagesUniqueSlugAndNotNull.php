<?php

declare(strict_types=1);

namespace Modules\LegalMng\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Enforces NOT NULL constraints on required `legalpages` columns and replaces
 * the legacy non-unique `(module_key, slug)` index with a true UNIQUE constraint
 * using pure CodeIgniter Forge DDL operations.
 */
final class HardenLegalPagesUniqueSlugAndNotNull extends Migration
{
    /**
     * Table name operated on by this migration.
     *
     * @var string
     */
    private const TABLE_NAME = 'legalpages';

    /**
     * Legacy non-unique composite index name.
     *
     * @var string
     */
    private const LEGACY_INDEX = 'idx_legalpages_module_slug';

    /**
     * Target unique composite index name.
     *
     * @var string
     */
    private const UNIQUE_INDEX = 'uq_legalpages_module_slug';

    /**
     * Applies NOT NULL constraints and enforces unique `(module_key, slug)` pairs.
     *
     * @return void
     */
    public function up(): void
    {
        if (! $this->db->tableExists(self::TABLE_NAME) || ! $this->db->fieldExists('slug', self::TABLE_NAME)) {
            return;
        }

        $this->db->disableForeignKeyChecks();

        try {
            $this->forge->modifyColumn(self::TABLE_NAME, [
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
            ]);

            if ($this->indexExists(self::TABLE_NAME, self::LEGACY_INDEX)) {
                $this->forge->dropKey(self::TABLE_NAME, self::LEGACY_INDEX, false);
            }

            if (! $this->indexExists(self::TABLE_NAME, self::UNIQUE_INDEX)) {
                $this->forge->reset();
                $this->forge->addKey(['module_key', 'slug'], false, true, self::UNIQUE_INDEX);
                $this->forge->processIndexes(self::TABLE_NAME);
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Reverts the unique constraint back to the legacy non-unique composite index.
     *
     * @return void
     */
    public function down(): void
    {
        if (! $this->db->tableExists(self::TABLE_NAME)) {
            return;
        }

        $this->db->disableForeignKeyChecks();

        try {
            if ($this->indexExists(self::TABLE_NAME, self::UNIQUE_INDEX)) {
                $this->forge->dropKey(self::TABLE_NAME, self::UNIQUE_INDEX, false);
            }

            if (! $this->indexExists(self::TABLE_NAME, self::LEGACY_INDEX) && $this->db->fieldExists('slug', self::TABLE_NAME)) {
                $this->forge->reset();
                $this->forge->addKey(['module_key', 'slug'], false, false, self::LEGACY_INDEX);
                $this->forge->processIndexes(self::TABLE_NAME);
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Checks whether a given index exists on the target table (MySQL and SQLite safe).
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
