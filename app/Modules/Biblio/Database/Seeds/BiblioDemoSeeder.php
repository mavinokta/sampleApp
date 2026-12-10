<?php

declare(strict_types=1);

namespace Modules\Biblio\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * BiblioDemoSeeder (Gold Standard Module Demo Data Seeder)
 *
 * -----------------------------------------------------------------------------
 * USAGE:
 * From the terminal (CLI):
 *   php spark db:seed "Modules\Biblio\Database\Seeds\BiblioDemoSeeder"
 *
 * FEATURES:
 * - Idempotent (Safe to Re-run): Does not create duplicate records if the same
 *   author, category, or ISBN already exists in the database; only inserts
 *   missing sample records and signing day schedules.
 * - Plug-and-Play Compatible: Travels with the module under
 *   `app/Modules/Biblio/Database/Seeds/`.
 * -----------------------------------------------------------------------------
 */
final class BiblioDemoSeeder extends Seeder
{
    /**
     * Seeds idempotent sample categories, authors, books, signing days, and an initial audit log entry.
     *
     * @return void
     */
    public function run(): void
    {
        $now = date('Y-m-d H:i:s');

        $this->db->transBegin();

        try {
            // 1. Sample Categories
            $categories = [
                [
                    'name'        => 'Dünya Klasikleri',
                    'description' => 'Dünya edebiyatına yön vermiş ölümsüz başyapıtlar ve edebi klasikler.',
                ],
                [
                    'name'        => 'Türk Edebiyatı',
                    'description' => 'Modern ve klasik Türk edebiyatının seçkin roman, öykü ve inceleme eserleri.',
                ],
                [
                    'name'        => 'Bilim & Felsefe',
                    'description' => 'Popüler bilim, bilim tarihi, düşünce ve felsefe araştırmaları.',
                ],
                [
                    'name'        => 'Yazılım & Mimari',
                    'description' => 'Temiz kod, kurumsal yazılım mimarisi ve tasarım desenleri kaynakları.',
                ],
            ];

            $categoryMap = [];
            foreach ($categories as $cat) {
                $existing = $this->db->table('biblio_categories')
                    ->where('name', $cat['name'])
                    ->get()
                    ->getRow();

                if ($existing) {
                    if ($existing->deleted_at !== null) {
                        $this->db->table('biblio_categories')
                            ->where('id', $existing->id)
                            ->update(['deleted_at' => null, 'updated_at' => $now]);
                    }
                    $categoryMap[$cat['name']] = (int) $existing->id;
                } else {
                    $this->db->table('biblio_categories')->insert([
                        'name'        => $cat['name'],
                        'description' => $cat['description'],
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ]);
                    $categoryMap[$cat['name']] = (int) $this->db->insertID();
                }
            }

            // 2. Sample Authors
            $authors = [
                [
                    'name'      => 'Sabahattin Ali',
                    'biography' => 'Türk edebiyatının toplumcu gerçekçi ve lirik anlatımıyla tanınan usta roman ve öykü yazarı (1907–1948).',
                ],
                [
                    'name'      => 'Ahmet Hamdi Tanpınar',
                    'biography' => 'Zaman, rüya, musiki ve medeniyet değişimini derinlikli bir üslupla işleyen şair, romancı ve edebiyat tarihçisi (1901–1962).',
                ],
                [
                    'name'      => 'Fyodor Dostoyevski',
                    'biography' => 'İnsan psikolojisinin derinliklerini ve ahlaki ikilemleri inceleyen Rus ve dünya edebiyatının en büyük romancılarından biri (1821–1881).',
                ],
                [
                    'name'      => 'Robert C. Martin',
                    'biography' => 'Clean Code ve Clean Architecture kavramlarının öncüsü, yazılım mühendisliği eğitmeni ve yazar.',
                ],
            ];

            $authorMap = [];
            foreach ($authors as $aut) {
                $existing = $this->db->table('biblio_authors')
                    ->where('name', $aut['name'])
                    ->get()
                    ->getRow();

                if ($existing) {
                    if ($existing->deleted_at !== null) {
                        $this->db->table('biblio_authors')
                            ->where('id', $existing->id)
                            ->update(['deleted_at' => null, 'updated_at' => $now]);
                    }
                    $authorMap[$aut['name']] = (int) $existing->id;
                } else {
                    $this->db->table('biblio_authors')->insert([
                        'name'       => $aut['name'],
                        'biography'  => $aut['biography'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $authorMap[$aut['name']] = (int) $this->db->insertID();
                }
            }

            // 3. Sample Books
            $books = [
                [
                    'name'         => 'Saatleri Ayarlama Enstitüsü',
                    'author'       => 'Ahmet Hamdi Tanpınar',
                    'category'     => 'Türk Edebiyatı',
                    'isbn'         => '9789759955762',
                    'publish_date' => '1961-05-15',
                    'editor'       => 'Dergâh Yayınları',
                    'description'  => 'Doğu ile Batı arasında bocalayan toplumun modernleşme serüvenini ironik ve derinlikli bir kurguyla anlatan başyapıt.',
                    'is_active'    => 1,
                    'singing_days' => [
                        ['start' => '2026-11-10', 'end' => '2026-11-15'],
                    ],
                ],
                [
                    'name'         => 'Kürk Mantolu Madonna',
                    'author'       => 'Sabahattin Ali',
                    'category'     => 'Türk Edebiyatı',
                    'isbn'         => '9789753638029',
                    'publish_date' => '1943-01-10',
                    'editor'       => 'Yapı Kredi Yayınları',
                    'description'  => 'Raif Efendi ile Maria Puder arasındaki unutulmaz ruhsal yakınlığı ve yabancılaşmayı anlatan klasik roman.',
                    'is_active'    => 1,
                    'singing_days' => [
                        ['start' => '2026-12-01', 'end' => '2026-12-05'],
                    ],
                ],
                [
                    'name'         => 'Suç ve Ceza',
                    'author'       => 'Fyodor Dostoyevski',
                    'category'     => 'Dünya Klasikleri',
                    'isbn'         => '9789754589023',
                    'publish_date' => '1866-11-01',
                    'editor'       => 'Hasan Âli Yücel Klasikleri',
                    'description'  => 'Raskolnikov karakteri üzerinden vicdan, suç, adalet ve kefaret kavramlarını sorgulayan dünya klasiği.',
                    'is_active'    => 1,
                    'singing_days' => [],
                ],
                [
                    'name'         => 'Clean Architecture (Temiz Mimari)',
                    'author'       => 'Robert C. Martin',
                    'category'     => 'Yazılım & Mimari',
                    'isbn'         => '9780134494166',
                    'publish_date' => '2017-09-20',
                    'editor'       => 'Prentice Hall',
                    'description'  => 'Modüler, sürdürülebilir ve bağımlılıklardan izole kurumsal yazılım mimarisi prensipleri rehberi.',
                    'is_active'    => 1,
                    'singing_days' => [],
                ],
            ];

            foreach ($books as $b) {
                $existingBook = $this->db->table('biblio_books')
                    ->groupStart()
                    ->where('isbn', $b['isbn'])
                    ->orWhere('name', $b['name'])
                    ->groupEnd()
                    ->get()
                    ->getRow();

                $authorId   = $authorMap[$b['author']] ?? 0;
                $categoryId = $categoryMap[$b['category']] ?? 0;
                if ($authorId <= 0 || $categoryId <= 0) {
                    continue;
                }
                if ($existingBook) {
                    if ($existingBook->deleted_at !== null) {
                        $this->db->table('biblio_books')
                            ->where('id', (int) $existingBook->id)
                            ->update([
                                'deleted_at' => null,
                                'updated_at' => $now,
                            ]);
                    }
                    continue;
                }

                $this->db->table('biblio_books')->insert([
                    'name'         => $b['name'],
                    'author_id'    => $authorId,
                    'category_id'  => $categoryId,
                    'isbn'         => $b['isbn'],
                    'publish_date' => $b['publish_date'],
                    'editor'       => $b['editor'],
                    'description'  => $b['description'],
                    'image'        => null,
                    'is_active'    => $b['is_active'],
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);

                $newBookId = (int) $this->db->insertID();

                if ($newBookId > 0 && ! empty($b['singing_days'])) {
                    foreach ($b['singing_days'] as $sd) {
                        $this->db->table('biblio_singing_days')->insert([
                            'book_id'    => $newBookId,
                            'start_date' => $sd['start'],
                            'end_date'   => $sd['end'],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            // 4. Normalize any legacy camelCase `module` entries in shared activity_logs
            $legacyModuleMap = [
                'bibliobooks'        => 'biblio_books',
                'biblioauthors'      => 'biblio_authors',
                'bibliocategorys'    => 'biblio_categories',
                'bibliobookimages'   => 'biblio_book_images',
                'bibliosingingdays'  => 'biblio_singing_days',
                'bibliouserprofiles' => 'biblio_user_profiles',
            ];
            foreach ($legacyModuleMap as $legacyMod => $snakeMod) {
                $this->db->table('activity_logs')
                    ->where('module', $legacyMod)
                    ->update(['module' => $snakeMod]);
            }

            // 5. Initial system activity log (if no seed log exists yet)
            $hasSeedLog = $this->db->table('activity_logs')
                ->where('module', 'system')
                ->where('action', 'create')
                ->countAllResults();

            if ($hasSeedLog === 0) {
                $this->db->table('activity_logs')->insert([
                    'user_id'    => null,
                    'module'     => 'system',
                    'action'     => 'create',
                    'record_id'  => 0,
                    'details'    => json_encode(['message' => 'Biblio demo catalog data seeded.'], JSON_UNESCAPED_UNICODE),
                    'ip_address' => '127.0.0.1',
                    'created_at' => $now,
                ]);
            }

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('BiblioDemoSeeder transaction failed.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }
}
