<?php

declare(strict_types=1);

namespace Modules\Biblio\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds the client IP address (`ip_address`) column to the `activity_logs` table.
 */
final class AddIpAddressToActivityLogs extends Migration
{
    /**
     * Adds the `ip_address` column if neither `ip_address` nor legacy `logIpAddress` exists.
     *
     * @return void
     */
    public function up(): void
    {
        if (
            $this->db->tableExists('activity_logs')
            && ! $this->db->fieldExists('ip_address', 'activity_logs')
            && ! $this->db->fieldExists('logIpAddress', 'activity_logs')
        ) {
            $afterCol = $this->db->fieldExists('details', 'activity_logs') ? 'details' : 'logDetails';
            $this->forge->addColumn('activity_logs', [
                'ip_address' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 45,
                    'null'       => true,
                    'default'    => null,
                    'after'      => $afterCol,
                ],
            ]);
        }
    }

    /**
     * Preserves the shared `activity_logs.ip_address` column on rollback so other audit consumers (`AuditMng`, etc.) remain intact.
     *
     * @return void
     */
    public function down(): void
    {
        // Shared `activity_logs` column is intentionally preserved on Biblio rollback (matches `InstallBiblioSchema::down()`).
    }
}
