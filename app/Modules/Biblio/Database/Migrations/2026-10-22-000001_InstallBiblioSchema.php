<?php

declare(strict_types=1);

namespace Modules\Biblio\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Initial schema installation migration for the Biblio module.
 *
 * Creates the 7 Biblio database tables (`biblio_authors`, `biblio_categories`,
 * `biblio_books`, `biblio_singing_days`, `biblio_book_images`, `biblio_user_profiles`, `activity_logs`)
 * if they do not already exist.
 */
final class InstallBiblioSchema extends Migration
{
    /**
     * Creates all Biblio module tables and their primary/foreign keys.
     *
     * @return void
     */
    public function up(): void
    {
        $this->db->disableForeignKeyChecks();

        if (! $this->db->tableExists('biblio_authors') && ! $this->db->tableExists('biblioauthors')) {
            $this->forge->addField([
                'id'         => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'name'       => ['type' => 'VARCHAR', 'constraint' => 255],
                'biography'  => ['type' => 'TEXT', 'null' => true],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
                'updated_at' => ['type' => 'DATETIME', 'null' => true],
                'deleted_at' => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('name', false, false, 'idx_biblio_authors_name');
            $this->forge->addKey('deleted_at', false, false, 'idx_biblio_authors_deleted_at');
            $this->forge->createTable('biblio_authors', true);
        }

        if (! $this->db->tableExists('biblio_categories') && ! $this->db->tableExists('bibliocategorys')) {
            $this->forge->addField([
                'id'          => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'name'        => ['type' => 'VARCHAR', 'constraint' => 255],
                'description' => ['type' => 'TEXT', 'null' => true],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
                'updated_at'  => ['type' => 'DATETIME', 'null' => true],
                'deleted_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('name', false, false, 'idx_biblio_categories_name');
            $this->forge->addKey('deleted_at', false, false, 'idx_biblio_categories_deleted_at');
            $this->forge->createTable('biblio_categories', true);
        }

        if (! $this->db->tableExists('biblio_books') && ! $this->db->tableExists('bibliobooks')) {
            $this->forge->addField([
                'id'           => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'name'         => ['type' => 'VARCHAR', 'constraint' => 255],
                'author_id'    => ['type' => 'INT', 'constraint' => 11],
                'isbn'         => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'publish_date' => ['type' => 'DATE', 'null' => true],
                'description'  => ['type' => 'TEXT', 'null' => true],
                'category_id'  => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'editor'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'image'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'is_active'    => ['type' => 'TINYINT', 'constraint' => 4, 'null' => false, 'default' => 0],
                'created_at'   => ['type' => 'DATETIME', 'null' => true],
                'updated_at'   => ['type' => 'DATETIME', 'null' => true],
                'deleted_at'   => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('category_id', false, false, 'idx_biblio_books_category_id');
            $this->forge->addKey('author_id', false, false, 'idx_biblio_books_author_id');
            $this->forge->addKey('name', false, false, 'idx_biblio_books_name');
            $this->forge->addKey('isbn', false, false, 'idx_biblio_books_isbn');
            $this->forge->addKey('deleted_at', false, false, 'idx_biblio_books_deleted_at');
            $this->forge->addKey('is_active', false, false, 'idx_biblio_books_is_active');
            $isSqlite = $this->db->DBDriver === 'SQLite3';
            $this->forge->addForeignKey('author_id', 'biblio_authors', 'id', 'NO ACTION', 'NO ACTION', $isSqlite ? '' : 'fk_biblio_books_author');
            $this->forge->addForeignKey('category_id', 'biblio_categories', 'id', 'NO ACTION', 'NO ACTION', $isSqlite ? '' : 'fk_biblio_books_category');
            $this->forge->createTable('biblio_books', true);
        }

        if (! $this->db->tableExists('biblio_singing_days') && ! $this->db->tableExists('bibliosingingdays')) {
            $this->forge->addField([
                'id'         => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'book_id'    => ['type' => 'INT', 'constraint' => 11],
                'start_date' => ['type' => 'DATE'],
                'end_date'   => ['type' => 'DATE'],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
                'updated_at' => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('book_id', false, false, 'idx_biblio_singing_days_book_id');
            $this->forge->addForeignKey('book_id', 'biblio_books', 'id', 'CASCADE', 'CASCADE', $this->db->DBDriver === 'SQLite3' ? '' : 'fk_biblio_singing_days_book');
            $this->forge->createTable('biblio_singing_days', true);
        }

        if (! $this->db->tableExists('biblio_book_images') && ! $this->db->tableExists('bibliobookimages')) {
            $this->forge->addField([
                'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'book_id'    => ['type' => 'INT', 'constraint' => 11],
                'image_file' => ['type' => 'VARCHAR', 'constraint' => 255],
                'sort_order' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
                'updated_at' => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey('book_id', false, false, 'idx_biblio_book_images_book_id');
            $this->forge->addForeignKey('book_id', 'biblio_books', 'id', 'CASCADE', 'CASCADE', $this->db->DBDriver === 'SQLite3' ? '' : 'fk_biblio_book_images_book');
            $this->forge->createTable('biblio_book_images', true);
        }

        if (! $this->db->tableExists('biblio_user_profiles')) {
            $this->forge->addField([
                'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'user_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'member_card_no'       => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
                'favorite_category_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'favorite_author_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'reading_goal_annual'  => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 12],
                'curator_notes'        => ['type' => 'TEXT', 'null' => true],
                'created_at'           => ['type' => 'DATETIME', 'null' => true],
                'updated_at'           => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('user_id', 'user_id');
            $this->forge->createTable('biblio_user_profiles', true);
        }

        if (! $this->db->tableExists('activity_logs')) {
            $this->forge->addField([
                'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'user_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'module'     => ['type' => 'VARCHAR', 'constraint' => 100],
                'action'     => ['type' => 'VARCHAR', 'constraint' => 50],
                'record_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'details'    => ['type' => 'TEXT', 'null' => true],
                'ip_address' => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
                'created_at' => ['type' => 'DATETIME'],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['module', 'record_id', 'created_at'], false, false, 'idx_logs_module_record');
            $this->forge->addKey('created_at', false, false, 'idx_logs_created');
            $this->forge->createTable('activity_logs', true);
        }

        $this->db->enableForeignKeyChecks();
    }

    /**
     * Drops all Biblio module tables in reverse foreign-key dependency order.
     *
     * @return void
     */
    public function down(): void
    {
        $this->db->disableForeignKeyChecks();

        // Note: `activity_logs` is a shared cross-module audit table and is intentionally preserved on rollback.
        $this->forge->dropTable('biblio_user_profiles', true);
        $this->forge->dropTable('biblio_book_images', true);
        $this->forge->dropTable('biblio_singing_days', true);
        $this->forge->dropTable('biblio_books', true);
        $this->forge->dropTable('biblio_categories', true);
        $this->forge->dropTable('biblio_authors', true);

        $this->db->enableForeignKeyChecks();
    }
}
