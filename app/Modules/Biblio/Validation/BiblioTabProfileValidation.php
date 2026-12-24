<?php

declare(strict_types=1);

namespace Modules\Biblio\Validation;

use Modules\Biblio\Models\BiblioAuthorModel;
use Modules\Biblio\Models\BiblioCategoryModel;

/**
 * BiblioTabProfileValidation Class (Standalone Reader Profile Tab Validation Rules)
 *
 * Defines validation rules and active foreign-key checks for the library reader
 * membership profile (`biblio_user_profiles`) managed via `BiblioTabProfileController`
 * (`libraries/validation.html`).
 */
final class BiblioTabProfileValidation
{
    /**
     * Builds validation rules for the Biblio Reader Profile / UserMng inner tab (`biblio_user_profiles`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function rules(): array
    {
        return [
            'member_card_no' => [
                'label'  => 'BiblioAddTabs.profile_tab.member_card_label',
                'rules'  => ['permit_empty', 'max_length[64]'],
                'errors' => [
                    'max_length' => 'BiblioAddTabs.profile_tab.member_card_max_err',
                ],
            ],
            'favorite_category_id' => [
                'label'  => 'BiblioAddTabs.profile_tab.fav_cat_select_lbl',
                'rules'  => [
                    'permit_empty',
                    'is_natural_no_zero',
                    self::activeRecordExistsRule(BiblioCategoryModel::class, 'Book.validation.category.not_found'),
                ],
                'errors' => [
                    'is_natural_no_zero' => 'Book.validation.category.numeric',
                ],
            ],
            'favorite_author_id' => [
                'label'  => 'BiblioAddTabs.profile_tab.fav_aut_select_lbl',
                'rules'  => [
                    'permit_empty',
                    'is_natural_no_zero',
                    self::activeRecordExistsRule(BiblioAuthorModel::class, 'Book.validation.author.not_found'),
                ],
                'errors' => [
                    'is_natural_no_zero' => 'Book.validation.author.numeric',
                ],
            ],
            'reading_goal_annual' => [
                'label'  => 'BiblioAddTabs.profile_tab.reading_goal_label',
                'rules'  => ['permit_empty', 'is_natural', 'less_than_equal_to[1000]'],
                'errors' => [
                    'is_natural'         => 'BiblioAddTabs.profile_tab.reading_goal_num_err',
                    'less_than_equal_to' => 'BiblioAddTabs.profile_tab.reading_goal_max_err',
                ],
            ],
            'curator_notes' => [
                'label'  => 'BiblioAddTabs.profile_tab.curator_notes_label',
                'rules'  => ['permit_empty', 'max_length[2000]'],
                'errors' => [
                    'max_length' => 'BiblioAddTabs.profile_tab.curator_notes_max_err',
                ],
            ],
        ];
    }

    /**
     * Normalizes raw profile tab POST input before validation: trims scalar fields,
     * collapses empty arrays to empty strings, and preserves non-empty arrays so
     * CI4 `StrictRules` rejects malformed payloads with HTTP 422.
     *
     * @param array<string, mixed> $input Raw request input
     *
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $fields = ['member_card_no', 'favorite_category_id', 'favorite_author_id', 'reading_goal_annual', 'curator_notes'];
        $out    = [];

        foreach ($fields as $field) {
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

    /**
     * Builds a Closure validation rule verifying that a related foreign-key record
     * (author / category) exists and is active (not soft-deleted) via its CI4 Model.
     *
     * @param class-string<\CodeIgniter\Model> $modelClass   Target Model class with `useSoftDeletes = true`
     * @param string              $errorLangKey Language key for the validation error message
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
