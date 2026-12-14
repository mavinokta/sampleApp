<?php

declare(strict_types=1);

namespace Modules\Profile\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Restores `NOT NULL` constraints on `profiles.user_id` and `profiles.first_name`,
 * removes the 14 legacy pre-modular optional-module columns from `profiles`
 * (now owned by `rx_user_profiles` and `yxl_user_profiles`), and enforces a
 * cascading Foreign Key from `user_email_verifications.user_id` to `shield_users.id`.
 */
final class HardenProfilesAndEmailVerificationsSchema extends Migration
{
    /**
     * Foreign key name for `user_email_verifications.user_id -> shield_users.id`.
     *
     * @var string
     */
    private const UEV_FK_NAME = 'fk_uev_user_account';

    /**
     * Returns the 14 deprecated optional-module column definitions previously stored on `profiles`.
     *
     * @return array<string, array<string, mixed>>
     */
    private function legacyProfileColumns(): array
    {
        return [
            'eczane_id'               => ['type' => 'INT', 'constraint' => 13, 'null' => true],
            'eczane_name'             => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'education_level'         => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'education_field'         => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'education_field_custom'  => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'professional_skills'     => ['type' => 'TEXT', 'null' => true],
            'driving_license'         => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'native_language'         => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'foreign_languages'       => ['type' => 'TEXT', 'null' => true],
            'has_passport'            => ['type' => 'TINYINT', 'constraint' => 1, 'null' => true],
            'passport_type'           => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'visa_application_status' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'visa_appointment_date'   => ['type' => 'DATE', 'null' => true],
            'residence_city'          => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
        ];
    }

    /**
     * Hardens `profiles` and `user_email_verifications` schema constraints and removes legacy columns.
     *
     * @return void
     */
    public function up(): void
    {
        $this->db->disableForeignKeyChecks();

        try {
            if ($this->db->tableExists('profiles') && $this->db->fieldExists('user_id', 'profiles')) {
                $this->forge->modifyColumn('profiles', [
                    'user_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
                    'first_name' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => false],
                ]);

                $toDrop = [];
                foreach (array_keys($this->legacyProfileColumns()) as $legacyCol) {
                    if ($this->db->fieldExists($legacyCol, 'profiles')) {
                        $toDrop[] = $legacyCol;
                    }
                }
                if ($toDrop !== []) {
                    $this->forge->dropColumn('profiles', $toDrop);
                }
            }

            $usersTable = config('Auth')->tables['users'] ?? 'shield_users';
            if ($this->db->tableExists('user_email_verifications')
                && $this->db->tableExists($usersTable)
                && ! $this->hasUserIdForeignKey('user_email_verifications')
            ) {
                $fkName = $this->db->DBDriver === 'SQLite3' ? '' : self::UEV_FK_NAME;
                $this->forge->reset();
                $this->forge->addForeignKey('user_id', $usersTable, 'id', 'CASCADE', 'CASCADE', $fkName);
                $this->forge->processIndexes('user_email_verifications');
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Reverts the `user_email_verifications` foreign key and restores nullable legacy columns on `profiles`.
     *
     * @return void
     */
    public function down(): void
    {
        $this->db->disableForeignKeyChecks();

        try {
            if ($this->db->tableExists('user_email_verifications') && $this->hasUserIdForeignKey('user_email_verifications')) {
                $fkName = $this->findUserIdForeignKeyName('user_email_verifications');
                if ($fkName !== null) {
                    $this->forge->dropForeignKey('user_email_verifications', $fkName);
                }
            }

            if ($this->db->tableExists('profiles')) {
                $toAdd = [];
                foreach ($this->legacyProfileColumns() as $col => $def) {
                    if (! $this->db->fieldExists($col, 'profiles')) {
                        $toAdd[$col] = $def;
                    }
                }
                if ($toAdd !== []) {
                    $this->forge->addColumn('profiles', $toAdd);
                }
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Checks whether `user_id` already has a Foreign Key constraint on the target table.
     *
     * @param string $table Unprefixed table name
     *
     * @return bool
     */
    private function hasUserIdForeignKey(string $table): bool
    {
        return $this->findUserIdForeignKeyName($table) !== null;
    }

    /**
     * Finds the Foreign Key constraint name referencing `user_id` on the target table.
     *
     * @param string $table Unprefixed table name
     *
     * @return string|null Constraint name or null when absent
     */
    private function findUserIdForeignKeyName(string $table): ?string
    {
        foreach ($this->db->getForeignKeyData($table) as $fk) {
            $cols = (array) ($fk->column_name ?? []);
            if (in_array('user_id', $cols, true)) {
                return (string) ($fk->constraint_name ?? self::UEV_FK_NAME);
            }
        }

        return null;
    }
}
