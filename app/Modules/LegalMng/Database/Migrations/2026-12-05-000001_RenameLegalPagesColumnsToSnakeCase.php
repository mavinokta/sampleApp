<?php

declare(strict_types=1);

namespace Modules\LegalMng\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Renames legacy `camelCase` columns on `legalpages` to official CI4 `snake_case`.
 *
 * Idempotent: inspects `fieldExists()` before invoking `Forge::modifyColumn()`
 * so live rows and auto-increment values remain intact.
 */
final class RenameLegalPagesColumnsToSnakeCase extends Migration
{
    /**
     * Renames all `legalpages` columns from `camelCase` to `snake_case`.
     *
     * @return void
     */
    public function up(): void
    {
        if (! $this->db->tableExists('legalpages')) {
            return;
        }

        $columns = [
            'pageId'             => ['name' => 'id', 'type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'pageModuleKey'      => ['name' => 'module_key', 'type' => 'VARCHAR', 'constraint' => 64, 'default' => 'global'],
            'pageSlug'           => ['name' => 'slug', 'type' => 'VARCHAR', 'constraint' => 64],
            'pageTitleTr'        => ['name' => 'title_tr', 'type' => 'VARCHAR', 'constraint' => 255],
            'pageContentTr'      => ['name' => 'content_tr', 'type' => 'MEDIUMTEXT'],
            'pageTitleEn'        => ['name' => 'title_en', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'pageContentEn'      => ['name' => 'content_en', 'type' => 'MEDIUMTEXT', 'null' => true],
            'pageShowInFooter'   => ['name' => 'show_in_footer', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'pageShowInRegister' => ['name' => 'show_in_register', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'pageSortOrder'      => ['name' => 'sort_order', 'type' => 'INT', 'constraint' => 11, 'default' => 1],
            'pageActive'         => ['name' => 'is_active', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'pageCreatedAt'      => ['name' => 'created_at', 'type' => 'DATETIME', 'null' => true],
            'pageUpdatedAt'      => ['name' => 'updated_at', 'type' => 'DATETIME', 'null' => true],
        ];

        foreach ($columns as $oldName => $definition) {
            if ($this->db->fieldExists($oldName, 'legalpages') && ! $this->db->fieldExists($definition['name'], 'legalpages')) {
                $this->forge->modifyColumn('legalpages', [$oldName => $definition]);
            }
        }
    }

    /**
     * Reverts `legalpages` column names back to legacy `camelCase`.
     *
     * @return void
     */
    public function down(): void
    {
        if (! $this->db->tableExists('legalpages')) {
            return;
        }

        $columns = [
            'id'               => ['name' => 'pageId', 'type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'module_key'       => ['name' => 'pageModuleKey', 'type' => 'VARCHAR', 'constraint' => 64, 'default' => 'global'],
            'slug'             => ['name' => 'pageSlug', 'type' => 'VARCHAR', 'constraint' => 64],
            'title_tr'         => ['name' => 'pageTitleTr', 'type' => 'VARCHAR', 'constraint' => 255],
            'content_tr'       => ['name' => 'pageContentTr', 'type' => 'MEDIUMTEXT'],
            'title_en'         => ['name' => 'pageTitleEn', 'type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'content_en'       => ['name' => 'pageContentEn', 'type' => 'MEDIUMTEXT', 'null' => true],
            'show_in_footer'   => ['name' => 'pageShowInFooter', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'show_in_register' => ['name' => 'pageShowInRegister', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'sort_order'       => ['name' => 'pageSortOrder', 'type' => 'INT', 'constraint' => 11, 'default' => 1],
            'is_active'        => ['name' => 'pageActive', 'type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'       => ['name' => 'pageCreatedAt', 'type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['name' => 'pageUpdatedAt', 'type' => 'DATETIME', 'null' => true],
        ];

        foreach ($columns as $oldName => $definition) {
            if ($this->db->fieldExists($oldName, 'legalpages') && ! $this->db->fieldExists($definition['name'], 'legalpages')) {
                $this->forge->modifyColumn('legalpages', [$oldName => $definition]);
            }
        }
    }
}
