<?php

declare(strict_types=1);

namespace Modules\Profile\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * ProfileImageStorage (Profile Avatar Storage, Validation, Optimization & WebP Thumbnail Helper)
 *
 * -----------------------------------------------------------------------------
 * CONSUMERS:
 * - `app/Modules/Profile/Controllers/ProfileController.php` (upload, camera snapshot, deletion)
 * - `app/Modules/Profile/Services/ProfileService.php`
 * - `app/Modules/Profile/Commands/ProfileSelfTest.php` (`php spark profile:selftest`)
 * - HTML views (`ProfileImageStorage::thumbUrl($file)`)
 *
 * DIRECTORY LAYOUT (`FCPATH`-based, independent of CWD):
 * - Original : `public/uploads/profile/{randomName}.{ext}` (auto-reoriented, max 1024x1024)
 * - Thumbnail: `public/uploads/profile/thumbs/{randomName}.webp` (max 256x256, aspect ratio preserved)
 *
 * If thumbnail generation fails, `thumbUrl()` gracefully falls back to the original image URL.
 * -----------------------------------------------------------------------------
 */
final class ProfileImageStorage
{
    /**
     * Relative upload directory for original profile avatars under `public/`.
     *
     * @var string
     */
    public const UPLOAD_SUBDIR = 'uploads/profile';

    /**
     * Relative directory for generated WebP thumbnails under `public/`.
     *
     * @var string
     */
    public const THUMB_SUBDIR = 'uploads/profile/thumbs';

    /**
     * Maximum pixel width/height for optimized original profile avatars.
     *
     * @var int
     */
    public const MAX_DIMENSION = 1024;

    /**
     * Compression quality (`0-100`) for optimized original profile avatars.
     *
     * @var int
     */
    public const IMAGE_QUALITY = 85;

    /**
     * Maximum pixel width/height for generated WebP thumbnails.
     *
     * @var int
     */
    public const THUMB_SIZE = 256;

    /**
     * Compression quality (`0-100`) for generated WebP thumbnails.
     *
     * @var int
     */
    public const THUMB_QUALITY = 82;

    /**
     * Maximum allowed upload size in bytes (`2 MB`).
     *
     * @var int
     */
    public const MAX_BYTES = 2097152;

    /**
     * Allowed image MIME types.
     *
     * @var list<string>
     */
    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
    ];

    /**
     * Allowed image file extensions.
     *
     * @var list<string>
     */
    public const ALLOWED_EXTENSIONS = [
        'jpg',
        'jpeg',
        'png',
        'webp',
    ];

    /**
     * Returns the absolute filesystem path for the profile upload directory or a specific file.
     *
     * @param string $file Optional filename inside the upload directory
     *
     * @return string Absolute path
     */
    public static function path(string $file = ''): string
    {
        $dir = FCPATH . str_replace('/', DIRECTORY_SEPARATOR, self::UPLOAD_SUBDIR) . DIRECTORY_SEPARATOR;

        return $file === '' ? $dir : $dir . basename($file);
    }

    /**
     * Returns the absolute filesystem path for a file's WebP thumbnail.
     *
     * @param string $file Original filename
     *
     * @return string Absolute path to the `.webp` thumbnail
     */
    public static function thumbPath(string $file): string
    {
        return FCPATH . str_replace('/', DIRECTORY_SEPARATOR, self::THUMB_SUBDIR) . DIRECTORY_SEPARATOR
            . pathinfo(basename($file), PATHINFO_FILENAME) . '.webp';
    }

    /**
     * Returns the public URL for an original profile image.
     *
     * @param string|null $file Stored filename
     *
     * @return string|null Public URL or null when empty
     */
    public static function url(?string $file): ?string
    {
        $file = basename((string) $file);

        return $file === '' ? null : base_url(self::UPLOAD_SUBDIR . '/' . $file);
    }

    /**
     * Returns the public URL for the WebP thumbnail if it exists, or falls back to the original image URL.
     *
     * @param string|null $file Stored filename
     *
     * @return string|null Public thumbnail/original URL or null when empty
     */
    public static function thumbUrl(?string $file): ?string
    {
        $file = basename((string) $file);
        if ($file === '') {
            return null;
        }
        $thumb = self::thumbPath($file);

        return is_file($thumb)
            ? base_url(self::THUMB_SUBDIR . '/' . basename($thumb))
            : self::url($file);
    }

    /**
     * Ensures the upload directory and its script-execution blocking `.htaccess` file exist.
     *
     * @return bool True if the directory is ready and writable
     */
    public static function ensureDirectory(): bool
    {
        $dir = self::path();
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            return false;
        }

        $htaccess   = $dir . '.htaccess';
        $existingHt = is_file($htaccess) ? (string) @file_get_contents($htaccess) : '';
        if ($existingHt === '' || ! str_contains($existingHt, 'svg')) {
            $rules = "# Profile user avatars: block script and active markup execution (defense in depth)\n"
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
     * Verifies that the file on disk is a genuine image within size and MIME limits.
     *
     * @param string $filePath Absolute path to the file
     *
     * @return bool True when valid
     */
    public static function isValidImageFile(string $filePath): bool
    {
        if (! is_file($filePath)) {
            return false;
        }

        $size = @filesize($filePath);
        if ($size === false || $size <= 0 || $size > self::MAX_BYTES) {
            return false;
        }

        $info = @getimagesize($filePath);
        if (! is_array($info) || empty($info[0]) || empty($info[1])) {
            return false;
        }

        $mime = strtolower((string) ($info['mime'] ?? ''));

        return in_array($mime, self::ALLOWED_MIMES, true);
    }

    /**
     * Unconditionally re-encodes uploaded profile images via GD (`clearMetadata()`, EXIF reorientation,
     * and optional downscaling `> 1024px`) so embedded EXIF/XMP/comment payloads are stripped.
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
            log_message('warning', '[Profile] Original image re-encode failed ({file}): {message}', [
                'file'    => $file,
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Validates and persists a `data:image/(jpeg|png|webp);base64,...` camera snapshot to disk.
     *
     * @param string $dataUrl Base64 data URL from the camera modal
     *
     * @return string|null Saved filename or null on failure
     */
    public static function saveBase64Snapshot(string $dataUrl): ?string
    {
        $dataUrl = trim($dataUrl);
        if (! preg_match('#^data:image/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+/=\r\n]+)$#i', $dataUrl, $matches)) {
            return null;
        }

        $extRaw = strtolower($matches[1]);
        $ext    = $extRaw === 'jpeg' ? 'jpg' : $extRaw;
        $binary = base64_decode($matches[2], true);

        if ($binary === false || strlen($binary) === 0 || strlen($binary) > self::MAX_BYTES) {
            return null;
        }

        if (! self::ensureDirectory()) {
            return null;
        }

        $fileName = time() . '_' . bin2hex(random_bytes(10)) . '.' . $ext;
        $fullPath = self::path($fileName);

        if (@file_put_contents($fullPath, $binary) === false) {
            return null;
        }

        if (! self::isValidImageFile($fullPath)) {
            @unlink($fullPath);

            return null;
        }

        if (! self::optimizeOriginal($fileName)) {
            @unlink($fullPath);

            return null;
        }

        self::makeThumb($fileName, false, true);

        return $fileName;
    }

    /**
     * Generates a WebP thumbnail from the original image using CI4's `service('image')`.
     *
     * @param string $file         Stored filename
     * @param bool   $overwrite    Whether to overwrite an existing thumbnail
     * @param bool   $skipOptimize Whether caller already ran `optimizeOriginal()`
     *
     * @return bool True if the thumbnail exists or was created
     */
    public static function makeThumb(string $file, bool $overwrite = false, bool $skipOptimize = false): bool
    {
        $source = self::path($file);
        $target = self::thumbPath($file);
        if (! is_file($source)) {
            return false;
        }
        if (! $overwrite && is_file($target)) {
            return true;
        }
        if (! function_exists('imagewebp')) {
            return false;
        }

        if (! $skipOptimize) {
            self::optimizeOriginal($file);
        }

        try {
            $dir = dirname($target);
            if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
                return false;
            }
            service('image', 'gd', null, false)
                ->withFile($source)
                ->resize(self::THUMB_SIZE, self::THUMB_SIZE, true, 'auto')
                ->convert(IMAGETYPE_WEBP)
                ->save($target, self::THUMB_QUALITY);

            return is_file($target);
        } catch (\Throwable $e) {
            log_message('warning', '[Profile] Thumbnail generation failed ({file}): {message}', [
                'file'    => $file,
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Deletes both the original image and its WebP thumbnail from disk.
     *
     * @param string|null $file Stored filename
     *
     * @return void
     */
    public static function delete(?string $file): void
    {
        $file = basename((string) $file);
        if ($file === '') {
            return;
        }
        foreach ([self::path($file), self::thumbPath($file)] as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Descriptive alias for `delete()` shared between `UserMng` and `Profile`.
     *
     * @param string|null $file Stored filename
     *
     * @return void
     */
    public static function deleteImageWithThumb(?string $file): void
    {
        self::delete($file);
    }

    /**
     * Validates an official CI4 `UploadedFile` instance as a profile avatar.
     *
     * @param UploadedFile|null $file Uploaded file instance
     *
     * @return string|null Null when valid, or a localized error message
     */
    public static function validateUploadedFile(?UploadedFile $file): ?string
    {
        if (! $file || ! $file->isValid() || $file->hasMoved()) {
            return lang('Profile.invalid_file_upload');
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_BYTES) {
            return lang('Profile.invalid_file_upload');
        }

        $ext  = strtolower((string) ($file->guessExtension() ?: $file->getClientExtension()));
        $mime = strtolower((string) $file->getMimeType());

        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true) || ! in_array($mime, self::ALLOWED_MIMES, true)) {
            return lang('Profile.invalid_file_upload');
        }

        return null;
    }

    /**
     * Moves an uploaded profile image to disk, verifies its binary content, optimizes dimensions, and generates a WebP thumbnail.
     *
     * @param UploadedFile $file Validated uploaded file
     *
     * @return string Stored filename
     *
     * @throws \RuntimeException When validation or storage fails
     */
    public static function storeUploadedFile(UploadedFile $file): string
    {
        $err = self::validateUploadedFile($file);
        if ($err !== null) {
            throw new \RuntimeException($err);
        }

        if (! self::ensureDirectory()) {
            throw new \RuntimeException('Upload directory could not be prepared.');
        }

        $newName = $file->getRandomName();
        if (! $file->move(self::path(), $newName)) {
            throw new \RuntimeException('Failed to move uploaded file.');
        }

        $fullPath = self::path($newName);
        if (! self::isValidImageFile($fullPath)) {
            @unlink($fullPath);

            throw new \RuntimeException('Invalid image content.');
        }

        if (! self::optimizeOriginal($newName)) {
            @unlink($fullPath);

            throw new \RuntimeException('Invalid image content.');
        }

        self::makeThumb($newName, false, true);

        return $newName;
    }

    /**
     * Validates a base64 camera snapshot, saves it to disk, optimizes dimensions, and generates a WebP thumbnail.
     *
     * @param string $dataUrl Base64 image data URL
     *
     * @return string Stored filename
     *
     * @throws \RuntimeException When payload is invalid
     */
    public static function storeBase64Image(string $dataUrl): string
    {
        $saved = self::saveBase64Snapshot($dataUrl);
        if ($saved === null) {
            throw new \RuntimeException('Invalid base64 image payload.');
        }

        return $saved;
    }
}
