<?php

declare(strict_types=1);

namespace Modules\MenuMng\Validation;

/**
 * MenuMngValidation Class (Validation Rules & Localized Error Keys)
 *
 * Provides centralized validation rules (`$this->validateData()`) for incoming
 * Sidebar Menu Management (`MenuMng`) requests per the Official CodeIgniter 4 Validation guide.
 */
final class MenuMngValidation
{
    /**
     * Normalizes incoming MenuMng/MenuLangMng scalar fields (`trim`, `"null"`/`"undefined"` stripping).
     *
     * @param array<string, mixed> $input Raw JSON or POST input
     *
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $out       = [];
        $arrayKeys = ['title_lang', 'name'];
        foreach ($input as $key => $value) {
            if (is_bool($value)) {
                $out[$key] = $value ? '1' : '0';

                continue;
            }
            if (is_array($value)) {
                if (in_array((string) $key, $arrayKeys, true)) {
                    $out[$key] = $value;
                } else {
                    $out[$key] = $value === [] ? '' : $value;
                }

                continue;
            }
            if (! is_scalar($value) && $value !== null) {
                $out[$key] = $value;

                continue;
            }
            $str = trim((string) ($value ?? ''));
            if (strtolower($str) === 'null' || strtolower($str) === 'undefined') {
                $str = '';
            }
            $out[$key] = $str;
        }

        return $out;
    }

    /**
     * Returns validation rules for saving or updating a menu item or header (`POST /menumng/save` and `POST /menumng/update/(:num)`).
     *
     * @param bool              $requireRoutePath   Whether `route_path` is required (sub-links and direct headers)
     * @param list<string>|null $allowedPermissions Optional permission key whitelist from `Config\AuthGroups`
     *
     * @return array<string, array<string, mixed>>
     */
    public static function saveRules(bool $requireRoutePath = false, ?array $allowedPermissions = null): array
    {
        $perms = $allowedPermissions;
        if ($perms === null) {
            $perms = array_map('strval', array_keys((array) (config('AuthGroups')->permissions ?? [])));
        }
        $permInList = $perms !== [] ? implode(',', $perms) : '__none__';

        $routeRules = [
            $requireRoutePath ? 'required' : 'permit_empty',
            'max_length[255]',
            'regex_match[/^\/[A-Za-z0-9_\/\-]*$/]',
        ];

        return [
            'title' => [
                'label'  => 'MenuMng.val_title',
                'rules'  => ['required', 'min_length[1]', 'max_length[255]'],
                'errors' => [
                    'required'   => 'MenuMng.validation.title_required',
                    'min_length' => 'MenuMng.validation.title_min',
                    'max_length' => 'MenuMng.validation.title_max',
                ],
            ],
            'route_path' => [
                'label'  => 'MenuMng.val_route_path',
                'rules'  => $routeRules,
                'errors' => [
                    'required'    => 'MenuMng.validation.route_required',
                    'max_length'  => 'MenuMng.validation.route_max',
                    'regex_match' => 'MenuMng.validation.route_regex',
                ],
            ],
            'icon' => [
                'label'  => 'MenuMng.val_icon',
                'rules'  => ['permit_empty', 'max_length[100]', 'regex_match[/^pi pi-[a-z0-9\-]+$/]'],
                'errors' => [
                    'max_length'  => 'MenuMng.validation.icon_max',
                    'regex_match' => 'MenuMng.validation.icon_regex',
                ],
            ],
            'icon_color' => [
                'label'  => 'MenuMng.val_icon_color',
                'rules'  => ['permit_empty', 'max_length[24]', 'in_list[brand,indigo,sky,cyan,emerald,teal,violet,purple,amber,rose]'],
                'errors' => [
                    'max_length' => 'MenuMng.validation.color_max',
                    'in_list'    => 'MenuMng.validation.color_in_list',
                ],
            ],
            'permission_name' => [
                'label'  => 'MenuMng.val_permission_name',
                'rules'  => ['permit_empty', 'max_length[100]', 'in_list[' . $permInList . ']'],
                'errors' => [
                    'max_length' => 'MenuMng.validation.permission_max',
                    'in_list'    => 'MenuMng.validation.permission_in_list',
                ],
            ],
            'sort_order' => [
                'label'  => 'MenuMng.val_sort_order',
                'rules'  => ['permit_empty', 'integer', 'greater_than_equal_to[1]', 'less_than_equal_to[9999]'],
                'errors' => [
                    'integer'               => 'MenuMng.validation.sort_integer',
                    'greater_than_equal_to' => 'MenuMng.validation.sort_range',
                    'less_than_equal_to'    => 'MenuMng.validation.sort_range',
                ],
            ],
            'is_header' => [
                'label'  => 'MenuMng.val_is_header',
                'rules'  => ['permit_empty', 'in_list[0,1]'],
                'errors' => [
                    'in_list' => 'MenuMng.validation.flag_in_list',
                ],
            ],
            'is_active' => [
                'label'  => 'MenuMng.val_is_active',
                'rules'  => ['permit_empty', 'in_list[0,1]'],
                'errors' => [
                    'in_list' => 'MenuMng.validation.flag_in_list',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for a single menu reorder entry (`POST /menumng/reorder`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function reorderItemRules(): array
    {
        return [
            'id' => [
                'label'  => 'MenuMng.field_title',
                'rules'  => ['required', 'is_natural_no_zero'],
                'errors' => [
                    'required'           => 'MenuMng.validation.id_required',
                    'is_natural_no_zero' => 'MenuMng.validation.id_natural',
                ],
            ],
            'sort_order' => [
                'label'  => 'MenuMng.val_sort_order',
                'rules'  => ['required', 'integer', 'greater_than_equal_to[1]', 'less_than_equal_to[9999]'],
                'errors' => [
                    'required'              => 'MenuMng.validation.sort_required',
                    'integer'               => 'MenuMng.validation.sort_integer',
                    'greater_than_equal_to' => 'MenuMng.validation.sort_range',
                    'less_than_equal_to'    => 'MenuMng.validation.sort_range',
                ],
            ],
            'parent_id' => [
                'label'  => 'MenuMng.field_parent',
                'rules'  => ['permit_empty', 'is_natural'],
                'errors' => [
                    'is_natural' => 'MenuMng.validation.parent_integer',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for bulk menu translation saves (`POST /menulangmng/save`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function bulkLangRules(): array
    {
        return [
            'group_key' => [
                'label'  => 'MenuMng.langmng_groups_title',
                'rules'  => ['required', 'min_length[1]', 'max_length[100]'],
                'errors' => [
                    'required'   => 'MenuMng.validation.group_required',
                    'min_length' => 'MenuMng.validation.group_min',
                    'max_length' => 'MenuMng.validation.group_max',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for a single language option item (`POST /menulangmng/save-languages`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function languageItemRules(): array
    {
        return [
            'code' => [
                'label'  => 'MenuMng.langmng_col_code',
                'rules'  => ['required', 'min_length[2]', 'max_length[5]', 'regex_match[/^[a-z]{2,5}$/]'],
                'errors' => [
                    'required'    => 'MenuMng.validation.code_required',
                    'min_length'  => 'MenuMng.validation.code_min',
                    'max_length'  => 'MenuMng.validation.code_max',
                    'regex_match' => 'MenuMng.validation.code_alpha_num',
                ],
            ],
            'order' => [
                'label'  => 'MenuMng.langmng_col_order',
                'rules'  => ['permit_empty', 'integer', 'greater_than_equal_to[1]', 'less_than_equal_to[9999]'],
                'errors' => [
                    'integer'               => 'MenuMng.validation.sort_integer',
                    'greater_than_equal_to' => 'MenuMng.validation.sort_range',
                    'less_than_equal_to'    => 'MenuMng.validation.sort_range',
                ],
            ],
            'status' => [
                'label'  => 'MenuMng.langmng_col_status',
                'rules'  => ['permit_empty', 'in_list[0,1]'],
                'errors' => [
                    'in_list' => 'MenuMng.validation.flag_in_list',
                ],
            ],
        ];
    }
}
