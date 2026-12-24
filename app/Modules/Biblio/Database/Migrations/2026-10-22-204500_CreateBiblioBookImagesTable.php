<?php

declare(strict_types=1);

namespace Modules\Biblio\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Sample Migration: Creating a 1:N child gallery table (`biblio_book_images`) with a foreign key to `biblio_books`.
 */
final class CreateBiblioBookImagesTable extends Migration
{
    /**
     * Creates the `biblio_book_images` table if it does not already exist.
     *
     * @return void
     */
    public function up(): void
    {
        if ($this->db->tableExists('biblio_book_images') || $this->db->tableExists('bibliobookimages')) {
            return;
        }

        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'book_id' => [
                'type'       => 'INT',
                'constraint' => 11,
            ],
            'image_file' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'sort_order' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => false,
                'default'    => 0,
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
        $this->forge->addKey('book_id', false, false, 'idx_biblio_book_images_book_id');
        if ($this->db->tableExists('biblio_books')) {
            $this->forge->addForeignKey('book_id', 'biblio_books', 'id', 'CASCADE', 'CASCADE', $this->db->DBDriver === 'SQLite3' ? '' : 'fk_biblio_book_images_book');
        }
        $this->forge->createTable('biblio_book_images', true);
    }

    /**
     * Drops the `biblio_book_images` table if it exists.
     *
     * @return void
     */
    public function down(): void
    {
        $this->db->disableForeignKeyChecks();
        $this->forge->dropTable('biblio_book_images', true);
        $this->db->enableForeignKeyChecks();
    }
}
