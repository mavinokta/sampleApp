<?php

declare(strict_types=1);

namespace Modules\UserMng\Libraries;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use Modules\Profile\Libraries\ProfileImageStorage;
use Modules\UserMng\Validation\UserMngValidation;

/**
 * UserAvatarUploadLibrary — Shared Avatar Upload Validation & Storage Helper.
 *
 * Centralizes uploaded avatar file resolution (`image` / `photo`), PHP upload error reporting,
 * CodeIgniter 4 `Validation::withRequest()`, binary content validation, and WebP storage
 * so `UserMngProfileController::updateProfile()` and `updateProfileImage()` share a single path.
 */
final class UserAvatarUploadLibrary
{
    /**
     * Validates and stores an uploaded avatar file from the HTTP request when one was submitted.
     *
     * @param RequestInterface $request            Current HTTP request instance
     * @param bool             $allowPhotoFallback When true, falls back to the `photo` field if `image` is empty
     *
     * @return array{attempted: bool, ok: bool, status: int, fileName: ?string, message: string, errors: array<string, string>}
     */
    public static function processUploadedAvatar(RequestInterface $request, bool $allowPhotoFallback = false): array
    {
        if (! $request instanceof IncomingRequest) {
            return [
                'attempted' => false,
                'ok'        => true,
                'status'    => 200,
                'fileName'  => null,
                'message'   => '',
                'errors'    => [],
            ];
        }

        $fieldName = 'image';
        $imageFile = $request->getFile('image');
        $photoFile = $allowPhotoFallback ? $request->getFile('photo') : null;
        $file      = null;

        if ($imageFile !== null && $imageFile->getError() !== UPLOAD_ERR_NO_FILE) {
            $file      = $imageFile;
            $fieldName = 'image';
        } elseif ($photoFile !== null && $photoFile->getError() !== UPLOAD_ERR_NO_FILE) {
            $file      = $photoFile;
            $fieldName = 'photo';
        }

        if ($file === null) {
            return [
                'attempted' => false,
                'ok'        => true,
                'status'    => 200,
                'fileName'  => null,
                'message'   => '',
                'errors'    => [],
            ];
        }

        if (! $file->isValid()) {
            $errMsg = in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? lang('UserMng.image_size_exceeded')
                : lang('UserMng.image_upload_failed');

            return [
                'attempted' => true,
                'ok'        => false,
                'status'    => 422,
                'fileName'  => null,
                'message'   => $errMsg,
                'errors'    => [],
            ];
        }

        if ($file->hasMoved()) {
            return [
                'attempted' => false,
                'ok'        => true,
                'status'    => 200,
                'fileName'  => null,
                'message'   => '',
                'errors'    => [],
            ];
        }

        $validator = service('validation');
        $validator->reset();
        $validator->setRules(UserMngValidation::imageRules($fieldName));

        if (! $validator->withRequest($request)->run()) {
            $errs   = $validator->getErrors();
            $errStr = implode(' ', $errs);

            return [
                'attempted' => true,
                'ok'        => false,
                'status'    => 422,
                'fileName'  => null,
                'message'   => $errStr ?: lang('UserMng.image_upload_failed'),
                'errors'    => $errs,
            ];
        }

        $storageErr = ProfileImageStorage::validateUploadedFile($file);
        if ($storageErr !== null) {
            return [
                'attempted' => true,
                'ok'        => false,
                'status'    => 422,
                'fileName'  => null,
                'message'   => lang('UserMng.validation.image.invalid'),
                'errors'    => [],
            ];
        }

        try {
            $newImageName = ProfileImageStorage::storeUploadedFile($file);

            return [
                'attempted' => true,
                'ok'        => true,
                'status'    => 200,
                'fileName'  => $newImageName,
                'message'   => '',
                'errors'    => [],
            ];
        } catch (\Throwable $e) {
            log_message('error', 'UserAvatarUploadLibrary::processUploadedAvatar store error: ' . $e->getMessage());

            return [
                'attempted' => true,
                'ok'        => false,
                'status'    => 500,
                'fileName'  => null,
                'message'   => lang('UserMng.ajax_error'),
                'errors'    => [],
            ];
        }
    }
}
