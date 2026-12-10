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
                'label'  => lang('BiblioSystem.trash.bulk_action_label'),
                'rules'  => ['required', 'in_list[restore,purge]'],
                'errors' => [
                    'required' => 'BiblioSystem.trash.bulk_action_required',
                    'in_list'  => 'BiblioSystem.trash.bulk_action_invalid',
                ],
            ],
        ];
    }
}
