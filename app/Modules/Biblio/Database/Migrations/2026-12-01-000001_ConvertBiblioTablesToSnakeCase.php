<?php

declare(strict_types=1);

namespace Modules\Biblio\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migrates legacy camelCase Biblio tables (`biblioauthors`, `bibliocategorys`,
 * `bibliobooks`, `bibliobookimages`, `bibliosingingdays`) to official CI4
 * `snake_case` table and column names using pure CodeIgniter 4 Forge DDL.
 */
final class ConvertBiblioTablesToSnakeCase extends Migration
{
    /**
     * Converts Biblio tables, columns, indexes, and foreign keys to `snake_case`.
     *
     * @return void
     */
    public function up(): void
    {
        $this->db->disableForeignKeyChecks();

        try {
            $this->dropAllForeignKeys('bibliosingingdays');
            $this->dropAllForeignKeys('bibliobookimages');
            $this->dropAllForeignKeys('bibliobooks');

            if ($this->db->tableExists('biblioauthors') && ! $this->db->tableExists('biblio_authors')) {
                $this->dropNonPrimaryIndexes('biblioauthors');
                $this->forge->renameTable('biblioauthors', 'biblio_authors');
                $this->forge->modifyColumn('biblio_authors', [
                    'authorId'        => ['name' => 'id', 'type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                    'authorName'      => ['name' => 'name', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
                    'authorBiography' => ['name' => 'biography', 'type' => 'TEXT', 'null' => true],
                    'authorCreatedAt' => ['name' => 'created_at', 'type' => 'DATETIME', 'null' => true],
                    'authorUpdatedAt' => ['name' => 'updated_at', 'type' => 'DATETIME', 'null' => true],
                    'authorDeletedAt' => ['name' => 'deleted_at', 'type' => 'DATETIME', 'null' => true],
                ]);
                $this->forge->addKey('name', false, false, 'idx_biblio_authors_name');
                $this->forge->addKey('deleted_at', false, false, 'idx_biblio_authors_deleted_at');
                $this->forge->processIndexes('biblio_authors');
            }

            if ($this->db->tableExists('bibliocategorys') && ! $this->db->tableExists('biblio_categories')) {
                $this->dropNonPrimaryIndexes('bibliocategorys');
                $this->forge->renameTable('bibliocategorys', 'biblio_categories');
                $this->forge->modifyColumn('biblio_categories', [
                    'categoryId'          => ['name' => 'id', 'type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                    'categoryName'        => ['name' => 'name', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
                    'categoryDescription' => ['name' => 'description', 'type' => 'TEXT', 'null' => true],
                    'categoryCreatedAt'   => ['name' => 'created_at', 'type' => 'DATETIME', 'null' => true],
                    'categoryUpdatedAt'   => ['name' => 'updated_at', 'type' => 'DATETIME', 'null' => true],
                    'categoryDeletedAt'   => ['name' => 'deleted_at', 'type' => 'DATETIME', 'null' => true],
                ]);
                $this->forge->addKey('name', false, false, 'idx_biblio_categories_name');
                $this->forge->addKey('deleted_at', false, false, 'idx_biblio_categories_deleted_at');
                $this->forge->processIndexes('biblio_categories');
            }

            if ($this->db->tableExists('bibliobooks') && ! $this->db->tableExists('biblio_books')) {
                $this->dropNonPrimaryIndexes('bibliobooks');
                $this->forge->renameTable('bibliobooks', 'biblio_books');
                $this->forge->modifyColumn('biblio_books', [
                    'bookId'          => ['name' => 'id', 'type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                    'bookName'        => ['name' => 'name', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
                    'bookAuthorId'    => ['name' => 'author_id', 'type' => 'INT', 'constraint' => 11, 'null' => false],
                    'bookIsbn'        => ['name' => 'isbn', 'type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                    'bookPublishDate' => ['name' => 'publish_date', 'type' => 'DATE', 'null' => true],
                    'bookDescription' => ['name' => 'description', 'type' => 'TEXT', 'null' => true],
                    'bookCategoryId'  => ['name' => 'category_id', 'type' => 'INT', 'constraint' => 11, 'null' => true],
                    'bookEditor'      => ['name' => 'editor', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                    'bookImage'       => ['name' => 'image', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                    'bookActive'      => ['name' => 'is_active', 'type' => 'TINYINT', 'constraint' => 4, 'null' => false, 'default' => 0],
                    'bookCreatedAt'   => ['name' => 'created_at', 'type' => 'DATETIME', 'null' => true],
                    'bookUpdatedAt'   => ['name' => 'updated_at', 'type' => 'DATETIME', 'null' => true],
                    'bookDeletedAt'   => ['name' => 'deleted_at', 'type' => 'DATETIME', 'null' => true],
                ]);
                $this->forge->addKey('category_id', false, false, 'idx_biblio_books_category_id');
                $this->forge->addKey('author_id', false, false, 'idx_biblio_books_author_id');
                $this->forge->addKey('name', false, false, 'idx_biblio_books_name');
                $this->forge->addKey('isbn', false, false, 'idx_biblio_books_isbn');
                $this->forge->addKey('deleted_at', false, false, 'idx_biblio_books_deleted_at');
                $this->forge->addKey('is_active', false, false, 'idx_biblio_books_is_active');
                $isSqlite = $this->db->DBDriver === 'SQLite3';
                $this->forge->addForeignKey('author_id', 'biblio_authors', 'id', 'RESTRICT', 'NO ACTION', $isSqlite ? '' : 'fk_biblio_books_author');
                $this->forge->addForeignKey('category_id', 'biblio_categories', 'id', 'RESTRICT', 'NO ACTION', $isSqlite ? '' : 'fk_biblio_books_category');
                $this->forge->processIndexes('biblio_books');
            }

            if ($this->db->tableExists('bibliobookimages') && ! $this->db->tableExists('biblio_book_images')) {
                $this->dropNonPrimaryIndexes('bibliobookimages');
                $this->forge->renameTable('bibliobookimages', 'biblio_book_images');
                $this->forge->modifyColumn('biblio_book_images', [
                    'imageId'        => ['name' => 'id', 'type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                    'imageBookId'    => ['name' => 'book_id', 'type' => 'INT', 'constraint' => 11, 'null' => false],
                    'imageFile'      => ['name' => 'image_file', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
                    'imageSortOrder' => ['name' => 'sort_order', 'type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
                    'imageCreatedAt' => ['name' => 'created_at', 'type' => 'DATETIME', 'null' => true],
                    'imageUpdatedAt' => ['name' => 'updated_at', 'type' => 'DATETIME', 'null' => true],
                ]);
                $this->forge->addKey('book_id', false, false, 'idx_biblio_book_images_book_id');
                $this->forge->addForeignKey('book_id', 'biblio_books', 'id', 'CASCADE', 'CASCADE', $this->db->DBDriver === 'SQLite3' ? '' : 'fk_biblio_book_images_book');
                $this->forge->processIndexes('biblio_book_images');
            }

            if ($this->db->tableExists('bibliosingingdays') && ! $this->db->tableExists('biblio_singing_days')) {
                $this->dropNonPrimaryIndexes('bibliosingingdays');
                $this->forge->renameTable('bibliosingingdays', 'biblio_singing_days');
                $this->forge->modifyColumn('biblio_singing_days', [
                    'singingId'        => ['name' => 'id', 'type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                    'singingBookId'    => ['name' => 'book_id', 'type' => 'INT', 'constraint' => 11, 'null' => false],
                    'singingStartDate' => ['name' => 'start_date', 'type' => 'DATE', 'null' => false],
                    'singingEndDate'   => ['name' => 'end_date', 'type' => 'DATE', 'null' => false],
                    'singingCreatedAt' => ['name' => 'created_at', 'type' => 'DATETIME', 'null' => true],
                    'singingUpdatedAt' => ['name' => 'updated_at', 'type' => 'DATETIME', 'null' => true],
                ]);
                $this->forge->addKey('book_id', false, false, 'idx_biblio_singing_days_book_id');
                $this->forge->addForeignKey('book_id', 'biblio_books', 'id', 'CASCADE', 'CASCADE', $this->db->DBDriver === 'SQLite3' ? '' : 'fk_biblio_singing_days_book');
                $this->forge->processIndexes('biblio_singing_days');
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Reverts `snake_case` Biblio tables back to the legacy camelCase schema using pure Forge DDL.
     *
     * @return void
     */
    public function down(): void
    {
        $this->db->disableForeignKeyChecks();

        try {
            $this->dropAllForeignKeys('biblio_singing_days');
            $this->dropAllForeignKeys('biblio_book_images');
            $this->dropAllForeignKeys('biblio_books');

            if ($this->db->tableExists('biblio_singing_days') && ! $this->db->tableExists('bibliosingingdays')) {
                $this->dropNonPrimaryIndexes('biblio_singing_days');
                $this->forge->renameTable('biblio_singing_days', 'bibliosingingdays');
                $this->forge->modifyColumn('bibliosingingdays', [
                    'id'         => ['name' => 'singingId', 'type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                    'book_id'    => ['name' => 'singingBookId', 'type' => 'INT', 'constraint' => 11, 'null' => false],
                    'start_date' => ['name' => 'singingStartDate', 'type' => 'DATE', 'null' => false],
                    'end_date'   => ['name' => 'singingEndDate', 'type' => 'DATE', 'null' => false],
                    'created_at' => ['name' => 'singingCreatedAt', 'type' => 'DATETIME', 'null' => true],
                    'updated_at' => ['name' => 'singingUpdatedAt', 'type' => 'DATETIME', 'null' => true],
                ]);
                $this->forge->addKey('singingBookId', false, false, 'singingBookId');
                $this->forge->processIndexes('bibliosingingdays');
            }

            if ($this->db->tableExists('biblio_book_images') && ! $this->db->tableExists('bibliobookimages')) {
                $this->dropNonPrimaryIndexes('biblio_book_images');
                $this->forge->renameTable('biblio_book_images', 'bibliobookimages');
                $this->forge->modifyColumn('bibliobookimages', [
                    'id'         => ['name' => 'imageId', 'type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                    'book_id'    => ['name' => 'imageBookId', 'type' => 'INT', 'constraint' => 11, 'null' => false],
                    'image_file' => ['name' => 'imageFile', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
                    'sort_order' => ['name' => 'imageSortOrder', 'type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
                    'created_at' => ['name' => 'imageCreatedAt', 'type' => 'DATETIME', 'null' => true],
                    'updated_at' => ['name' => 'imageUpdatedAt', 'type' => 'DATETIME', 'null' => true],
                ]);
                $this->forge->addKey('imageBookId', false, false, 'idx_imageBookId');
                $this->forge->processIndexes('bibliobookimages');
            }

            if ($this->db->tableExists('biblio_books') && ! $this->db->tableExists('bibliobooks')) {
                $this->dropNonPrimaryIndexes('biblio_books');
                $this->forge->renameTable('biblio_books', 'bibliobooks');
                $this->forge->modifyColumn('bibliobooks', [
                    'id'           => ['name' => 'bookId', 'type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                    'name'         => ['name' => 'bookName', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
                    'author_id'    => ['name' => 'bookAuthorId', 'type' => 'INT', 'constraint' => 11, 'null' => false],
                    'isbn'         => ['name' => 'bookIsbn', 'type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                    'publish_date' => ['name' => 'bookPublishDate', 'type' => 'DATE', 'null' => true],
                    'description'  => ['name' => 'bookDescription', 'type' => 'TEXT', 'null' => true],
                    'category_id'  => ['name' => 'bookCategoryId', 'type' => 'INT', 'constraint' => 11, 'null' => true],
                    'editor'       => ['name' => 'bookEditor', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                    'image'        => ['name' => 'bookImage', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                    'is_active'    => ['name' => 'bookActive', 'type' => 'TINYINT', 'constraint' => 4, 'null' => false, 'default' => 0],
                    'created_at'   => ['name' => 'bookCreatedAt', 'type' => 'DATETIME', 'null' => true],
                    'updated_at'   => ['name' => 'bookUpdatedAt', 'type' => 'DATETIME', 'null' => true],
                    'deleted_at'   => ['name' => 'bookDeletedAt', 'type' => 'DATETIME', 'null' => true],
                ]);
                $this->forge->addKey('bookCategoryId', false, false, 'bookCategoryId');
                $this->forge->addKey('bookAuthorId', false, false, 'bookAuthorId');
                $this->forge->addKey('bookName', false, false, 'idx_book_name');
                $this->forge->addKey('bookIsbn', false, false, 'idx_book_isbn');
                $this->forge->addKey('bookDeletedAt', false, false, 'idx_book_deleted');
                $this->forge->addKey('bookActive', false, false, 'idx_book_active');
                $this->forge->processIndexes('bibliobooks');
            }

            if ($this->db->tableExists('biblio_categories') && ! $this->db->tableExists('bibliocategorys')) {
                $this->dropNonPrimaryIndexes('biblio_categories');
                $this->forge->renameTable('biblio_categories', 'bibliocategorys');
                $this->forge->modifyColumn('bibliocategorys', [
                    'id'          => ['name' => 'categoryId', 'type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                    'name'        => ['name' => 'categoryName', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
                    'description' => ['name' => 'categoryDescription', 'type' => 'TEXT', 'null' => true],
                    'created_at'  => ['name' => 'categoryCreatedAt', 'type' => 'DATETIME', 'null' => true],
                    'updated_at'  => ['name' => 'categoryUpdatedAt', 'type' => 'DATETIME', 'null' => true],
                    'deleted_at'  => ['name' => 'categoryDeletedAt', 'type' => 'DATETIME', 'null' => true],
                ]);
                $this->forge->addKey('categoryName', false, false, 'idx_category_name');
                $this->forge->addKey('categoryDeletedAt', false, false, 'idx_category_deleted');
                $this->forge->processIndexes('bibliocategorys');
            }

            if ($this->db->tableExists('biblio_authors') && ! $this->db->tableExists('biblioauthors')) {
                $this->dropNonPrimaryIndexes('biblio_authors');
                $this->forge->renameTable('biblio_authors', 'biblioauthors');
                $this->forge->modifyColumn('biblioauthors', [
                    'id'         => ['name' => 'authorId', 'type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                    'name'       => ['name' => 'authorName', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
                    'biography'  => ['name' => 'authorBiography', 'type' => 'TEXT', 'null' => true],
                    'created_at' => ['name' => 'authorCreatedAt', 'type' => 'DATETIME', 'null' => true],
                    'updated_at' => ['name' => 'authorUpdatedAt', 'type' => 'DATETIME', 'null' => true],
                    'deleted_at' => ['name' => 'authorDeletedAt', 'type' => 'DATETIME', 'null' => true],
                ]);
                $this->forge->addKey('authorName', false, false, 'idx_author_name');
                $this->forge->addKey('authorDeletedAt', false, false, 'idx_author_deleted');
                $this->forge->processIndexes('biblioauthors');
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Drops all foreign key constraints defined on a table using CI4 Forge metadata.
     *
     * @param string $table Database table name
     *
     * @return void
     */
    private function dropAllForeignKeys(string $table): void
    {
        if (! $this->db->tableExists($table)) {
            return;
        }

        foreach (array_keys($this->db->getForeignKeyData($table)) as $fkName) {
            $fk = (string) $fkName;
            if ($fk !== '' && preg_match('/^[A-Za-z0-9_]+$/', $fk)) {
                $this->forge->dropForeignKey($table, $fk);
            }
        }
    }

    /**
     * Drops all non-PRIMARY indexes on a table using CI4 Forge.
     *
     * @param string $table Database table name
     *
     * @return void
     */
    private function dropNonPrimaryIndexes(string $table): void
    {
        if (! $this->db->tableExists($table)) {
            return;
        }

        foreach (array_keys($this->db->getIndexData($table)) as $indexName) {
            if ($indexName !== 'PRIMARY' && preg_match('/^[A-Za-z0-9_]+$/', (string) $indexName)) {
                $this->forge->dropKey($table, (string) $indexName, false);
            }
        }
    }
}
