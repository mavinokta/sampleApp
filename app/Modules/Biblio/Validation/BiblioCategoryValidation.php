<?php

declare(strict_types=1);

namespace Modules\Biblio\Validation;

use Modules\Biblio\Models\BiblioCategoryModel;

/**
 * BiblioCategoryValidation Class (Standalone Category Validation Rules)
 *
 * Defines validation rules and localized error messages for category creation
 * and update operations (`biblio_categories` table) across both HTML form and
 * Vue 3 (MPA) API flows (`libraries/validation.html`).
 */
final class BiblioCategoryValidation
{
    /**
     * Returns category form validation rules (`name`, `description`).
     *
     * Uses an official CodeIgniter 4 Closure rule (`libraries/validation.html#using-closure-rule`)
     * via `BiblioCategoryModel::withDeleted()` to distinguish between an active duplicate category
     * name (`unique`) and a soft-deleted duplicate category in the Recycle Bin (`unique_in_trash`).
     *
     * @param int|null $id Existing category ID to exclude during update operations
     *
     * @return array<string, array<string, mixed>>
     */
    public static function rules(?int $id = null): array
    {
        return [
            'name' => [
                'label' => 'Category.category_name',
                'rules' => [
                    'required',
                    'min_length[2]',
                    'max_length[255]',
                    static function (mixed $value, array $data, ?string &$error = null) use ($id): bool {
                        $submittedName = is_scalar($value) ? trim(strip_tags((string) $value)) : '';
                        if ($submittedName === '') {
                            return true;
                        }

                        $model = (new BiblioCategoryModel())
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
                            ? lang('Category.validation.name.unique_in_trash')
                            : lang('Category.validation.name.unique');

                        return false;
                    },
                ],
                'errors' => [
                    'required'   => 'Category.validation.name.required',
                    'min_length' => 'Category.validation.name.min_length',
                    'max_length' => 'Category.validation.name.max_length',
                ],
            ],
            'description' => [
                'label'  => 'Category.category_description',
                'rules'  => ['permit_empty', 'max_length[1000]'],
                'errors' => [
                    'max_length' => 'Category.validation.description.max_length',
                ],
            ],
        ];
    }

    /**
     * Normalizes raw POST input before validation: trims scalar fields, converts
     * empty arrays to empty strings, and preserves non-empty arrays so CI4
     * `StrictRules` rejects malformed payloads with HTTP 422.
     *
     * @param array<string, mixed> $input Raw request input
     *
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $out = [];
        foreach (['name', 'description'] as $field) {
            $raw = $input[$field] ?? '';
            if (is_array($raw)) {
                $out[$field] = $raw === [] ? '' : $raw;
            } elseif (is_scalar($raw)) {
                $out[$field] = trim(strip_tags((string) $raw));
            } else {
                $out[$field] = '';
            }
        }

        return $out;
    }
}
