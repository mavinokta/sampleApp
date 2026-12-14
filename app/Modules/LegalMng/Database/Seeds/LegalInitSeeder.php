<?php

declare(strict_types=1);

namespace Modules\LegalMng\Database\Seeds;

use CodeIgniter\Database\Seeder;
use Modules\LegalMng\Models\LegalPageModel;

/**
 * LegalInitSeeder (`app/Modules/LegalMng/Database/Seeds/LegalInitSeeder.php`)
 *
 * Seeds the 4 core legal pages (`about`, `kvkk`, `terms`, `privacy`) that are missing from
 * `legalpages` using `LegalPageModel::getDefaultTemplates()`. Idempotent; leaves existing
 * slugs untouched. Invoked during module sync and the admin "Restore Default Templates" action.
 */
final class LegalInitSeeder extends Seeder
{
    /**
     * Seeds missing default legal page templates into the database inside a transaction.
     *
     * @return void
     */
    public function run(): void
    {
        if (! $this->db->tableExists('legalpages')) {
            return;
        }

        $this->db->transBegin();
        try {
            $model         = new LegalPageModel($this->db);
            $existingRows  = $model->select('slug')->where('module_key', 'global')->findAll(100);
            $existingSlugs = array_column($existingRows, 'slug');
            $inserted      = 0;

            foreach (LegalPageModel::getDefaultTemplates() as $tpl) {
                if (in_array($tpl['slug'], $existingSlugs, true)) {
                    continue;
                }

                $model->insert([
                    'module_key'       => 'global',
                    'slug'             => $tpl['slug'],
                    'title_tr'         => $tpl['titleTr'],
                    'content_tr'       => $tpl['contentTr'],
                    'title_en'         => $tpl['titleEn'],
                    'content_en'       => $tpl['contentEn'],
                    'show_in_footer'   => $tpl['showInFooter'],
                    'show_in_register' => $tpl['showInRegister'],
                    'sort_order'       => $tpl['sortOrder'],
                    'is_active'        => 1,
                ]);
                $inserted++;
            }

            if ($this->db->transStatus() === false) {
                $this->db->transRollback();
                log_message('error', 'LegalInitSeeder transaction rolled back due to database error.');

                return;
            }
            $this->db->transCommit();

            if ($inserted > 0) {
                LegalPageModel::clearResolvedCache();
            }
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', 'LegalInitSeeder failed: ' . $e->getMessage());
        }
    }
}
