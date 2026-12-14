<?php

declare(strict_types=1);

namespace Modules\Profile\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Profile module schema and performance indexes migration (`profiles` and `user_email_verifications`).
 *
 * Idempotent: skips indexes that already exist and only drops indexes that are present.
 */
final class AddProfilePerformanceIndexes extends Migration
{
    /** @var array<string, array<string, list<string>>> */
    private array $indexes = [
        'profiles' => [
            'idx_profile_full_name'    => ['full_name'],
            'idx_profile_country_city' => ['country', 'city'],
        ],
        'user_email_verifications' => [
            'idx_uev_user_verified_expires' => ['user_id', 'verified_at', 'expires_at'],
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

        return isset($indexes[$index]) || isset($indexes[$this->db->DBPrefix . $index]);
    }

    /**
     * Ensures the `profiles` and `user_email_verifications` tables and their performance indexes exist.
     *
     * @return void
     */
    public function up(): void
    {
        $this->db->disableForeignKeyChecks();

        try {
            if (! $this->db->tableExists('profiles')) {
                $this->forge->addField([
                    'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                    'user_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
                    'first_name'         => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => false],
                    'last_name'          => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
                    'full_name'          => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                    'phone_country_code' => ['type' => 'VARCHAR', 'constraint' => 5, 'null' => true],
                    'phone'              => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                    'age'                => ['type' => 'VARCHAR', 'constraint' => 3, 'null' => true],
                    'gender'             => ['type' => 'VARCHAR', 'constraint' => 16, 'null' => true],
                    'country'            => ['type' => 'VARCHAR', 'constraint' => 8, 'null' => true],
                    'city'               => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                    'nationality'        => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
                    'image'              => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                    'notes'              => ['type' => 'TEXT', 'null' => true],
                    'created_at'         => ['type' => 'DATETIME', 'null' => true],
                    'updated_at'         => ['type' => 'DATETIME', 'null' => true],
                ]);
                $this->forge->addKey('id', true);
                $this->forge->addUniqueKey('user_id', 'unique_user');
                $this->forge->addKey('full_name', false, false, 'idx_profile_full_name');
                $this->forge->addKey(['country', 'city'], false, false, 'idx_profile_country_city');
                $usersTable = config('Auth')->tables['users'] ?? 'shield_users';
                if ($this->db->tableExists($usersTable)) {
                    $fkName = $this->db->DBDriver === 'SQLite3' ? '' : 'fk_user_account';
                    $this->forge->addForeignKey('user_id', $usersTable, 'id', 'CASCADE', 'CASCADE', $fkName);
                }
                $this->forge->createTable('profiles', true);
            } elseif (! $this->db->fieldExists('notes', 'profiles') && ! $this->db->fieldExists('profileNotes', 'profiles')) {
                $afterCol = $this->db->fieldExists('image', 'profiles') ? 'image' : 'profileImage';
                $this->forge->addColumn('profiles', [
                    'notes' => [
                        'type'  => 'TEXT',
                        'null'  => true,
                        'after' => $afterCol,
                    ],
                ]);
            }

            if (! $this->db->tableExists('user_email_verifications')) {
                $this->forge->addField([
                    'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                    'user_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
                    'current_email' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
                    'new_email'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
                    'token'         => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => false],
                    'code'          => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => false],
                    'expires_at'    => ['type' => 'DATETIME', 'null' => false],
                    'verified_at'   => ['type' => 'DATETIME', 'null' => true],
                    'created_at'    => ['type' => 'DATETIME', 'null' => true],
                ]);
                $this->forge->addKey('id', true);
                $this->forge->addKey('user_id', false, false, 'idx_uev_user_id');
                $this->forge->addKey('token', false, false, 'idx_uev_token');
                $this->forge->addKey('code', false, false, 'idx_uev_code');
                $this->forge->addKey(['user_id', 'verified_at', 'expires_at'], false, false, 'idx_uev_user_verified_expires');
                $usersTable = config('Auth')->tables['users'] ?? 'shield_users';
                if ($this->db->tableExists($usersTable)) {
                    $uevFkName = $this->db->DBDriver === 'SQLite3' ? '' : 'fk_uev_user_account';
                    $this->forge->addForeignKey('user_id', $usersTable, 'id', 'CASCADE', 'CASCADE', $uevFkName);
                }
                $this->forge->createTable('user_email_verifications', true);
            }

            foreach ($this->indexes as $table => $defs) {
                if (! $this->db->tableExists($table)) {
                    continue;
                }
                $added = false;
                $this->forge->reset();
                foreach ($defs as $name => $cols) {
                    if ($this->indexExists($table, $name)) {
                        continue;
                    }
                    $allColsExist = true;
                    foreach ($cols as $colName) {
                        if (! $this->db->fieldExists($colName, $table)) {
                            $allColsExist = false;
                            break;
                        }
                    }
                    if (! $allColsExist) {
                        continue;
                    }
                    $this->forge->addKey($cols, false, false, $name);
                    $added = true;
                }
                if ($added) {
                    $this->forge->processIndexes($table);
                }
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Drops the performance indexes added by this migration.
     *
     * @return void
     */
    public function down(): void
    {
        $this->db->disableForeignKeyChecks();

        try {
            foreach ($this->indexes as $table => $defs) {
                if (! $this->db->tableExists($table)) {
                    continue;
                }
                foreach (array_keys($defs) as $name) {
                    if ($this->indexExists($table, $name)) {
                        $this->forge->dropKey($table, $name, false);
                    }
                }
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }
}
