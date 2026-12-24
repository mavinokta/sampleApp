<?php

declare(strict_types=1);

namespace Modules\Biblio\Validation;

use Modules\Biblio\Models\BiblioAuthorModel;
use Modules\Biblio\Models\BiblioBookModel;
use Modules\Biblio\Models\BiblioCategoryModel;

/**
 * BiblioBookValidation Class (Standalone Book & Media Validation Rules)
 *
 * Defines centralized validation rules and localized error messages for book
 * creation, update, cover image upload, and gallery reordering across both
 * HTML form and Vue 3 (MPA) API flows (`libraries/validation.html`).
 *
 * NOTE: Primary Key (`id`) is never accepted from POST input and therefore
 * has no input rule here. Signing day ranges (`singing_days[]`) are validated
 * in `BiblioSingingDayModel::parseSingingDays()`.
 */
final class BiblioBookValidation
{
    /**
     * Builds book form validation rules.
     *
     * @param int|null $id       Existing book ID to exclude from uniqueness checks during updates
     * @param bool     $hasImage Whether a cover image (`image`) was uploaded in the current request
     *
     * @return array<string, array<string, mixed>> CodeIgniter 4 Validation rules array
     */
    public static function rules(?int $id = null, bool $hasImage = false): array
    {
        $rules = [
            'name' => [
                'label' => 'Book.book_name',
                'rules' => [
                    'required',
                    'min_length[2]',
                    'max_length[255]',
                    static function (mixed $value, array $data, ?string &$error = null) use ($id): bool {
                        $submittedName = is_scalar($value) ? trim(strip_tags((string) $value)) : '';
                        if ($submittedName === '') {
                            return true;
                        }

                        $model = (new BiblioBookModel())
                            ->withDeleted()
                            ->select('deleted_at')
                            ->where('name', $submittedName);

                        if ($id !== null && $id > 0) {
                            $model->where('id !=', $id);
                        }

                        $existing = $model->orderBy('deleted_at', 'ASC')->first();
                        if ($existing === null) {
                            return true;
                        }

                        $error = ! empty($existing->deleted_at)
                            ? lang('Book.validation.name.unique_in_trash')
                            : lang('Book.validation.name.unique');

                        return false;
                    },
                ],
                'errors' => [
                    'required'   => 'Book.validation.name.required',
                    'min_length' => 'Book.validation.name.min_length',
                    'max_length' => 'Book.validation.name.max_length',
                ],
            ],
            'author_id' => [
                'label' => 'Book.book_author_id',
                'rules' => [
                    'required',
                    'is_natural_no_zero',
                    self::activeRecordExistsRule(BiblioAuthorModel::class, 'Book.validation.author.not_found'),
                ],
                'errors' => [
                    'required'           => 'Book.validation.author.required',
                    'is_natural_no_zero' => 'Book.validation.author.numeric',
                ],
            ],
            'description' => [
                'label'  => 'Book.book_description',
                'rules'  => ['permit_empty', 'max_length[5000]'],
                'errors' => [
                    'max_length' => 'Book.validation.description.max_length',
                ],
            ],
            'isbn' => [
                'label'  => 'Book.book_isbn',
                'rules'  => ['permit_empty', 'min_length[10]', 'max_length[20]', 'regex_match[/^[0-9Xx\- ]+$/]'],
                'errors' => [
                    'min_length'  => 'Book.validation.isbn.min_length',
                    'max_length'  => 'Book.validation.isbn.max_length',
                    'regex_match' => 'Book.validation.isbn.format',
                ],
            ],
            'publish_date' => [
                'label'  => 'Book.book_publish_date',
                'rules'  => ['permit_empty', 'valid_date[Y-m-d]'],
                'errors' => [
                    'valid_date' => 'Book.validation.publish_date.valid_date',
                ],
            ],
            'editor' => [
                'label'  => 'Book.book_editor',
                'rules'  => ['permit_empty', 'max_length[255]'],
                'errors' => [
                    'max_length' => 'Book.validation.editor.max_length',
                ],
            ],
            'category_id' => [
                'label' => 'Book.book_category_id',
                'rules' => [
                    'required',
                    'is_natural_no_zero',
                    self::activeRecordExistsRule(BiblioCategoryModel::class, 'Book.validation.category.not_found'),
                ],
                'errors' => [
                    'required'           => 'Book.validation.category.required',
                    'is_natural_no_zero' => 'Book.validation.category.numeric',
                ],
            ],
            'is_active' => [
                'label'  => 'Book.book_active',
                'rules'  => ['permit_empty', 'in_list[0,1]'],
                'errors' => [
                    'in_list' => 'Book.validation.is_active.in_list',
                ],
            ],
        ];

        if ($hasImage) {
            $rules['image'] = [
                'label'  => 'Book.book_image',
                'rules'  => [
                    'uploaded[image]',
                    'is_image[image]',
                    'mime_in[image,image/jpg,image/jpeg,image/png,image/webp,image/gif]',
                    'ext_in[image,jpg,jpeg,png,webp,gif]',
                    'max_size[image,2048]',
                ],
                'errors' => [
                    'uploaded' => 'Book.validation.image.is_image',
                    'is_image' => 'Book.validation.image.is_image',
                    'mime_in'  => 'Book.validation.image.mime_in',
                    'ext_in'   => 'Book.validation.image.mime_in',
                    'max_size' => 'Book.validation.image.max_size',
                ],
            ];
        }

        return $rules;
    }

    /**
     * Returns validation rules for reordering a book gallery image (`reorderGalleryImage`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function reorderGalleryRules(): array
    {
        return [
            'direction' => [
                'label'  => 'Book.actions',
                'rules'  => ['required', 'in_list[prev,next,left,right]'],
                'errors' => [
                    'required' => 'Book.validation.gallery_direction.required',
                    'in_list'  => 'Book.validation.gallery_direction.in_list',
                ],
            ],
        ];
    }

    /**
     * Normalizes raw POST book input before validation: trims scalar fields, converts
     * empty arrays and `"null"`/`"undefined"` strings to empty strings, and preserves
     * non-empty arrays so CI4 `StrictRules` rejects malformed payloads with HTTP 422.
     *
     * @param array<string, mixed> $input Raw request input
     *
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $fields = ['name', 'description', 'author_id', 'isbn', 'publish_date', 'category_id', 'editor'];
        $out    = [];

        foreach ($fields as $field) {
            $raw = $input[$field] ?? '';
            if (is_array($raw)) {
                $out[$field] = $raw === [] ? '' : $raw;
            } elseif (is_scalar($raw)) {
                $val         = trim(strip_tags((string) $raw));
                $out[$field] = in_array($val, ['null', 'undefined'], true) ? '' : $val;
            } else {
                $out[$field] = '';
            }
        }

        if (is_string($out['publish_date']) && $out['publish_date'] !== '') {
            $parsed              = \Modules\Biblio\Models\BiblioSingingDayModel::parseToDbDate($out['publish_date']);
            $out['publish_date'] = $parsed ?? $out['publish_date'];
        }

        $rawActive = $input['is_active'] ?? null;
        if (is_array($rawActive)) {
            $out['is_active'] = $rawActive === [] ? '0' : $rawActive;
        } elseif ($rawActive === null || $rawActive === '') {
            $out['is_active'] = '0';
        } elseif (is_scalar($rawActive)) {
            $s = trim((string) $rawActive);
            if (in_array($s, ['1', 'true', 'on'], true)) {
                $out['is_active'] = '1';
            } elseif (in_array($s, ['0', 'false', 'off'], true)) {
                $out['is_active'] = '0';
            } else {
                $out['is_active'] = $s;
            }
        } else {
            $out['is_active'] = '0';
        }

        return $out;
    }

    /**
     * Builds a Closure validation rule verifying that a related foreign-key record
     * (author / category) exists and is active (not soft-deleted) via its CI4 Model.
     *
     * @param class-string<\CodeIgniter\Model> $modelClass   Target Model class with `useSoftDeletes = true`
     * @param string                           $errorLangKey Language key for the validation error message
     *
     * @return \Closure
     */
    private static function activeRecordExistsRule(string $modelClass, string $errorLangKey): \Closure
    {
        return static function (mixed $value, array $data, ?string &$error = null) use ($modelClass, $errorLangKey): bool {
            if ($value === null || $value === '' || ! is_scalar($value) || ! ctype_digit((string) $value)) {
                return true;
            }
            $exists = (new $modelClass())->find((int) $value) !== null;
            if (! $exists) {
                $error = lang($errorLangKey);
            }

            return $exists;
        };
    }
}
