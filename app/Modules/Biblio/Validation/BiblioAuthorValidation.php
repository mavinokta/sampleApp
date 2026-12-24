<?php

declare(strict_types=1);

namespace Modules\Biblio\Validation;

use Modules\Biblio\Models\BiblioAuthorModel;

/**
 * BiblioAuthorValidation Class (Standalone Author Validation Rules)
 *
 * Defines validation rules and localized error messages for author creation
 * and update operations (`biblio_authors` table) across both HTML form and
 * Vue 3 (MPA) API flows (`libraries/validation.html`).
 */
final class BiblioAuthorValidation
{
    /**
     * Returns author form validation rules (`name`, `biography`).
     *
     * Uses an official CodeIgniter 4 Closure rule (`libraries/validation.html#using-closure-rule`)
     * via `BiblioAuthorModel::withDeleted()` to distinguish between an active duplicate author
     * name (`unique`) and a soft-deleted duplicate author in the Recycle Bin (`unique_in_trash`).
     *
     * @param int|null $id Existing author ID to exclude during update operations
     *
     * @return array<string, array<string, mixed>>
     */
    public static function rules(?int $id = null): array
    {
        return [
            'name' => [
                'label' => 'Author.author_name',
                'rules' => [
                    'required',
                    'min_length[2]',
                    'max_length[255]',
                    static function (mixed $value, array $data, ?string &$error = null) use ($id): bool {
                        $submittedName = is_scalar($value) ? trim(strip_tags((string) $value)) : '';
                        if ($submittedName === '') {
                            return true;
                        }

                        $model = (new BiblioAuthorModel())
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
                            ? lang('Author.validation.name.unique_in_trash')
                            : lang('Author.validation.name.unique');

                        return false;
                    },
                ],
                'errors' => [
                    'required'   => 'Author.validation.name.required',
                    'min_length' => 'Author.validation.name.min_length',
                    'max_length' => 'Author.validation.name.max_length',
                ],
            ],
            'biography' => [
                'label'  => 'Author.author_biography',
                'rules'  => ['permit_empty', 'max_length[1000]'],
                'errors' => [
                    'max_length' => 'Author.validation.biography.max_length',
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
        foreach (['name', 'biography'] as $field) {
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
