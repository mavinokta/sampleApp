<?php

declare(strict_types=1);

namespace Modules\Biblio\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * BiblioImageStorage (Biblio Book Images — Path, URL, Upload, Optimization & WebP Thumbnail Library)
 *
 * -----------------------------------------------------------------------------
 * CONSUMERS:
 * - `app/Modules/Biblio/Libraries/BiblioBookService.php` (cover image upload & rollback cleanup)
 * - `app/Modules/Biblio/Models/BiblioBookModel.php` (trash purge & orphan cleanup)
 * - `app/Modules/Biblio/Models/BiblioBookImageModel.php` (gallery upload & cover promotion)
 * - HTML views (`BiblioImageStorage::url($file)`, `BiblioImageStorage::thumbUrl($file)`)
 *
 * DIRECTORY LAYOUT (`FCPATH`-based, independent of CWD):
 * - Original : `public/uploads/bibliobooks/{randomName}.{ext}` (auto-reoriented, max 1600x1600)
 * - Thumbnail: `public/uploads/bibliobooks/thumbs/{randomName}.webp` (max 320x320, aspect ratio preserved)
 *
 * If thumbnail generation fails, `thumbUrl()` gracefully falls back to the original image URL.
 * -----------------------------------------------------------------------------
 */
final class BiblioImageStorage
{
    /**
     * Relative upload directory for original book images under `public/`.
     *
     * @var string
     */
    private const UPLOAD_SUBDIR = 'uploads/bibliobooks';

    /**
     * Relative directory for generated WebP thumbnails under `public/`.
     *
     * @var string
     */
    private const THUMB_SUBDIR = 'uploads/bibliobooks/thumbs';

    /**
     * Maximum pixel width/height for optimized original book images.
     *
     * @var int
     */
    private const MAX_DIMENSION = 1600;

    /**
     * Compression quality (`0-100`) for optimized original book images.
     *
     * @var int
     */
    private const IMAGE_QUALITY = 85;

    /**
     * Maximum pixel width/height for generated WebP thumbnails.
     *
     * @var int
     */
    private const THUMB_SIZE = 320;

    /**
     * Compression quality (`0-100`) for generated WebP thumbnails.
     *
     * @var int
     */
    private const THUMB_QUALITY = 80;

    /**
     * Ensures the upload directory and its script-execution blocking `.htaccess` file exist.
     *
     * @return bool True if the directory is ready and writable
     */
    public static function ensureDirectory(): bool
    {
        $dir = self::path();
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            return false;
        }

        $htaccess   = $dir . '.htaccess';
        $existingHt = is_file($htaccess) ? (string) @file_get_contents($htaccess) : '';
        if ($existingHt === '' || ! str_contains($existingHt, 'svg')) {
            $rules = "# Biblio book images: block script and active markup execution (defense in depth)\n"
                . "<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n"
                . "Options -ExecCGI -Indexes\n"
                . "RemoveHandler .php .phtml .phar\n"
                . "<FilesMatch \"\\.(php|php\\d|phtml|phar|pl|py|cgi|sh|asp|aspx|jsp|html|htm|svg|js)$\">\n"
                . "    Require all denied\n"
                . "</FilesMatch>\n"
                . "<IfModule mod_headers.c>\n"
                . "    Header set X-Content-Type-Options \"nosniff\"\n"
                . "</IfModule>\n";
            @file_put_contents($htaccess, $rules);
        }

        return true;
    }

    /**
     * Returns the absolute filesystem path for the book upload directory or a specific file.
     *
     * @param string $file Optional filename inside the upload directory
     *
     * @return string Absolute path
     */
    public static function path(string $file = ''): string
    {
        $dir   = FCPATH . str_replace('/', DIRECTORY_SEPARATOR, self::UPLOAD_SUBDIR) . DIRECTORY_SEPARATOR;
        $clean = basename($file);

        return ($file === '' || $clean === '' || $clean === '.' || $clean === '..') ? $dir : $dir . $clean;
    }

    /**
     * Returns the public URL for an original book image.
     *
     * @param string|null $file Stored filename
     *
     * @return string|null Public URL or null when empty
     */
    public static function url(?string $file): ?string
    {
        $raw = trim((string) $file);
        if ($raw === '' || $raw === '.' || $raw === '..') {
            return null;
        }
        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://') || str_starts_with($raw, '/')) {
            return $raw;
        }
        if (str_starts_with($raw, 'uploads/')) {
            return base_url($raw);
        }
        $clean = basename($raw);
        if ($clean === '' || $clean === '.' || $clean === '..') {
            return null;
        }

        return base_url(self::UPLOAD_SUBDIR . '/' . $clean);
    }

    /**
     * Returns the public URL for the WebP thumbnail, generating it on the fly if missing,
     * or falls back to the original image URL.
     *
     * @param string|null $file Stored filename
     *
     * @return string|null Public thumbnail/original URL or null when empty
     */
    public static function thumbUrl(?string $file): ?string
    {
        $raw = trim((string) $file);
        if ($raw === '' || $raw === '.' || $raw === '..') {
            return null;
        }
        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://') || str_starts_with($raw, '/')) {
            return $raw;
        }
        $file = basename($raw);
        if ($file === '' || $file === '.' || $file === '..') {
            return null;
        }
        $thumb = self::thumbPath($file);
        if (! is_file($thumb) && is_file(self::path($file))) {
            self::makeThumb($file);
        }

        return is_file($thumb)
            ? base_url(self::THUMB_SUBDIR . '/' . basename($thumb))
            : self::url($file);
    }

    /**
     * Generates a WebP thumbnail from the original image using CI4's `service('image')`.
     *
     * @param string $file         Stored filename
     * @param bool   $skipOptimize Whether caller already ran `optimizeOriginal()`
     *
     * @return bool True if the thumbnail exists or was created
     */
    public static function makeThumb(string $file, bool $skipOptimize = false): bool
    {
        $source = self::path($file);
        $target = self::thumbPath($file);
        if (! is_file($source)) {
            return false;
        }
        if (is_file($target)) {
            return true;
        }
        if (! function_exists('imagewebp')) {
            return false;
        }
        if (! self::ensureDirectory()) {
            return false;
        }
        if (! $skipOptimize) {
            self::optimizeOriginal($file);
        }

        try {
            $dir = dirname($target);
            if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
                return false;
            }
            service('image', 'gd', null, false)
                ->withFile($source)
                ->resize(self::THUMB_SIZE, self::THUMB_SIZE, true, 'auto')
                ->convert(IMAGETYPE_WEBP)
                ->save($target, self::THUMB_QUALITY);

            return is_file($target);
        } catch (\Throwable $e) {
            log_message('warning', '[Biblio] Thumbnail generation failed ({file}): {message}', [
                'file'    => $file,
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Uploads a new main book cover image (`image`) and generates its WebP thumbnail,
     * or marks the existing cover image for removal after transaction commit.
     *
     * @param UploadedFile|null $coverFile      Uploaded cover image file
     * @param string|null       $existingImage  Current cover filename in DB (for updates)
     * @param bool              $removeImage    Whether the user requested removing the current cover
     * @param list<string>      $pendingDeletes Reference array of old filenames to unlink after commit
     * @param list<string>      $movedFiles     Reference array of newly moved filenames to delete on rollback
     *
     * @return string|null New cover filename, existing filename, or null
     *
     * @throws \RuntimeException When the upload directory cannot be initialized
     */
    public static function uploadCover(
        ?UploadedFile $coverFile,
        ?string $existingImage,
        bool $removeImage,
        array &$pendingDeletes,
        array &$movedFiles
    ): ?string {
        if ($coverFile !== null && $coverFile->isValid() && ! $coverFile->hasMoved()) {
            $ext  = strtolower($coverFile->getExtension() ?: $coverFile->guessExtension() ?: '');
            $mime = strtolower((string) $coverFile->getMimeType());
            if (
                $coverFile->getSize() <= 0
                || $coverFile->getSize() > 2 * 1024 * 1024
                || ! in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)
                || ! in_array($mime, ['image/jpg', 'image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)
                || @getimagesize($coverFile->getTempName()) === false
            ) {
                throw new \RuntimeException('Invalid cover image upload.');
            }
            if (! self::ensureDirectory()) {
                throw new \RuntimeException('Failed to initialize book image upload directory.');
            }
            if (! empty($existingImage)) {
                $pendingDeletes[] = $existingImage;
            }
            $newName = $coverFile->getRandomName();
            $coverFile->move(self::path(), $newName);
            if (! self::optimizeOriginal($newName)) {
                @unlink(self::path($newName));

                throw new \RuntimeException('Invalid cover image content.');
            }
            $movedFiles[] = $newName;
            self::makeThumb($newName, true);

            return $newName;
        }

        if ($removeImage) {
            if (! empty($existingImage)) {
                $pendingDeletes[] = $existingImage;
            }

            return null;
        }

        return $existingImage;
    }

    /**
     * Deletes both the original image and its WebP thumbnail from disk.
     *
     * @param string $file Stored filename
     *
     * @return void
     */
    public static function delete(string $file): void
    {
        $file = basename(trim($file));
        if ($file === '' || $file === '.' || $file === '..') {
            return;
        }
        foreach ([self::path($file), self::thumbPath($file)] as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Returns the absolute filesystem path for a file's WebP thumbnail.
     *
     * @param string $file Original filename
     *
     * @return string Absolute path to the `.webp` thumbnail
     */
    private static function thumbPath(string $file): string
    {
        $stem = pathinfo(basename($file), PATHINFO_FILENAME);

        return FCPATH . str_replace('/', DIRECTORY_SEPARATOR, self::THUMB_SUBDIR) . DIRECTORY_SEPARATOR
            . ($stem !== '' ? $stem : 'invalid') . '.webp';
    }

    /**
     * Unconditionally re-encodes uploaded book images via GD (`clearMetadata()`, EXIF reorientation,
     * and optional downscaling `> 1600px`) so embedded EXIF/XMP/comment payloads are stripped.
     *
     * @param string $file Stored filename inside the upload directory
     *
     * @return bool True when re-encoded successfully
     */
    public static function optimizeOriginal(string $file): bool
    {
        $source = self::path($file);
        if (! is_file($source)) {
            return false;
        }

        try {
            $info = @getimagesize($source);
            if (! is_array($info) || empty($info[0]) || empty($info[1])) {
                return false;
            }

            $width  = (int) $info[0];
            $height = (int) $info[1];

            $hasExifOrientation = false;
            if (function_exists('exif_read_data') && in_array((int) ($info[2] ?? 0), [IMAGETYPE_JPEG, IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM], true)) {
                $exif               = @exif_read_data($source);
                $orientation        = (int) ($exif['Orientation'] ?? 1);
                $hasExifOrientation = $orientation > 1;
            }

            $image = service('image', 'gd', null, false)->withFile($source);
            if ($hasExifOrientation) {
                $image->reorient();
            }
            if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
                $image->resize(self::MAX_DIMENSION, self::MAX_DIMENSION, true, 'auto');
            }
            $image->clearMetadata();
            $image->save($source, self::IMAGE_QUALITY);

            return is_file($source);
        } catch (\Throwable $e) {
            log_message('warning', '[Biblio] Original image re-encode failed ({file}): {message}', [
                'file'    => $file,
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
