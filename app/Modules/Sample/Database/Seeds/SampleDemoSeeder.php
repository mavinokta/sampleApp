<?php

declare(strict_types=1);

namespace Modules\Sample\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * SampleDemoSeeder (Idempotent Demo Seeder for the Sample Reference Module)
 *
 * Seeds or restores the initial "Hello World!" welcome record (#1) into `sample_items`.
 */
final class SampleDemoSeeder extends Seeder
{
    /**
     * Ensures the default Sample welcome record (#1) exists and is active.
     *
     * @return void
     */
    public function run(): void
    {
        if (! $this->db->tableExists('sample_items')) {
            return;
        }

        $this->db->transBegin();

        try {
            $now  = date('Y-m-d H:i:s');
            $row1 = $this->db->table('sample_items')->where('id', 1)->get()->getRowArray();

            if (! is_array($row1)) {
                $this->db->table('sample_items')->insert([
                    'id'          => 1,
                    'name'        => 'Hello World!',
                    'description' => lang('Sample.view.default_hello_desc'),
                    'is_active'   => 1,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                    'deleted_at'  => null,
                ]);
            } elseif ($row1['deleted_at'] !== null) {
                $this->db->table('sample_items')->where('id', 1)->update([
                    'deleted_at' => null,
                    'is_active'  => 1,
                    'updated_at' => $now,
                ]);
            }

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                log_message('error', '[SampleDemoSeeder] Transaction failed while seeding sample_items.');
            } else {
                $this->db->transCommit();
            }
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', '[SampleDemoSeeder] Failed to seed sample_items: {msg}', ['msg' => $e->getMessage()]);
            throw $e;
        }
    }
}
