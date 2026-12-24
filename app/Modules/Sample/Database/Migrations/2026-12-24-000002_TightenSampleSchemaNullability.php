<?php

declare(strict_types=1);

namespace Modules\Sample\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tightens `sample_profiles.signature` nullability to `NOT NULL` so live DB schema
 * matches `SampleValidation::getProfileRules()` (`required|min_length[2]|max_length[191]`).
 */
final class TightenSampleSchemaNullability extends Migration
{
    /**
     * Enforces `NOT NULL DEFAULT 'Hello World!'` on `sample_profiles.signature`.
     *
     * @return void
     */
    public function up(): void
    {
        if (! $this->db->tableExists('sample_profiles') || ! $this->db->fieldExists('signature', 'sample_profiles')) {
            return;
        }

        $this->forge->modifyColumn('sample_profiles', [
            'signature' => [
                'type'       => 'VARCHAR',
                'constraint' => 191,
                'null'       => false,
                'default'    => 'Hello World!',
            ],
        ]);
    }

    /**
     * Reverts `sample_profiles.signature` back to nullable `VARCHAR(191)`.
     *
     * @return void
     */
    public function down(): void
    {
        if (! $this->db->tableExists('sample_profiles') || ! $this->db->fieldExists('signature', 'sample_profiles')) {
            return;
        }

        $this->forge->modifyColumn('sample_profiles', [
            'signature' => [
                'type'       => 'VARCHAR',
                'constraint' => 191,
                'null'       => true,
                'default'    => 'Hello World!',
            ],
        ]);
    }
}
