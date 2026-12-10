<?php

declare(strict_types=1);

namespace Modules\Biblio\Models;

use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Model;
use Modules\Biblio\Libraries\BiblioImageStorage;

/**
 * BiblioBookImageModel (Book Gallery Images Model)
 *
 * Manages additional gallery images (`biblio_book_images` table) associated with a book.
 * Used for ordered listing (`sort_order`), inserting new images, deleting individual images,
 * formatting gallery payloads with WebP thumbnail URLs, and swapping with the main cover image.
 */
final class BiblioBookImageModel extends Model
{
    /** @var string Database table name */
    protected $table = 'biblio_book_images';

    /** @var string Primary key column name */
    protected $primaryKey = 'id';

    /** @var bool Whether auto-increment is enabled */
    protected $useAutoIncrement = true;

    /** @var string Row return type */
    protected $returnType = 'object';

    /** @var bool Whether soft-deletes are enabled */
    protected $useSoftDeletes = false;

    /** @var bool Mass-assignment protection flag */
    protected $protectFields = true;

    /** @var list<string> Mass-assignable columns (excludes PK `id` and timestamps) */
    protected $allowedFields = [
        'book_id',
        'image_file',
        'sort_order',
    ];

    /** @var bool Automatic timestamp management flag */
    protected $useTimestamps = true;

    /** @var string Created timestamp column name */
    protected $createdField = 'created_at';

    /** @var string Updated timestamp column name */
    protected $updatedField = 'updated_at';

    /** @var string Timestamp storage format */
    protected $dateFormat = 'datetime';

    /**
     * Returns all gallery images for a given book ordered by `sort_order`.
     *
     * @param int $bookId Book ID
     *
     * @return list<object> List of gallery image objects
     */
    private function getImagesByBookId(int $bookId): array
    {
        if ($bookId <= 0) {
            return [];
        }

        return $this->builder()
            ->where('book_id', $bookId)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultObject();
    }

    /**
     * Returns the next sort order (`max(sort_order) + 1`) for a book's gallery images.
     *
     * @param int $bookId Book ID
     * @return int Next sort order value
     */
    private function getNextSortOrder(int $bookId): int
    {
        $maxOrderRow = $this->builder()
            ->selectMax('sort_order', 'maxOrder')
            ->where('book_id', $bookId)
            ->get()
            ->getRow();

        return (int) ($maxOrderRow->maxOrder ?? 0) + 1;
    }

    /**
     * Returns the gallery images belonging to a book as an array with full and WebP thumbnail URLs.
     *
     * @param int $bookId Book ID
     *
     * @return list<array{id: int, image_file: string, image_url: string, image_thumb_url: string|null}>
     */
    public function getFormattedImagesByBookId(int $bookId): array
    {
        $rows      = $this->getImagesByBookId($bookId);
        $formatted = [];

        foreach ($rows as $row) {
            $imgFile = (string) ($row->image_file ?? '');
            if ($imgFile !== '') {
                $formatted[] = [
                    'id'              => (int) ($row->id ?? 0),
                    'image_file'      => $imgFile,
                    'image_url'       => (string) (BiblioImageStorage::url($imgFile) ?? ''),
                    'image_thumb_url' => BiblioImageStorage::thumbUrl($imgFile),
                ];
            }
        }

        return $formatted;
    }

    /**
     * Returns a comma-separated list of ordered gallery filenames for audit diff comparison.
     *
     * @param int $bookId Book ID
     *
     * @return string
     */
    public function snapshotBookGallery(int $bookId): string
    {
        if ($bookId <= 0) {
            return '';
        }

        $files = [];
        foreach ($this->getImagesByBookId($bookId) as $row) {
            $files[] = (string) ($row->image_file ?? '');
        }

        return implode(', ', array_filter($files));
    }

    /**
     * Validates, moves, generates WebP thumbnails for, and inserts uploaded gallery images (`gallery_images[]`).
     *
     * @param int                         $bookId     Book ID
     * @param array<int, UploadedFile>|null $files      Uploaded files from `$this->request->getFileMultiple('gallery_images')`
     * @param list<string>                $movedFiles Reference array collecting moved filenames for rollback safety
     *
     * @return list<string> Original client filenames of rejected (invalid type/size/image) files
     */
    public function uploadGalleryFiles(int $bookId, ?array $files, array &$movedFiles): array
    {
        $skipped = [];
        if ($bookId <= 0 || empty($files)) {
            return $skipped;
        }

        BiblioImageStorage::ensureDirectory();
        $files       = array_slice(array_values($files), 0, 20);
        $nextOrder   = $this->getNextSortOrder($bookId);
        $allowedExt  = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $allowedMime = ['image/jpg', 'image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        $maxBytes    = 2 * 1024 * 1024; // 2MB

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || $file->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $clientName = (string) $file->getClientName();
            if (! $file->isValid() || $file->hasMoved()) {
                $skipped[] = $clientName;
                continue;
            }
            $ext  = strtolower($file->getExtension() ?: $file->guessExtension() ?: '');
            $mime = strtolower((string) $file->getMimeType());
            if (
                ! in_array($ext, $allowedExt, true)
                || ! in_array($mime, $allowedMime, true)
                || $file->getSize() > $maxBytes
                || @getimagesize($file->getTempName()) === false
            ) {
                $skipped[] = $clientName;
                continue;
            }

            $newName = $file->getRandomName();
            $file->move(BiblioImageStorage::path(), $newName);
            if (! BiblioImageStorage::optimizeOriginal($newName)) {
                @unlink(BiblioImageStorage::path($newName));
                $skipped[] = $clientName;
                continue;
            }
            $movedFiles[] = $newName;
            BiblioImageStorage::makeThumb($newName, true);

            if ($this->insert([
                'book_id'    => $bookId,
                'image_file' => $newName,
                'sort_order' => $nextOrder++,
            ]) === false) {
                throw new \RuntimeException('Gallery image insert failed.');
            }
        }

        return $skipped;
    }

    /**
     * Promotes a gallery image to main cover image (swapping the previous cover into the gallery) inside a transaction.
     *
     * @param int             $imageId   Gallery image ID
     * @param BiblioBookModel $bookModel Book model instance
     *
     * @return array{success: bool, code: int, message: string, new_cover_url?: string|null, new_cover_thumb_url?: string|null, gallery_images?: list<array{id: int, image_file: string, image_url: string, image_thumb_url: string|null}>, updated_at?: string, activity_logs?: list<array<string, mixed>>}
     */
    public function promoteToBookCover(int $imageId, BiblioBookModel $bookModel): array
    {
        $img = $this->find($imageId);
        if (! $img) {
            return ['success' => false, 'code' => 404, 'message' => lang('Book.gallery_not_found')];
        }

        $bookId = (int) $img->book_id;
        $book   = $bookModel->find($bookId);
        if (! $book) {
            return ['success' => false, 'code' => 404, 'message' => lang('Book.record_not_found')];
        }

        $newCoverFile = (string) $img->image_file;
        $oldCoverFile = (string) ($book->image ?? '');
        $oldGallery   = $this->snapshotBookGallery($bookId);

        $this->db->transBegin();
        try {
            if ($bookModel->update($bookId, ['image' => $newCoverFile]) === false) {
                throw new \RuntimeException('Book cover update returned false.');
            }

            if ($oldCoverFile !== '' && $oldCoverFile !== $newCoverFile) {
                if ($this->update($imageId, ['image_file' => $oldCoverFile]) === false) {
                    throw new \RuntimeException('Gallery image swap update returned false.');
                }
            } elseif (! $this->delete($imageId)) {
                throw new \RuntimeException('Gallery image delete returned false.');
            }

            $bookModel->logBookRelationChanges($bookId, [
                'galleryImages' => ['old' => $oldGallery, 'new' => $this->snapshotBookGallery($bookId)],
            ]);

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Set cover transaction status is false.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', '[Biblio] Set cover failed: {message}', ['message' => $e->getMessage()]);

            return ['success' => false, 'code' => 500, 'message' => lang('Book.update_error')];
        }

        $freshBook = $bookModel->find($bookId);

        return [
            'success'             => true,
            'code'                => 200,
            'message'             => lang('Book.cover_selected_msg'),
            'new_cover_url'       => BiblioImageStorage::url($newCoverFile),
            'new_cover_thumb_url' => BiblioImageStorage::thumbUrl($newCoverFile),
            'gallery_images'      => $this->getFormattedImagesByBookId($bookId),
            'updated_at'          => (string) ($freshBook->updated_at ?? ''),
            'activity_logs'       => $bookModel->getActivityHistory($bookId),
        ];
    }

    /**
     * Moves a gallery image one position left (`prev` / `left`) or right (`next` / `right`) inside a transaction.
     *
     * @param int             $imageId   Gallery image ID
     * @param string          $direction Move direction (`prev`, `left`, `next`, `right`)
     * @param BiblioBookModel $bookModel Book model instance
     *
     * @return array{success: bool, code: int, message: string, updated_at?: string, gallery_images?: list<array{id: int, image_file: string, image_url: string, image_thumb_url: string|null}>, activity_logs?: list<array<string, mixed>>}
     */
    public function reorderImage(int $imageId, string $direction, BiblioBookModel $bookModel): array
    {
        $img = $this->find($imageId);
        if (! $img) {
            return ['success' => false, 'code' => 404, 'message' => lang('Book.gallery_not_found')];
        }

        $bookId = (int) $img->book_id;
        $book   = $bookModel->find($bookId);
        if (! $book) {
            return ['success' => false, 'code' => 404, 'message' => lang('Book.record_not_found')];
        }

        $rows   = $this->getImagesByBookId($bookId);
        $ids    = [];
        foreach ($rows as $row) {
            $ids[] = (int) ($row->id ?? 0);
        }

        $currentIndex = array_search($imageId, $ids, true);
        $targetIndex  = ($direction === 'prev' || $direction === 'left') ? (int) $currentIndex - 1 : (int) $currentIndex + 1;
        if ($currentIndex === false || $targetIndex < 0 || $targetIndex >= count($ids)) {
            return [
                'success'        => true,
                'code'           => 200,
                'message'        => lang('Book.reorder_success_msg'),
                'updated_at'     => (string) ($book->updated_at ?? ''),
                'gallery_images' => $this->getFormattedImagesByBookId($bookId),
            ];
        }

        [$ids[$currentIndex], $ids[$targetIndex]] = [$ids[$targetIndex], $ids[$currentIndex]];
        $now = date('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            $oldGallery = $this->snapshotBookGallery($bookId);
            foreach ($ids as $idx => $idVal) {
                if ($this->update($idVal, ['sort_order' => $idx + 1]) === false) {
                    throw new \RuntimeException('Gallery reorder update returned false.');
                }
            }
            $bookModel->builder()
                ->where('id', $bookId)
                ->update(['updated_at' => $now]);
            $bookModel->logBookRelationChanges($bookId, [
                'galleryImages' => ['old' => $oldGallery, 'new' => $this->snapshotBookGallery($bookId)],
            ]);
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Reorder transaction status is false.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', '[Biblio] Gallery reorder failed: {message}', ['message' => $e->getMessage()]);

            return ['success' => false, 'code' => 500, 'message' => lang('Book.update_error')];
        }

        return [
            'success'        => true,
            'code'           => 200,
            'message'        => lang('Book.reorder_success_msg'),
            'updated_at'     => $now,
            'gallery_images' => $this->getFormattedImagesByBookId($bookId),
            'activity_logs'  => $bookModel->getActivityHistory($bookId),
        ];
    }

    /**
     * Deletes a single gallery image inside a transaction, logs the gallery change to the book's Audit Trail,
     * and unlinks the image file from disk if no longer referenced.
     *
     * @param int             $imageId   Gallery image ID
     * @param BiblioBookModel $bookModel Book model instance
     *
     * @return array{success: bool, code: int, message: string, updated_at?: string, gallery_images?: list<array{id: int, image_file: string, image_url: string, image_thumb_url: string|null}>, activity_logs?: list<array<string, mixed>>}
     */
    public function deleteGalleryImage(int $imageId, BiblioBookModel $bookModel): array
    {
        $img = $this->find($imageId);
        if (! $img) {
            return ['success' => false, 'code' => 404, 'message' => lang('Book.gallery_not_found')];
        }

        $bookId     = (int) $img->book_id;
        $book       = $bookModel->find($bookId);
        if (! $book) {
            return ['success' => false, 'code' => 404, 'message' => lang('Book.record_not_found')];
        }

        $fileName   = (string) $img->image_file;
        $oldGallery = $this->snapshotBookGallery($bookId);
        $now        = date('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            if (! $this->delete($imageId)) {
                throw new \RuntimeException('Gallery image delete returned false.');
            }
            $bookModel->builder()
                ->where('id', $bookId)
                ->update(['updated_at' => $now]);
            $bookModel->logBookRelationChanges($bookId, [
                'galleryImages' => ['old' => $oldGallery, 'new' => $this->snapshotBookGallery($bookId)],
            ]);
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Gallery delete transaction status is false.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', '[Biblio] Gallery delete failed: {message}', ['message' => $e->getMessage()]);

            return ['success' => false, 'code' => 500, 'message' => lang('Book.update_error')];
        }

        if ($fileName !== '') {
            $bookModel->unlinkOrphanedFiles([$fileName]);
        }

        return [
            'success'        => true,
            'code'           => 200,
            'message'        => lang('Book.gallery_deleted_success'),
            'updated_at'     => $now,
            'gallery_images' => $this->getFormattedImagesByBookId($bookId),
            'activity_logs'  => $bookModel->getActivityHistory($bookId),
        ];
    }
}
