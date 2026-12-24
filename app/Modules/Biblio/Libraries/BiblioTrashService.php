<?php

declare(strict_types=1);

namespace Modules\Biblio\Libraries;

use Modules\Biblio\Models\ActivityLogModel;
use Modules\Biblio\Models\BiblioAuthorModel;
use Modules\Biblio\Models\BiblioBookImageModel;
use Modules\Biblio\Models\BiblioBookModel;
use Modules\Biblio\Models\BiblioCategoryModel;

/**
 * BiblioTrashService Library (Standalone Recycle Bin & Auto-Purge Orchestrator — Zero Traits)
 *
 * Handles book soft-delete restoration with parent dependency validation,
 * atomic relational permanent purge, orphaned disk image cleanup, and
 * scheduled trash/audit-log auto-purge maintenance.
 */
final class BiblioTrashService
{
    /** @var BiblioBookModel Book model instance */
    private BiblioBookModel $bookModel;

    /**
     * Initializes the service with a book model instance.
     *
     * @param BiblioBookModel|null $bookModel Optional pre-instantiated book model
     */
    public function __construct(?BiblioBookModel $bookModel = null)
    {
        $this->bookModel = $bookModel ?? new BiblioBookModel();
    }

    /**
     * Restores a soft-deleted book from the Recycle Bin after verifying that its
     * category and author remain active, and records a `restore` audit entry.
     *
     * @param int $id Soft-deleted book ID
     *
     * @return array{ok: bool, code?: int, message?: string}
     */
    public function restoreBook(int $id): array
    {
        $record = $this->bookModel->onlyDeleted()->find($id);
        if (! is_object($record)) {
            return [
                'ok'      => false,
                'code'    => 404,
                'message' => lang('BiblioSystem.trash.record_not_found'),
            ];
        }

        if ($record->category_id !== null) {
            $category = (new BiblioCategoryModel())->withDeleted()->find((int) $record->category_id);
            if (! $category) {
                return [
                    'ok'      => false,
                    'code'    => 400,
                    'message' => lang('BiblioSystem.trash.restore_dep_category_missing'),
                ];
            }
            if ($category->deleted_at !== null) {
                return [
                    'ok'      => false,
                    'code'    => 400,
                    'message' => lang('BiblioSystem.trash.restore_dep_category', [$category->name]),
                ];
            }
        }

        $author = (new BiblioAuthorModel())->withDeleted()->find((int) ($record->author_id ?? 0));
        if (! $author) {
            return [
                'ok'      => false,
                'code'    => 400,
                'message' => lang('BiblioSystem.trash.restore_dep_author_missing'),
            ];
        }
        if ($author->deleted_at !== null) {
            return [
                'ok'      => false,
                'code'    => 400,
                'message' => lang('BiblioSystem.trash.restore_dep_author', [$author->name]),
            ];
        }

        $db = $this->bookModel->db;
        $db->transBegin();

        try {
            $restored = $this->bookModel->builder()
                ->where('id', $id)
                ->update([
                    'deleted_at' => null,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            if (! $restored) {
                throw new \RuntimeException('Restore update returned false.');
            }

            (new ActivityLogModel())->logActivity(
                'biblio_books',
                'restore',
                $id,
                ['name' => $record->name ?? "ID: {$id}"]
            );

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Restore transaction status is false.');
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message(
                'error',
                '[Biblio] Restore failed (biblio_books#{id}): {message}',
                ['id' => $id, 'message' => $e->getMessage()]
            );

            return [
                'ok'      => false,
                'code'    => 500,
                'message' => lang('BiblioSystem.trash.restore_failed'),
            ];
        }

        return ['ok' => true];
    }

    /**
     * Permanently purges a soft-deleted book, its gallery and signing-day rows inside a transaction,
     * writes a `purge` audit log entry, and unlinks orphaned disk image files.
     *
     * @param int $id Soft-deleted book ID
     *
     * @return array{ok: bool, code?: int, message?: string}
     */
    public function purgeBook(int $id): array
    {
        $record = $this->bookModel->onlyDeleted()->find($id);
        if (! is_object($record)) {
            return [
                'ok'      => false,
                'code'    => 404,
                'message' => lang('BiblioSystem.trash.record_not_found'),
            ];
        }

        $coverFiles = ! empty($record->image) ? [(string) $record->image] : [];
        $files      = [];
        $db         = $this->bookModel->db;
        $db->transBegin();

        try {
            $files = $this->purgeBookRelations([$id], $coverFiles);

            if (! $this->bookModel->builder()->where('id', $id)->delete()) {
                throw new \RuntimeException('Purge delete returned false.');
            }

            (new ActivityLogModel())->logActivity(
                'biblio_books',
                'purge',
                $id,
                ['name' => $record->name ?? "ID: {$id}"]
            );

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Purge transaction status is false.');
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message(
                'error',
                '[Biblio] Purge failed (biblio_books#{id}): {message}',
                ['id' => $id, 'message' => $e->getMessage()]
            );

            return [
                'ok'      => false,
                'code'    => 500,
                'message' => lang('BiblioSystem.trash.purge_error'),
            ];
        }

        $this->unlinkOrphanedFiles($files);

        return ['ok' => true];
    }

    /**
     * Purges soft-deleted Biblio trash records older than `$trashDays` and activity logs older than `$logDays`
     * inside a single atomic transaction, then unlinks orphaned disk image files.
     *
     * @param list<string>|null $logModules Allowed `module` table names (defaults to `BiblioBookModel::BIBLIO_LOG_MODULES`)
     * @param int               $trashDays  Trash retention period in days
     * @param int|null          $logDays    Activity log retention period in days
     *
     * @return array{ok: bool, trashCleaned: int, logsDeleted: int}
     */
    public function runAutoPurge(?array $logModules = null, int $trashDays = 30, ?int $logDays = null): array
    {
        $modules = $logModules ?? BiblioBookService::SYSTEM_LOG_MODULES;
        if ($logDays === null) {
            $logDays = 90;
            if (function_exists('setting')) {
                try {
                    $cfgDays = (int) setting('Biblio.logRetentionDays');
                    if ($cfgDays >= 1 && $cfgDays <= 3650) {
                        $logDays = $cfgDays;
                    }
                } catch (\Throwable) {
                }
            }
        }

        $dateLimit     = date('Y-m-d H:i:s', strtotime("-{$trashDays} days"));
        $logDateLimit  = date('Y-m-d H:i:s', strtotime("-{$logDays} days"));
        $filesToDelete = [];
        $logModel      = new ActivityLogModel();
        $db            = $this->bookModel->db;

        $db->transBegin();

        try {
            $logsDeleted  = $logModel->purgeLogsOlderThan($modules, $logDateLimit);
            $booksToPurge = $this->bookModel->onlyDeleted()
                ->select('id, image')
                ->where('deleted_at <', $dateLimit)
                ->findAll();

            $bookIds    = [];
            $coverFiles = [];
            foreach ($booksToPurge as $bookRow) {
                $bookIds[] = (int) $bookRow->id;
                if (! empty($bookRow->image)) {
                    $coverFiles[] = (string) $bookRow->image;
                }
            }

            $booksDeleted = count($bookIds);
            if ($bookIds !== []) {
                $filesToDelete = $this->purgeBookRelations($bookIds, $coverFiles);
                $this->bookModel->builder()->whereIn('id', $bookIds)->delete();
            }

            $booksTable      = $db->prefixTable('biblio_books');
            $categoriesTable = $db->prefixTable('biblio_categories');
            $authorsTable    = $db->prefixTable('biblio_authors');

            $this->bookModel->builder('biblio_categories')
                ->where('deleted_at IS NOT NULL', null, false)
                ->where('deleted_at <', $dateLimit)
                ->where("NOT EXISTS (SELECT 1 FROM {$booksTable} b WHERE b.category_id = {$categoriesTable}.id)", null, false)
                ->delete();
            $categoriesDeleted = (int) $db->affectedRows();

            $this->bookModel->builder('biblio_authors')
                ->where('deleted_at IS NOT NULL', null, false)
                ->where('deleted_at <', $dateLimit)
                ->where("NOT EXISTS (SELECT 1 FROM {$booksTable} b WHERE b.author_id = {$authorsTable}.id)", null, false)
                ->delete();
            $authorsDeleted = (int) $db->affectedRows();

            $trashCleaned = $booksDeleted + $categoriesDeleted + $authorsDeleted;

            $logModel->logActivity('biblio_system', 'maintenance', 0, [
                'message' => lang('BiblioSystem.trash.autopurge_log_msg', [$trashCleaned, $logsDeleted]),
                'stats'   => [
                    'logs'       => $logsDeleted,
                    'books'      => $booksDeleted,
                    'categories' => $categoriesDeleted,
                    'authors'    => $authorsDeleted,
                ],
            ]);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Auto purge transaction status is false.');
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message(
                'error',
                '[Biblio] Auto purge failed: {message}',
                ['message' => $e->getMessage()]
            );

            return [
                'ok'           => false,
                'trashCleaned' => 0,
                'logsDeleted'  => 0,
            ];
        }

        $this->unlinkOrphanedFiles($filesToDelete);

        return [
            'ok'           => true,
            'trashCleaned' => $trashCleaned,
            'logsDeleted'  => $logsDeleted,
        ];
    }

    /**
     * Unlinks orphaned cover and gallery image files from disk after a transaction commits.
     * Deletes a file only when no book cover or gallery row still references it.
     *
     * @param list<string> $files Filenames queued for disk unlinking
     *
     * @return void
     */
    public function unlinkOrphanedFiles(array $files): void
    {
        $basenames = [];
        foreach ($files as $file) {
            $clean = basename((string) $file);
            if ($clean !== '') {
                $basenames[] = $clean;
            }
        }
        $uniqueFiles = array_values(array_unique($basenames));
        if ($uniqueFiles === []) {
            return;
        }

        $imageModel = new BiblioBookImageModel();
        foreach ($uniqueFiles as $file) {
            $coverCount   = (int) $this->bookModel->builder()->where('image', $file)->countAllResults();
            $galleryCount = (int) $imageModel->builder()->where('image_file', $file)->countAllResults();
            if (($coverCount + $galleryCount) === 0) {
                BiblioImageStorage::delete($file);
            }
        }
    }

    /**
     * Deletes gallery (`biblio_book_images`) and signing day (`biblio_singing_days`) rows for the given book IDs
     * and returns all cover + gallery image filenames queued for disk unlinking.
     *
     * @param list<int>    $bookIds    Target book IDs
     * @param list<string> $coverFiles Pre-collected cover filenames
     *
     * @return list<string>
     */
    private function purgeBookRelations(array $bookIds, array $coverFiles = []): array
    {
        if ($bookIds === []) {
            return $coverFiles;
        }

        $files       = $coverFiles;
        $galleryRows = $this->bookModel->builder('biblio_book_images')
            ->select('image_file')
            ->whereIn('book_id', $bookIds)
            ->get()
            ->getResultArray();

        foreach ($galleryRows as $gRow) {
            if (! empty($gRow['image_file'])) {
                $files[] = (string) $gRow['image_file'];
            }
        }

        $this->bookModel->builder('biblio_book_images')->whereIn('book_id', $bookIds)->delete();
        $this->bookModel->builder('biblio_singing_days')->whereIn('book_id', $bookIds)->delete();

        return $files;
    }
}
