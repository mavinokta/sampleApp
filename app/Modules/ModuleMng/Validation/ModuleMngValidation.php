<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Validation;

/**
 * ModuleMngValidation Class (Official CodeIgniter 4 Validation Rules)
 *
 * Provides centralized validation rules (`$this->validateData()`) for incoming
 * Module Management (`ModuleMng`) requests with localization key strings (`VAL-01`).
 */
final class ModuleMngValidation
{
    /**
     * Normalizes incoming scalar strings by trimming whitespace and clearing `"null"` / `"undefined"` literals.
     *
     * @param array<string, mixed> $input Raw request payload
     *
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $normalized = [];
        foreach ($input as $key => $val) {
            if (is_array($val)) {
                $normalized[(string) $key] = $val === [] ? '' : self::normalizeInput($val);
                continue;
            }
            if (is_bool($val) || is_int($val) || is_float($val)) {
                $normalized[(string) $key] = $val;
                continue;
            }
            $str   = is_scalar($val) ? trim((string) $val) : '';
            $lower = strtolower($str);
            $normalized[(string) $key] = ($lower === 'null' || $lower === 'undefined') ? '' : $str;
        }

        return $normalized;
    }

    /**
     * Parses mixed request boolean representations into strict boolean.
     *
     * @param mixed $raw Raw field value
     *
     * @return bool
     */
    public static function parseLooseBool(mixed $raw): bool
    {
        return ! empty($raw) && ($raw === true || $raw === 'true' || $raw === 1 || $raw === '1' || $raw === 'on');
    }

    /**
     * Builds normalized input payload for `POST /modulemng/update-module-info/{key}`.
     *
     * @param string               $moduleKey Target module key
     * @param array<string, mixed> $input     Normalized request payload
     *
     * @return array<string, string>
     */
    public static function buildUpdateInfoInput(string $moduleKey, array $input): array
    {
        return [
            'moduleKey'         => trim($moduleKey),
            'moduleTitle'       => trim((string) ($input['moduleTitle'] ?? '')),
            'moduleDescription' => trim((string) ($input['moduleDescription'] ?? '')),
            'moduleIcon'        => trim((string) ($input['moduleIcon'] ?? 'pi pi-box')),
            'moduleColor'       => trim((string) ($input['moduleColor'] ?? 'brand')),
            'moduleSiteTitle'   => trim((string) ($input['moduleSiteTitle'] ?? '')),
            'moduleSiteSlogan'  => trim((string) ($input['moduleSiteSlogan'] ?? '')),
            'expectedUpdatedAt' => trim((string) ($input['expectedUpdatedAt'] ?? '')),
        ];
    }

    /**
     * Returns validation rules for querying users directly assigned to a permission (`GET /modulemng/permission-users`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function permissionUsersRules(): array
    {
        return [
            'permission' => [
                'label'  => 'ModuleMng.col_rbac',
                'rules'  => ['required', 'string', 'max_length[120]', 'regex_match[/^[a-zA-Z0-9._\-]+$/]'],
                'errors' => [
                    'required'    => 'ModuleMng.validation.permission_required',
                    'max_length'  => 'ModuleMng.validation.permission_max_length',
                    'regex_match' => 'ModuleMng.validation.permission_regex',
                ],
            ],
            'search' => [
                'label'  => 'ModuleMng.perm_users_title',
                'rules'  => ['permit_empty', 'string', 'max_length[120]'],
                'errors' => [
                    'max_length' => 'ModuleMng.validation.search_max_length',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for toggling a module's status or installing/uninstalling/updating a module.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function toggleModuleRules(): array
    {
        return [
            'moduleKey' => [
                'label'  => 'ModuleMng.val_module_key',
                'rules'  => ['required', 'max_length[100]', 'alpha_dash'],
                'errors' => [
                    'required'   => 'ModuleMng.validation.module_key_required',
                    'max_length' => 'ModuleMng.validation.module_key_max_length',
                    'alpha_dash' => 'ModuleMng.validation.module_key_alpha_dash',
                ],
            ],
            'enabled' => [
                'label'  => 'ModuleMng.val_module_status',
                'rules'  => ['permit_empty', 'in_list[0,1,true,false]'],
                'errors' => [
                    'in_list' => 'ModuleMng.validation.flag_in_list',
                ],
            ],
            'purge' => [
                'label'  => 'ModuleMng.purge_tables_label',
                'rules'  => ['permit_empty', 'in_list[0,1,true,false]'],
                'errors' => [
                    'in_list' => 'ModuleMng.validation.flag_in_list',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for revoking a direct permission from a user (`POST /modulemng/revoke-permission-user`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function revokePermissionUserRules(): array
    {
        return [
            'permission' => [
                'label'  => 'ModuleMng.col_rbac',
                'rules'  => ['required', 'string', 'max_length[120]', 'regex_match[/^[a-zA-Z0-9._\-]+$/]'],
                'errors' => [
                    'required'    => 'ModuleMng.validation.permission_required',
                    'max_length'  => 'ModuleMng.validation.permission_max_length',
                    'regex_match' => 'ModuleMng.validation.permission_regex',
                ],
            ],
            'userId' => [
                'label'  => 'ModuleMng.member_unit',
                'rules'  => ['required', 'is_natural_no_zero'],
                'errors' => [
                    'required'           => 'ModuleMng.validation.user_id_required',
                    'is_natural_no_zero' => 'ModuleMng.validation.user_id_natural',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for updating module metadata in the `systemmodules` table.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function updateModuleInfoRules(): array
    {
        return [
            'moduleKey' => [
                'label'  => 'ModuleMng.val_module_key',
                'rules'  => ['required', 'max_length[100]', 'alpha_dash'],
                'errors' => [
                    'required'   => 'ModuleMng.validation.module_key_required',
                    'max_length' => 'ModuleMng.validation.module_key_max_length',
                    'alpha_dash' => 'ModuleMng.validation.module_key_alpha_dash',
                ],
            ],
            'moduleTitle' => [
                'label'  => 'ModuleMng.val_module_title',
                'rules'  => ['required', 'string', 'min_length[2]', 'max_length[191]'],
                'errors' => [
                    'required'   => 'ModuleMng.validation.module_title_required',
                    'min_length' => 'ModuleMng.validation.module_title_min_length',
                    'max_length' => 'ModuleMng.validation.module_title_max_length',
                ],
            ],
            'moduleDescription' => [
                'label'  => 'ModuleMng.val_module_desc',
                'rules'  => ['permit_empty', 'string', 'max_length[1000]'],
                'errors' => [
                    'max_length' => 'ModuleMng.validation.module_desc_max_length',
                ],
            ],
            'moduleIcon' => [
                'label'  => 'ModuleMng.val_module_icon',
                'rules'  => ['permit_empty', 'string', 'max_length[64]', 'regex_match[/^(?:pi\s+pi-[a-z0-9-]+|pi-[a-z0-9-]+|[a-z0-9-]+)$/i]'],
                'errors' => [
                    'max_length'  => 'ModuleMng.validation.module_icon_max_length',
                    'regex_match' => 'ModuleMng.validation.module_icon_regex',
                ],
            ],
            'moduleColor' => [
                'label'  => 'ModuleMng.val_module_color',
                'rules'  => ['permit_empty', 'in_list[brand,emerald,sky,cyan,indigo,amber,rose,purple,violet,teal]'],
                'errors' => [
                    'in_list' => 'ModuleMng.validation.module_color_in_list',
                ],
            ],
            'moduleSiteTitle' => [
                'label'  => 'ModuleMng.val_site_title',
                'rules'  => ['permit_empty', 'string', 'max_length[191]'],
                'errors' => [
                    'max_length' => 'ModuleMng.validation.site_title_max_length',
                ],
            ],
            'moduleSiteSlogan' => [
                'label'  => 'ModuleMng.val_site_slogan',
                'rules'  => ['permit_empty', 'string', 'max_length[255]'],
                'errors' => [
                    'max_length' => 'ModuleMng.validation.site_slogan_max_length',
                ],
            ],
            'expectedUpdatedAt' => [
                'label'  => 'ModuleMng.meta_db_version',
                'rules'  => ['permit_empty', 'string', 'max_length[40]'],
                'errors' => [
                    'max_length' => 'ModuleMng.validation.snapshot_max_length',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for toggling a module sub-feature (`POST /modulemng/toggle-module-feature/(:segment)`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function toggleFeatureRules(): array
    {
        return [
            'moduleKey' => [
                'label'  => 'ModuleMng.val_module_key',
                'rules'  => ['required', 'max_length[100]', 'alpha_dash'],
                'errors' => [
                    'required'   => 'ModuleMng.validation.module_key_required',
                    'max_length' => 'ModuleMng.validation.module_key_max_length',
                    'alpha_dash' => 'ModuleMng.validation.module_key_alpha_dash',
                ],
            ],
            'feature' => [
                'label'  => 'ModuleMng.val_feature',
                'rules'  => ['required', 'in_list[landing,dashboard,profile,usermng,usermenu,settings,menu]'],
                'errors' => [
                    'required' => 'ModuleMng.validation.feature_required',
                    'in_list'  => 'ModuleMng.validation.feature_in_list',
                ],
            ],
            'active' => [
                'label'  => 'ModuleMng.val_feature_state',
                'rules'  => ['permit_empty', 'in_list[0,1,true,false]'],
                'errors' => [
                    'in_list' => 'ModuleMng.validation.flag_in_list',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for synchronizing a module's setup (`POST /modulemng/sync-module/(:segment)`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function syncModuleRules(): array
    {
        return [
            'moduleKey' => [
                'label'  => 'ModuleMng.val_module_key',
                'rules'  => ['required', 'max_length[100]', 'alpha_dash'],
                'errors' => [
                    'required'   => 'ModuleMng.validation.module_key_required',
                    'max_length' => 'ModuleMng.validation.module_key_max_length',
                    'alpha_dash' => 'ModuleMng.validation.module_key_alpha_dash',
                ],
            ],
            'scope' => [
                'label'  => 'ModuleMng.val_sync_scope',
                'rules'  => ['required', 'in_list[all,sql,menu,rbac]'],
                'errors' => [
                    'required' => 'ModuleMng.validation.sync_scope_required',
                    'in_list'  => 'ModuleMng.validation.sync_scope_in_list',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for saving a module settings tab (`POST /modulemng/save-module-tab/(:segment)`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function saveModuleTabRules(): array
    {
        return [
            'tabKey' => [
                'label'  => 'ModuleMng.val_tab_key',
                'rules'  => ['required', 'max_length[64]', 'alpha_dash'],
                'errors' => [
                    'required'   => 'ModuleMng.validation.tab_key_required',
                    'max_length' => 'ModuleMng.validation.tab_key_max_length',
                    'alpha_dash' => 'ModuleMng.validation.tab_key_alpha_dash',
                ],
            ],
            'expectedTabHash' => [
                'label'  => 'ModuleMng.val_tab_key',
                'rules'  => ['permit_empty', 'max_length[64]', 'alpha_numeric'],
                'errors' => [
                    'max_length'    => 'ModuleMng.validation.snapshot_max_length',
                    'alpha_numeric' => 'ModuleMng.validation.snapshot_alnum',
                ],
            ],
        ];
    }

    /**
     * Dynamically compiles CodeIgniter 4 Validation rules for a module settings tab (`Config/Module.php` `settingsTabs`).
     *
     * @param array<string, mixed> $tabDef Tab definition array containing `fields`
     *
     * @return array<string, array<string, mixed>>
     */
    public static function buildSettingsTabRules(array $tabDef): array
    {
        $rules = [];

        foreach ((array) ($tabDef['fields'] ?? []) as $field) {
            $fName     = (string) ($field['name'] ?? '');
            $fType     = (string) ($field['type'] ?? 'text');
            $rawLabel  = trim((string) ($field['label'] ?? $fName));
            $fLabel    = str_contains($rawLabel, ' ') ? str_replace('.', '', $rawLabel) : $rawLabel;
            $rawRules  = $field['rules'] ?? '';
            $ruleList  = [];

            if ($fName === '') {
                continue;
            }

            if (is_array($rawRules) && $rawRules !== []) {
                $ruleList = array_values(array_filter(array_map('strval', $rawRules), static fn (string $r): bool => trim($r) !== ''));
            } elseif (is_string($rawRules) && trim($rawRules) !== '') {
                $ruleList = array_values(array_filter(array_map('trim', explode('|', $rawRules)), static fn (string $r): bool => $r !== ''));
            }

            if ($ruleList === []) {
                if ($fType === 'boolean' || $fType === 'switch') {
                    $ruleList = ['permit_empty', 'in_list[0,1,true,false,on]'];
                } elseif ($fType === 'select' && ! empty($field['options']) && is_array($field['options'])) {
                    $allowed = [];
                    foreach ($field['options'] as $opt) {
                        if (is_array($opt) && isset($opt['value']) && is_scalar($opt['value'])) {
                            $allowed[] = trim((string) $opt['value']);
                        }
                    }
                    $allowed = array_values(array_filter(array_unique($allowed), static fn (string $v): bool => $v !== ''));
                    if ($allowed !== []) {
                        $ruleList = ['permit_empty', 'in_list[' . implode(',', $allowed) . ']'];
                    }
                } else {
                    $ruleList = ['permit_empty', 'string', 'max_length[500]'];
                }
            }

            if ($ruleList !== []) {
                $rules[$fName] = [
                    'label' => $fLabel,
                    'rules' => $ruleList,
                ];
            }
        }

        return $rules;
    }
}
