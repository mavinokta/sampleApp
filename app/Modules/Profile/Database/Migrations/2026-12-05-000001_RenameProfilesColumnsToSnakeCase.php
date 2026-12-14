<?php

declare(strict_types=1);

namespace Modules\Profile\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Renames all camelCase columns in `profiles` to canonical `snake_case`
 * using idempotent `Forge::modifyColumn()` with `fieldExists()` guards and zero data loss.
 */
final class RenameProfilesColumnsToSnakeCase extends Migration
{
    /**
     * Returns canonical `oldCamelCase => [newSnakeCase, forgeDefinition]` mappings for `profiles`.
     *
     * @return array<string, array{new: string, def: array<string, mixed>}>
     */
    private function columnMap(): array
    {
        return [
            'profileId'                    => ['new' => 'id', 'def' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true]],
            'profileUserId'                => ['new' => 'user_id', 'def' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false]],
            'profileFirstName'             => ['new' => 'first_name', 'def' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => false]],
            'profileLastName'              => ['new' => 'last_name', 'def' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true]],
            'profileFullName'              => ['new' => 'full_name', 'def' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true]],
            'profileEczaneId'              => ['new' => 'eczane_id', 'def' => ['type' => 'INT', 'constraint' => 13, 'null' => true]],
            'profileEczaneName'            => ['new' => 'eczane_name', 'def' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true]],
            'profilePhoneCountryCode'      => ['new' => 'phone_country_code', 'def' => ['type' => 'VARCHAR', 'constraint' => 5, 'null' => true]],
            'profilePhone'                 => ['new' => 'phone', 'def' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true]],
            'profileAge'                   => ['new' => 'age', 'def' => ['type' => 'VARCHAR', 'constraint' => 3, 'null' => true]],
            'profileGender'                => ['new' => 'gender', 'def' => ['type' => 'VARCHAR', 'constraint' => 16, 'null' => true]],
            'profileCountry'               => ['new' => 'country', 'def' => ['type' => 'VARCHAR', 'constraint' => 8, 'null' => true]],
            'profileCity'                  => ['new' => 'city', 'def' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true]],
            'profileNationality'           => ['new' => 'nationality', 'def' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true]],
            'profileEducationLevel'        => ['new' => 'education_level', 'def' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true]],
            'profileImage'                 => ['new' => 'image', 'def' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true]],
            'profileNotes'                 => ['new' => 'notes', 'def' => ['type' => 'TEXT', 'null' => true]],
            'profileEducationField'        => ['new' => 'education_field', 'def' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true]],
            'profileEducationFieldCustom'  => ['new' => 'education_field_custom', 'def' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true]],
            'profileProfessionalSkills'    => ['new' => 'professional_skills', 'def' => ['type' => 'TEXT', 'null' => true]],
            'profileDrivingLicense'        => ['new' => 'driving_license', 'def' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true]],
            'profileNativeLanguage'        => ['new' => 'native_language', 'def' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true]],
            'profileForeignLanguages'      => ['new' => 'foreign_languages', 'def' => ['type' => 'TEXT', 'null' => true]],
            'profileHasPassport'           => ['new' => 'has_passport', 'def' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => true]],
            'profilePassportType'          => ['new' => 'passport_type', 'def' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true]],
            'profileVisaApplicationStatus' => ['new' => 'visa_application_status', 'def' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true]],
            'profileVisaAppointmentDate'   => ['new' => 'visa_appointment_date', 'def' => ['type' => 'DATE', 'null' => true]],
            'profileResidenceCity'         => ['new' => 'residence_city', 'def' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true]],
            'profileCreatedAt'             => ['new' => 'created_at', 'def' => ['type' => 'DATETIME', 'null' => true]],
            'profileUpdatedAt'             => ['new' => 'updated_at', 'def' => ['type' => 'DATETIME', 'null' => true]],
        ];
    }

    /**
     * Renames all columns in `profiles` either to `snake_case` or back to `camelCase`.
     *
     * @param bool $reverse When true, reverts `snake_case` columns back to legacy `camelCase`
     *
     * @return void
     */
    private function applyColumnRenames(bool $reverse): void
    {
        if (! $this->db->tableExists('profiles')) {
            return;
        }

        $this->db->disableForeignKeyChecks();

        try {
            $changes = [];
            foreach ($this->columnMap() as $oldName => $spec) {
                $from = $reverse ? $spec['new'] : $oldName;
                $to   = $reverse ? $oldName : $spec['new'];

                if ($this->db->fieldExists($from, 'profiles') && ! $this->db->fieldExists($to, 'profiles')) {
                    $changes[$from] = array_merge(['name' => $to], $spec['def']);
                }
            }

            if ($changes !== []) {
                $this->forge->modifyColumn('profiles', $changes);
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }
    }

    /**
     * Migrates `profiles` columns from `camelCase` to `snake_case`.
     *
     * @return void
     */
    public function up(): void
    {
        $this->applyColumnRenames(false);
    }

    /**
     * Reverts `profiles` columns back to legacy `camelCase`.
     *
     * @return void
     */
    public function down(): void
    {
        $this->applyColumnRenames(true);
    }
}
