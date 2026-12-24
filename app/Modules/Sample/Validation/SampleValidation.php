<?php

declare(strict_types=1);

namespace Modules\Sample\Validation;

/**
 * SampleValidation Class (Official CI4 `snake_case` Validation Rules)
 *
 * Provides centralized validation rules (`$this->validateData()`) for the
 * Sample (Hello World) module records and profile extension tab.
 */
final class SampleValidation
{
    /**
     * Normalizes incoming scalar fields so empty arrays (`[]`) collapse to `''`
     * while non-empty arrays remain arrays for StrictRules HTTP 422 rejection
     * instead of triggering PHP 8 `Array to string conversion` crashes.
     *
     * @param array<string, mixed> $input Raw request or tab payload
     *
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $normalized = [];

        foreach ($input as $key => $value) {
            $field = (string) $key;
            if (is_array($value)) {
                $normalized[$field] = $value === [] ? '' : $value;
            } elseif (is_string($value)) {
                $normalized[$field] = trim($value);
            } elseif (is_scalar($value)) {
                $normalized[$field] = trim((string) $value);
            } else {
                $normalized[$field] = '';
            }
        }

        return $normalized;
    }

    /**
     * Returns validation rules for Sample (Hello World) SQL records (`sample_items`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getSaveRules(): array
    {
        return [
            'name' => [
                'label'  => 'Sample.validation.name',
                'rules'  => ['required', 'string', 'min_length[2]', 'max_length[191]'],
                'errors' => [
                    'required'   => 'Sample.validation.name_required',
                    'min_length' => 'Sample.validation.name_min_length',
                    'max_length' => 'Sample.validation.name_max_length',
                ],
            ],
            'description' => [
                'label'  => 'Sample.validation.description',
                'rules'  => ['permit_empty', 'string', 'max_length[5000]'],
                'errors' => [
                    'max_length' => 'Sample.validation.description_max_length',
                ],
            ],
            'is_active' => [
                'label'  => 'Sample.validation.is_active',
                'rules'  => ['permit_empty', 'in_list[0,1]'],
                'errors' => [
                    'in_list' => 'Sample.validation.is_active_in_list',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for the Sample user profile tab (`sample_profiles`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getProfileRules(): array
    {
        return [
            'signature' => [
                'label'  => 'Sample.validation.signature',
                'rules'  => ['required', 'string', 'min_length[2]', 'max_length[191]'],
                'errors' => [
                    'required'   => 'Sample.validation.signature_required',
                    'min_length' => 'Sample.validation.signature_min_length',
                    'max_length' => 'Sample.validation.signature_max_length',
                ],
            ],
            'note' => [
                'label'  => 'Sample.validation.note',
                'rules'  => ['permit_empty', 'string', 'max_length[5000]'],
                'errors' => [
                    'max_length' => 'Sample.validation.note_max_length',
                ],
            ],
        ];
    }
}
