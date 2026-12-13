<?php

declare(strict_types=1);

namespace Modules\RoleMng\Validation;

/**
 * RoleMngValidation Class (RoleMng Input Normalization and Matrix Validation)
 *
 * Sanitizes and validates matrix and user permission arrays against the allowed
 * group and permission keys defined in `Config\AuthGroups` and `Config/Module.php`.
 */
final class RoleMngValidation
{
    /**
     * Maximum number of array items permitted per bulk permission or group request (`SEC-08`).
     *
     * @var int
     */
    public const MAX_BULK_ITEMS = 500;

    /**
     * Verifies that a submitted array parameter does not exceed the bulk item safety cap.
     *
     * @param mixed $items Raw POST value (`groups` or `permissions`)
     * @param int   $max   Maximum allowed element count
     *
     * @return bool
     */
    public static function isWithinBulkLimit(mixed $items, int $max = self::MAX_BULK_ITEMS): bool
    {
        if ($items === null || is_scalar($items)) {
            return true;
        }

        return is_array($items) && count($items) <= $max;
    }

    /**
     * Safely sanitizes an array of permission or group keys (`string[]`),
     * removing empty values and duplicates.
     *
     * @param mixed             $items
     * @param list<string>|null $allowedKeys When provided, only keys present in this whitelist are accepted.
     *
     * @return list<string>
     */
    public static function sanitizeStringArray($items, ?array $allowedKeys = null): array
    {
        if (is_string($items)) {
            $items = [$items];
        }
        if (! is_array($items)) {
            return [];
        }
        $items = array_slice($items, 0, self::MAX_BULK_ITEMS);

        $clean = [];
        foreach ($items as $item) {
            if (! is_scalar($item)) {
                continue;
            }
            $val = trim(strip_tags((string) $item));
            if ($val === '') {
                continue;
            }
            if ($allowedKeys !== null && ! in_array($val, $allowedKeys, true)) {
                continue;
            }
            $clean[] = $val;
        }

        return array_values(array_unique($clean));
    }

    /**
     * Normalizes a group key (`name`).
     *
     * @param string $name Raw group key or name input.
     *
     * @return string
     */
    public static function normalizeGroupKey(string $name): string
    {
        return strtolower(trim(strip_tags($name)));
    }

    /**
     * Returns validation rules for saving a role group's permission matrix (`saveGroup`).
     *
     * @param list<string> $allowedGroups Whitelisted group keys from `Config\AuthGroups::$groups`
     *
     * @return array<string, array<string, mixed>>
     */
    public static function saveGroupRules(array $allowedGroups = []): array
    {
        $groupWhitelist = $allowedGroups !== [] ? implode(',', $allowedGroups) : '__none__';

        return [
            'name' => [
                'label'  => lang('RoleMng.defined_role_groups'),
                'rules'  => ['required', 'max_length[100]', 'alpha_dash', 'in_list[' . $groupWhitelist . ']'],
                'errors' => [
                    'required'   => 'RoleMng.validation.group_required',
                    'max_length' => 'RoleMng.validation.group_invalid',
                    'alpha_dash' => 'RoleMng.validation.group_invalid',
                    'in_list'    => 'RoleMng.validation.group_invalid',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for removing a user from a Shield group (`removeGroupMember`).
     *
     * @param list<string> $allowedGroups Whitelisted group keys from `Config\AuthGroups::$groups`
     *
     * @return array<string, array<string, mixed>>
     */
    public static function removeGroupMemberRules(array $allowedGroups = []): array
    {
        $groupWhitelist = $allowedGroups !== [] ? implode(',', $allowedGroups) : '__none__';

        return [
            'user_id' => [
                'label'  => lang('RoleMng.user_id_label'),
                'rules'  => ['required', 'is_natural_no_zero'],
                'errors' => [
                    'required'           => 'RoleMng.validation.user_id_invalid',
                    'is_natural_no_zero' => 'RoleMng.validation.user_id_invalid',
                ],
            ],
            'group' => [
                'label'  => lang('RoleMng.defined_role_groups'),
                'rules'  => ['required', 'max_length[100]', 'alpha_dash', 'in_list[' . $groupWhitelist . ']'],
                'errors' => [
                    'required'   => 'RoleMng.validation.group_required',
                    'max_length' => 'RoleMng.validation.group_invalid',
                    'alpha_dash' => 'RoleMng.validation.group_invalid',
                    'in_list'    => 'RoleMng.validation.group_invalid',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for revoking a direct user permission (`revokeDirectPermission`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function revokeDirectPermissionRules(): array
    {
        return [
            'user_id' => [
                'label'  => lang('RoleMng.user_id_label'),
                'rules'  => ['required', 'is_natural_no_zero'],
                'errors' => [
                    'required'           => 'RoleMng.validation.user_id_invalid',
                    'is_natural_no_zero' => 'RoleMng.validation.user_id_invalid',
                ],
            ],
            'permission' => [
                'label'  => lang('RoleMng.perm_key_label'),
                'rules'  => ['required', 'max_length[100]', 'regex_match[/^[a-z0-9_.-]+$/i]'],
                'errors' => [
                    'required'    => 'RoleMng.validation.perm_required',
                    'max_length'  => 'RoleMng.validation.perm_invalid',
                    'regex_match' => 'RoleMng.validation.perm_invalid',
                ],
            ],
        ];
    }
}
