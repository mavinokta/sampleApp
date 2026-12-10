<?php

declare(strict_types=1);

namespace Modules\Biblio\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Biblio Version Upgrade (Update) Sample Migration (`UpdateBiblioSchemaSampleMigration`)
 *
 * -----------------------------------------------------------------------------
 * HOW THE MODULE UPGRADE (UPDATE) FLOW WORKS:
 * -----------------------------------------------------------------------------
 * 1. On initial installation (`Install`):
 *    - `Services::migrations()->setNamespace('Modules\Biblio')->latest()` runs all migration
 *      classes under `Database/Migrations/` and records them in CodeIgniter's `migrations` table.
 *    - Finally, the `'seeder'` (`BiblioDemoSeeder`) configured in `Config/Module.php` runs.
 *
 * 2. On version upgrade (`Update` — e.g. `v1.0.0` -> `v1.1.0`):
 *    - The developer adds a new Migration file like this one under `Database/Migrations/`
 *      (e.g. a new column via `forge->addColumn()` or a new index) and increments `'version'`
 *      in `Config/Module.php` to `'1.1.0'`.
 *    - The Module Manager (`/modulemng`) UI automatically displays an **"Update (v1.0.0 -> v1.1.0)"** button.
 *    - Clicking the button invokes `ModuleManager::updateModule('biblio')`, which:
 *      a) Calls the official CI4 `Services::migrations()->setNamespace('Modules\Biblio')->latest()`
 *         to execute only pending Migration files,
 *      b) Synchronizes newly added sidebar menus (`menus`) and RBAC permissions (`auth`),
 *      c) Updates `systemmodules.version` to `1.1.0`.
 * -----------------------------------------------------------------------------
 */
final class UpdateBiblioSchemaSampleMigration extends Migration
{
    /**
     * Adds the ISBN lookup index on `biblio_books.isbn` (or legacy `bibliobooks.bookIsbn`).
     *
     * @return void
     */
    public function up(): void
    {
        if ($this->db->tableExists('biblio_books')) {
            $indexes = $this->db->getIndexData('biblio_books');
            if (! isset($indexes['idx_biblio_books_isbn']) && $this->db->fieldExists('isbn', 'biblio_books')) {
                $this->forge->addKey('isbn', false, false, 'idx_biblio_books_isbn');
                $this->forge->processIndexes('biblio_books');
            }
        } elseif ($this->db->tableExists('bibliobooks')) {
            $indexes = $this->db->getIndexData('bibliobooks');
            if (! isset($indexes['idx_book_isbn']) && $this->db->fieldExists('bookIsbn', 'bibliobooks')) {
                $this->forge->addKey('bookIsbn', false, false, 'idx_book_isbn');
                $this->forge->processIndexes('bibliobooks');
            }
        }
    }

    /**
     * Drops the ISBN lookup index from `biblio_books` (or legacy `bibliobooks`).
     *
     * @return void
     */
    public function down(): void
    {
        if ($this->db->tableExists('biblio_books')) {
            $indexes = $this->db->getIndexData('biblio_books');
            if (isset($indexes['idx_biblio_books_isbn'])) {
                $this->forge->dropKey('biblio_books', 'idx_biblio_books_isbn', false);
            }
        }
        if ($this->db->tableExists('bibliobooks')) {
            $indexes = $this->db->getIndexData('bibliobooks');
            if (isset($indexes['idx_book_isbn'])) {
                $this->forge->dropKey('bibliobooks', 'idx_book_isbn', false);
            }
        }
    }
}
