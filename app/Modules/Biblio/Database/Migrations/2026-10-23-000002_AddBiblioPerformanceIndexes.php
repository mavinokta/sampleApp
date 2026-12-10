<?php

declare(strict_types=1);

namespace Modules\Biblio\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Biblio performance indexes and duplicate index cleanup migration.
 *
 * - `activity_logs`: Composite indexes for Audit Trail queries (`getActivityHistory`, logs panel, auto-purge).
 * - `biblio_books` / `biblio_authors` / `biblio_categories`: Indexes for sorting, uniqueness checks, and soft-delete filters.
 *
 * Idempotent: skips indexes that already exist and only drops indexes that are present.
 */
final class AddBiblioPerformanceIndexes extends Migration
{
    /**
     * Map of table names to index definitions (`indexName => list<columnName>`).
     *
     * @var array<string, array<string, list<string>>>
     */
    private array $indexes = [
        'activity_logs' => [
            'idx_logs_module_record' => ['module', 'record_id', 'created_at'],
            'idx_logs_created'       => ['created_at'],
        ],
        'biblio_books' => [
            'idx_biblio_books_name'       => ['name'],
            'idx_biblio_books_deleted_at' => ['deleted_at'],
            'idx_biblio_books_is_active'  => ['is_active'],
        ],
        'biblio_authors' => [
            'idx_biblio_authors_name'       => ['name'],
            'idx_biblio_authors_deleted_at' => ['deleted_at'],
        ],
        'biblio_categories' => [
            'idx_biblio_categories_name'       => ['name'],
            'idx_biblio_categories_deleted_at' => ['deleted_at'],
        ],
    ];

    /**
     * Checks whether an index exists on a given table.
     *
     * @param string $table Database table name
     * @param string $index Index name to check
     *
     * @return bool
     */
    private function indexExists(string $table, string $index): bool
    {
        $indexes = $this->db->getIndexData($table);

        return isset($indexes[$index]);
    }

    /**
     * Creates missing performance indexes.
     *
     * @return void
     */
    public function up(): void
    {
        foreach ($this->indexes as $table => $defs) {
            if (! $this->db->tableExists($table)) {
                continue;
            }
            $added = false;
            foreach ($defs as $name => $cols) {
                if ($this->indexExists($table, $name)) {
                    continue;
                }
                $allFieldsExist = true;
                foreach ($cols as $colName) {
                    if (! $this->db->fieldExists($colName, $table)) {
                        $allFieldsExist = false;
                        break;
                    }
                }
                if (! $allFieldsExist) {
                    continue;
                }
                $this->forge->addKey($cols, false, false, $name);
                $added = true;
            }
            if ($added) {
                $this->forge->processIndexes($table);
            }
        }
    }

    /**
     * Drops Biblio-specific performance indexes added by this migration while preserving shared `activity_logs` indexes.
     *
     * @return void
     */
    public function down(): void
    {
        foreach ($this->indexes as $table => $defs) {
            if ($table === 'activity_logs' || ! $this->db->tableExists($table)) {
                continue;
            }
            foreach (array_keys($defs) as $name) {
                if ($this->indexExists($table, $name)) {
                    $this->forge->dropKey($table, $name, false);
                }
            }
        }
    }
}
