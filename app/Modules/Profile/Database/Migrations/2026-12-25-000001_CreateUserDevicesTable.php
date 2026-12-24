<?php

declare(strict_types=1);

namespace Modules\Profile\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Creates the indexed `user_devices` table for authenticated browser/session tracking,
 * remote revocation tombstones, and per-device Shield remember-me selector binding.
 */
final class CreateUserDevicesTable extends Migration
{
    /**
     * Creates the `user_devices` table, indexes, and cascading Shield user foreign key.
     *
     * @return void
     */
    public function up(): void
    {
        $this->db->disableForeignKeyChecks();

        try {
            if (! $this->db->tableExists('user_devices')) {
                $this->forge->addField([
                    'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                    'user_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
                    'device_id'         => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => false],
                    'session_id'        => ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true],
                    'remember_selector' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
                    'device_name'       => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => false],
                    'device_icon'       => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => false, 'default' => 'pi-desktop'],
                    'ip_address'        => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => false],
                    'user_agent'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                    'last_active_at'    => ['type' => 'DATETIME', 'null' => false],
                    'revoked_at'        => ['type' => 'DATETIME', 'null' => true],
                    'created_at'        => ['type' => 'DATETIME', 'null' => true],
                    'updated_at'        => ['type' => 'DATETIME', 'null' => true],
                ]);
                $this->forge->addKey('id', true);
                $this->forge->addUniqueKey(['user_id', 'device_id'], 'uq_user_devices_user_device');
                $this->forge->addKey(['user_id', 'revoked_at', 'last_active_at'], false, false, 'idx_user_devices_user_active');
                $this->forge->addKey(['user_id', 'session_id'], false, false, 'idx_user_devices_user_session');
                $this->forge->addKey(['user_id', 'remember_selector'], false, false, 'idx_user_devices_user_remember');

                $usersTable = config('Auth')->tables['users'] ?? 'shield_users';
                if ($this->db->tableExists($usersTable)) {
                    $fkName = $this->db->DBDriver === 'SQLite3' ? '' : 'fk_user_devices_user';
                    $this->forge->addForeignKey('user_id', $usersTable, 'id', 'CASCADE', 'CASCADE', $fkName);
                }

                $this->forge->createTable('user_devices', true);
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Drops the `user_devices` table.
     *
     * @return void
     */
    public function down(): void
    {
        $this->db->disableForeignKeyChecks();

        try {
            $this->forge->dropTable('user_devices', true);
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }
}
