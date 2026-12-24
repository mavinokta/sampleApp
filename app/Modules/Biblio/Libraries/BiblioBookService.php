<?php

declare(strict_types=1);

namespace Modules\Biblio\Libraries;

use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\Files\UploadedFile;
use Modules\Biblio\Models\BiblioAuthorModel;
use Modules\Biblio\Models\BiblioBookImageModel;
use Modules\Biblio\Models\BiblioBookModel;
use Modules\Biblio\Models\BiblioCategoryModel;
use Modules\Biblio\Models\BiblioSingingDayModel;

/**
 * BiblioBookService (Multi-Model Book Persistence, Bulk Action & Pagination Library)
 *
 * Coordinates relational book operations that span `BiblioBookModel`, `BiblioBookImageModel`,
 * `BiblioSingingDayModel`, `BiblioAuthorModel`, `BiblioCategoryModel`, and `BiblioImageStorage`
 * without using traits or merging `create` (`save`) and `update` flows.
 */
final class BiblioBookService
{
    /**
     * Allowed per-page options across Biblio list, logs, and trash bin screens.
     *
     * @var list<int>
     */
    private const PER_PAGE_OPTIONS = [10, 15, 20, 50, 100];

    /**
     * Maximum number of records allowed in a single bulk operation.
     *
     * @var int
     */
    public const BULK_MAX_ITEMS = 500;

    /**
     * Activity log modules covered by the Biblio system logs screen.
     *
     * @var list<string>
     */
    public const SYSTEM_LOG_MODULES = [...BiblioBookModel::BIBLIO_LOG_MODULES, 'biblio_system'];

    /**
     * Checks uploaded gallery files for PHP INI/form size overflow errors (`SEC-03`).
     *
     * @param array<int, UploadedFile>|null $files Uploaded gallery file list
     *
     * @return string|null Localized error message when a file exceeds server upload limits, otherwise null
     */
    public static function validateGalleryUploadErrors(?array $files): ?string
    {
        if (! is_array($files) || $files === []) {
            return null;
        }

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $err = $file->getError();
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                return lang('Book.validation.image.max_size');
            }
        }

        return null;
    }

    /**
     * Resolves the effective per-page limit from the request or `setting('Biblio.defaultPerPage')`.
     *
     * @param int|null $requested     Explicitly requested limit (`null` or `<= 0` uses default setting)
     * @param bool     $strictOptions When true, restricts the result to `self::PER_PAGE_OPTIONS`
     *
     * @return int
     */
    public static function resolvePerPageLimit(?int $requested = null, bool $strictOptions = true): int
    {
        if ($requested !== null && $requested > 0) {
            if ($strictOptions) {
                if (in_array($requested, self::PER_PAGE_OPTIONS, true)) {
                    return $requested;
                }
            } else {
                return min(100, max(1, $requested));
            }
        }

        if (function_exists('setting')) {
            try {
                $cfg = (int) (setting('Biblio.defaultPerPage') ?: 10);
                if ($strictOptions) {
                    return in_array($cfg, self::PER_PAGE_OPTIONS, true) ? $cfg : 10;
                }

                return min(100, max(1, $cfg));
            } catch (\Throwable) {
            }
        }

        return 10;
    }

    /**
     * Clamps a 1-based page number to the valid `[1..maxPage]` range for the given total record count and page size.
     *
     * @param int $page    Requested 1-based page number
     * @param int $total   Total matching record count
     * @param int $perPage Records per page
     *
     * @return int
     */
    public static function clampPage(int $page, int $total, int $perPage): int
    {
        $maxPage = max(1, (int) ceil($total / max(1, $perPage)));

        return min(max(1, $page), $maxPage);
    }

    /**
     * Counts soft-deleted records across books, authors, and categories.
     *
     * @param BiblioBookModel|null     $bookModel     Optional pre-instantiated book model
     * @param BiblioAuthorModel|null   $authorModel   Optional pre-instantiated author model
     * @param BiblioCategoryModel|null $categoryModel Optional pre-instantiated category model
     *
     * @return array{books: int, authors: int, categories: int}
     */
    public static function getTrashCounts(
        ?BiblioBookModel $bookModel = null,
        ?BiblioAuthorModel $authorModel = null,
        ?BiblioCategoryModel $categoryModel = null
    ): array {
        return [
            'books'      => (int) ($bookModel ?? new BiblioBookModel())->onlyDeleted()->countAllResults(),
            'authors'    => (int) ($authorModel ?? new BiblioAuthorModel())->onlyDeleted()->countAllResults(),
            'categories' => (int) ($categoryModel ?? new BiblioCategoryModel())->onlyDeleted()->countAllResults(),
        ];
    }

    /**
     * Normalizes the trash bin module key (`books` | `authors` | `categories`).
     *
     * @param string $module Raw trash module segment
     *
     * @return string
     */
    public static function normalizeTrashModule(string $module): string
    {
        return in_array($module, ['books', 'authors', 'categories'], true) ? $module : 'books';
    }

    /**
     * Sanitizes the trash bin search string (`trim` + max 200 characters).
     *
     * @param mixed $rawSearch Raw search input from request
     *
     * @return string
     */
    public static function sanitizeTrashSearch(mixed $rawSearch): string
    {
        return is_scalar($rawSearch) ? mb_substr(trim((string) $rawSearch), 0, 200) : '';
    }

    /**
     * Resolves the target Model instance for a trash bin module key (`books` | `authors` | `categories`).
     *
     * @param string                   $module        Trash module key
     * @param BiblioBookModel|null     $bookModel     Optional pre-instantiated book model
     * @param BiblioAuthorModel|null   $authorModel   Optional pre-instantiated author model
     * @param BiblioCategoryModel|null $categoryModel Optional pre-instantiated category model
     *
     * @return BiblioBookModel|BiblioAuthorModel|BiblioCategoryModel|null
     */
    public static function resolveTrashModel(
        string $module,
        ?BiblioBookModel $bookModel = null,
        ?BiblioAuthorModel $authorModel = null,
        ?BiblioCategoryModel $categoryModel = null
    ): BiblioBookModel|BiblioAuthorModel|BiblioCategoryModel|null {
        return match ($module) {
            'books'      => $bookModel ?? new BiblioBookModel(),
            'authors'    => $authorModel ?? new BiblioAuthorModel(),
            'categories' => $categoryModel ?? new BiblioCategoryModel(),
            default      => null,
        };
    }

    /**
     * Executes bulk restore (`restore`) or bulk permanent purge (`purge`) on selected trash bin records.
     *
     * @param BiblioBookModel|BiblioAuthorModel|BiblioCategoryModel $model  Target trash model
     * @param list<int>                                             $ids    Validated positive record IDs
     * @param string                                                $action `'restore'` or `'purge'`
     *
     * @return array{success: bool, message: string, processed: int, skipped: int}
     */
    public static function executeBulkTrashAction(
        BiblioBookModel|BiblioAuthorModel|BiblioCategoryModel $model,
        array $ids,
        string $action
    ): array {
        $processed = 0;
        $skipped   = 0;

        foreach ($ids as $id) {
            $result = $action === 'purge'
                ? $model->purgeTrashedRecord($id)
                : $model->restoreTrashedRecord($id);
            if ($result['ok']) {
                $processed++;
            } else {
                $skipped++;
            }
        }

        if ($action === 'purge') {
            $msg = $skipped > 0
                ? lang('BiblioSystem.trash.bulk_purge_partial', [$processed, $skipped])
                : lang('BiblioSystem.trash.bulk_purge_success', [$processed]);
        } else {
            $msg = $skipped > 0
                ? lang('BiblioSystem.trash.bulk_restore_partial', [$processed, $skipped])
                : lang('BiblioSystem.trash.bulk_restore_success', [$processed]);
        }

        return [
            'success'   => ! ($processed === 0 && $skipped > 0),
            'message'   => $msg,
            'processed' => $processed,
            'skipped'   => $skipped,
        ];
    }

    /**
     * Prepares live summary metrics and recent book records for the Biblio Dashboard AddTab.
     *
     * @return array{booksCount: int, authorsCount: int, categoriesCount: int, trashedCount: int, recentBooks: list<array{id: int, name: string, isbn: string, is_active: int}>, permissions: array{bookAccess: bool, bookView: bool, bookAction: bool, authorAccess: bool, categoryAccess: bool, adminAccess: bool}}
     */
    public static function getDashboardTabData(): array
    {
        $booksCount      = 0;
        $authorsCount    = 0;
        $categoriesCount = 0;
        $trashedCount    = 0;
        $recentBooks     = [];

        try {
            $bookModel       = new BiblioBookModel();
            $authorModel     = new BiblioAuthorModel();
            $categoryModel   = new BiblioCategoryModel();
            $booksCount      = (int) $bookModel->countAllResults();
            $authorsCount    = (int) $authorModel->countAllResults();
            $categoriesCount = (int) $categoryModel->countAllResults();
            $trashCounts     = self::getTrashCounts($bookModel, $authorModel, $categoryModel);
            $trashedCount    = $trashCounts['books'] + $trashCounts['authors'] + $trashCounts['categories'];
            $recentBooks     = $bookModel->getRecentBooksSummary(5);
        } catch (\Throwable) {
            // Gracefully return zeroed counters if database tables are not yet migrated
        }

        $user = function_exists('auth') ? auth()->user() : null;

        return [
            'booksCount'      => $booksCount,
            'authorsCount'    => $authorsCount,
            'categoriesCount' => $categoriesCount,
            'trashedCount'    => $trashedCount,
            'recentBooks'     => $recentBooks,
            'permissions'     => [
                'bookAccess'     => (bool) ($user?->can('book.access') ?? false),
                'bookView'       => (bool) ($user?->can('book.view') ?? false),
                'bookAction'     => (bool) ($user?->can('book.action') ?? false),
                'authorAccess'   => (bool) ($user?->can('author.access') ?? false),
                'categoryAccess' => (bool) ($user?->can('category.access') ?? false),
                'adminAccess'    => (bool) ($user?->can('admin.access') ?? false),
            ],
        ];
    }

    /**
     * Prepares published catalog metrics and recent active books for the public Biblio landing page.
     *
     * @return array{booksCount: int, authorsCount: int, categoriesCount: int, recentBooks: list<array{id: int, name: string, isbn: string, is_active: int}>}
     */
    public static function getPublicCatalogData(): array
    {
        $booksCount      = 0;
        $authorsCount    = 0;
        $categoriesCount = 0;
        $recentBooks     = [];

        try {
            $bookModel       = new BiblioBookModel();
            $authorModel     = new BiblioAuthorModel();
            $categoryModel   = new BiblioCategoryModel();
            $booksCount      = $bookModel->countPublishedRows();
            $authorsCount    = (int) $authorModel->countAllResults();
            $categoriesCount = (int) $categoryModel->countAllResults();
            $recentBooks     = $bookModel->getRecentPublishedBooks(6);
        } catch (\Throwable) {
            // Gracefully return zeroed counters if database tables are not yet migrated
        }

        return [
            'booksCount'      => $booksCount,
            'authorsCount'    => $authorsCount,
            'categoriesCount' => $categoriesCount,
            'recentBooks'     => $recentBooks,
        ];
    }

    /**
     * Collects and sanitizes book fields from POST data (treating `"null"` / `"undefined"` as empty; never reads `id`).
     *
     * @param array<string, mixed> $post Raw POST array
     *
     * @return array<string, mixed>
     */
    public static function collectPostData(array $post): array
    {
        $cleanStr = static function (string $key) use ($post): string {
            $raw = $post[$key] ?? null;
            if (! is_scalar($raw)) {
                return '';
            }
            $val = trim(strip_tags((string) $raw));

            return in_array($val, ['null', 'undefined'], true) ? '' : $val;
        };

        $rawPublishDate = $cleanStr('publish_date');
        $publishDate    = $rawPublishDate !== '' ? (BiblioSingingDayModel::parseToDbDate($rawPublishDate) ?? $rawPublishDate) : null;
        $active         = $post['is_active'] ?? null;

        return [
            'name'         => $cleanStr('name'),
            'description'  => $cleanStr('description'),
            'author_id'    => $cleanStr('author_id'),
            'isbn'         => $cleanStr('isbn'),
            'publish_date' => $publishDate,
            'category_id'  => $cleanStr('category_id'),
            'editor'       => $cleanStr('editor'),
            'is_active'    => is_scalar($active) && in_array((string) $active, ['1', 'true', 'on'], true) ? 1 : 0,
        ];
    }

    /**
     * Checks for optimistic concurrency conflicts (`expected_updated_at` <-> `updated_at`).
     *
     * @param mixed $currentUpdatedAt  Current database timestamp
     * @param mixed $expectedUpdatedAt Client-submitted `expected_updated_at` timestamp
     *
     * @return bool
     */
    public static function hasConcurrencyConflict(mixed $currentUpdatedAt, mixed $expectedUpdatedAt): bool
    {
        $expected = is_scalar($expectedUpdatedAt) ? trim((string) $expectedUpdatedAt) : '';
        if ($expected === '' || $expected === 'null' || $expected === 'undefined') {
            return false;
        }
        $current = $currentUpdatedAt instanceof \DateTimeInterface
            ? $currentUpdatedAt->format('Y-m-d H:i:s')
            : (is_scalar($currentUpdatedAt) ? trim((string) $currentUpdatedAt) : '');

        return substr($expected, 0, 19) !== substr($current, 0, 19);
    }

    /**
     * Inserts a new book along with its cover image, gallery images, and signing days inside a single transaction.
     *
     * @param BiblioBookModel                   $bookModel     Book model instance
     * @param array<string, mixed>              $data          Validated book column data
     * @param UploadedFile|null                 $coverFile     Optional uploaded cover image (`image`)
     * @param array<int, UploadedFile>|null     $galleryFiles  Optional uploaded gallery images (`gallery_images[]`)
     * @param list<array{0: string, 1: string}> $singingRanges Validated signing day ranges
     *
     * @return array{success: bool, code: int, message: string, bookId?: int, skippedFiles?: list<string>}
     */
    public static function createBookWithRelations(
        BiblioBookModel $bookModel,
        array $data,
        ?UploadedFile $coverFile,
        ?array $galleryFiles,
        array $singingRanges
    ): array {
        $pendingDeletes = [];
        $movedFiles     = [];
        $imageModel     = new BiblioBookImageModel();
        $singingModel   = new BiblioSingingDayModel();
        $db             = $bookModel->db;

        try {
            $coverName = BiblioImageStorage::uploadCover($coverFile, null, false, $pendingDeletes, $movedFiles);
            if ($coverName !== null) {
                $data['image'] = $coverName;
            }
        } catch (\Throwable $e) {
            foreach (array_unique($movedFiles) as $file) {
                BiblioImageStorage::delete($file);
            }
            log_message('error', '[Biblio] Cover upload failed during create: {message}', ['message' => $e->getMessage()]);

            return ['success' => false, 'code' => 500, 'message' => lang('Book.create_error')];
        }

        $db->transBegin();
        try {
            if ($bookModel->insert($data) === false) {
                throw new \RuntimeException('Book insert returned false.');
            }
            $bookId       = (int) $bookModel->getInsertID();
            $skippedFiles = $imageModel->uploadGalleryFiles($bookId, $galleryFiles, $movedFiles);
            $singingModel->syncSingingDays($bookId, $singingRanges, false);

            $bookModel->logBookRelationChanges($bookId, [
                'galleryImages' => ['old' => '', 'new' => $imageModel->snapshotBookGallery($bookId)],
                'singingDays'   => ['old' => '', 'new' => $singingModel->snapshotBookSingingDays($bookId)],
            ]);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Book create transaction status is false.');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            foreach (array_unique($movedFiles) as $file) {
                BiblioImageStorage::delete($file);
            }
            log_message('error', '[Biblio] Book create failed: {message}', ['message' => $e->getMessage()]);

            return ['success' => false, 'code' => 500, 'message' => lang('Book.create_error')];
        }

        Events::trigger('biblio.book_created', [
            'book_id' => $bookId,
            'name'    => (string) ($data['name'] ?? ''),
        ]);

        $message = lang('Book.created_success');
        if ($skippedFiles !== []) {
            $message .= ' ' . lang('Book.gallery_files_skipped', [implode(', ', $skippedFiles)]);
        }

        return ['success' => true, 'code' => 200, 'message' => $message, 'bookId' => $bookId, 'skippedFiles' => $skippedFiles];
    }

    /**
     * Updates an existing book along with its cover image, gallery images, and signing days inside a single transaction.
     *
     * @param BiblioBookModel                   $bookModel     Book model instance
     * @param int                               $id            Book ID to update
     * @param object                            $existing      Existing book entity loaded from database
     * @param array<string, mixed>              $data          Validated book column data
     * @param UploadedFile|null                 $coverFile     Optional uploaded cover image (`image`)
     * @param bool                              $removeImage   Whether to remove the existing cover image
     * @param array<int, UploadedFile>|null     $galleryFiles  Optional uploaded gallery images (`gallery_images[]`)
     * @param list<array{0: string, 1: string}> $singingRanges Validated signing day ranges
     *
     * @return array{success: bool, code: int, message: string, bookId?: int, skippedFiles?: list<string>}
     */
    public static function updateBookWithRelations(
        BiblioBookModel $bookModel,
        int $id,
        object $existing,
        array $data,
        ?UploadedFile $coverFile,
        bool $removeImage,
        ?array $galleryFiles,
        array $singingRanges
    ): array {
        $pendingDeletes = [];
        $movedFiles     = [];
        $imageModel     = new BiblioBookImageModel();
        $singingModel   = new BiblioSingingDayModel();
        $oldGallery     = $imageModel->snapshotBookGallery($id);
        $oldSinging     = $singingModel->snapshotBookSingingDays($id);
        $db             = $bookModel->db;

        try {
            $data['image'] = BiblioImageStorage::uploadCover(
                $coverFile,
                $existing->image ?? null,
                $removeImage,
                $pendingDeletes,
                $movedFiles
            );
        } catch (\Throwable $e) {
            foreach (array_unique($movedFiles) as $file) {
                BiblioImageStorage::delete($file);
            }
            log_message('error', '[Biblio] Cover upload failed during update: {message}', ['message' => $e->getMessage()]);

            return ['success' => false, 'code' => 500, 'message' => lang('Book.update_error')];
        }

        $db->transBegin();
        try {
            if ($bookModel->update($id, $data) === false) {
                throw new \RuntimeException('Book update returned false.');
            }

            $skippedFiles = $imageModel->uploadGalleryFiles($id, $galleryFiles, $movedFiles);
            $singingModel->syncSingingDays($id, $singingRanges, true);

            $bookModel->logBookRelationChanges($id, [
                'galleryImages' => ['old' => $oldGallery, 'new' => $imageModel->snapshotBookGallery($id)],
                'singingDays'   => ['old' => $oldSinging, 'new' => $singingModel->snapshotBookSingingDays($id)],
            ]);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Book update transaction status is false.');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            foreach (array_unique($movedFiles) as $file) {
                BiblioImageStorage::delete($file);
            }
            log_message('error', '[Biblio] Book update failed: {message}', ['message' => $e->getMessage()]);

            return ['success' => false, 'code' => 500, 'message' => lang('Book.update_error')];
        }

        $bookModel->unlinkOrphanedFiles($pendingDeletes);

        Events::trigger('biblio.book_updated', [
            'book_id' => $id,
            'name'    => (string) ($data['name'] ?? ''),
        ]);

        $message = lang('Book.updated_success');
        if ($skippedFiles !== []) {
            $message .= ' ' . lang('Book.gallery_files_skipped', [implode(', ', $skippedFiles)]);
        }

        return ['success' => true, 'code' => 200, 'message' => $message, 'bookId' => $id, 'skippedFiles' => $skippedFiles];
    }

    /**
     * Normalizes an input array of raw IDs into a unique list of positive integers (`> 0`).
     *
     * @param mixed $rawIds Raw IDs from request input
     *
     * @return list<int>
     */
    public static function sanitizePositiveIds(mixed $rawIds): array
    {
        if (! is_array($rawIds)) {
            return [];
        }

        $ids = [];
        foreach ($rawIds as $raw) {
            if (is_scalar($raw) && (int) $raw > 0) {
                $ids[] = (int) $raw;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Validates POST parameters for bulk book actions and executes the update or soft-delete inside a single transaction.
     *
     * @param BiblioBookModel      $bookModel Book model instance
     * @param array<string, mixed> $post      Raw POST array
     *
     * @return array{success: bool, code: int, message: string}
     */
    public static function executeBulkActionFromPost(BiblioBookModel $bookModel, array $post): array
    {
        $bookSelect = self::sanitizePositiveIds($post['book_select'] ?? $post['bookSelect'] ?? null);

        if ($bookSelect === []) {
            return ['success' => false, 'code' => 400, 'message' => lang('Book.no_books_selected')];
        }
        if (count($bookSelect) > self::BULK_MAX_ITEMS) {
            return ['success' => false, 'code' => 400, 'message' => lang('Book.bulk_too_many', [self::BULK_MAX_ITEMS])];
        }

        $rawDelete  = $post['bulk_delete'] ?? $post['bulkDelete'] ?? '';
        $isDelete   = is_scalar($rawDelete) && (string) $rawDelete === '1';
        $updateData = [];

        if (! $isDelete) {
            $rawCategory = $post['category_id'] ?? $post['categoryId'] ?? $post['bookCategoryId'] ?? 0;
            $rawAuthor   = $post['author_id'] ?? $post['authorId'] ?? $post['bookAuthorId'] ?? 0;
            $categoryId  = is_scalar($rawCategory) ? (int) $rawCategory : 0;
            $authorId    = is_scalar($rawAuthor) ? (int) $rawAuthor : 0;
            $isActive    = $post['is_active_select'] ?? $post['bookActiveSelect'] ?? null;

            if ($categoryId > 0) {
                if (! (new BiblioCategoryModel())->find($categoryId)) {
                    return ['success' => false, 'code' => 400, 'message' => lang('Book.validation.category.not_found')];
                }
                $updateData['category_id'] = $categoryId;
            }
            if ($authorId > 0) {
                if (! (new BiblioAuthorModel())->find($authorId)) {
                    return ['success' => false, 'code' => 400, 'message' => lang('Book.validation.author.not_found')];
                }
                $updateData['author_id'] = $authorId;
            }
            if (is_scalar($isActive) && in_array((string) $isActive, ['0', '1'], true)) {
                $updateData['is_active'] = (int) $isActive;
            }
            if ($updateData === []) {
                return ['success' => false, 'code' => 400, 'message' => lang('Book.no_changes')];
            }
        }

        return $bookModel->executeBulkAction($bookSelect, $isDelete, $updateData);
    }
}

