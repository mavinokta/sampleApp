<?php

declare(strict_types=1);

namespace Modules\Biblio\Validation;

/**
 * BiblioSystemValidation Class (System & Recycle Bin Validation Rules)
 *
 * Defines validation rules for Recycle Bin bulk operations (`restore` / `purge`)
 * handled by `BiblioSystemController`.
 */
final class BiblioSystemValidation
{
    /**
     * Returns validation rules for bulk Recycle Bin actions (`bulkTrashAction`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function bulkTrashRules(): array
    {
        return [
            'bulkAction' => [
                'label'  => 'BiblioSystem.trash.bulk_action_label',
                'rules'  => ['required', 'in_list[restore,purge]'],
                'errors' => [
                    'required' => 'BiblioSystem.trash.bulk_action_required',
                    'in_list'  => 'BiblioSystem.trash.bulk_action_invalid',
                ],
            ],
        ];
    }

    /**
     * Normalizes raw bulk trash request input before validation.
     *
     * @param array<string, mixed> $input Raw request input
     *
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $raw = $input['bulkAction'] ?? '';
        if (is_array($raw)) {
            return ['bulkAction' => $raw === [] ? '' : $raw];
        }

        return ['bulkAction' => is_scalar($raw) ? trim((string) $raw) : ''];
    }
}
