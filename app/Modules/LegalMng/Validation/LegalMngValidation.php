<?php

declare(strict_types=1);

namespace Modules\LegalMng\Validation;

/**
 * LegalMngValidation (`app/Modules/LegalMng/Validation/LegalMngValidation.php`)
 *
 * Provides centralized validation rules (`$this->validateData()`) with localized
 * error definitions (`VAL-01`) for legal pages and corporate imprint settings.
 */
final class LegalMngValidation
{
    /**
     * Trims scalar inputs, strips literal `"null"`/`"undefined"` markers, lowercases `slug`,
     * and normalizes boolean flags (`0`/`1`) before `$this->validateData()`.
     *
     * @param array<string, mixed> $input Raw JSON or POST request payload
     *
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $out      = [];
        $flagKeys = ['show_in_footer', 'show_in_register', 'is_active'];

        foreach ($input as $key => $value) {
            if (is_bool($value)) {
                if (in_array($key, $flagKeys, true)) {
                    $out[$key] = $value ? '1' : '0';
                } else {
                    $out[$key] = $value ? '1' : '';
                }

                continue;
            }

            if (is_array($value)) {
                $out[$key] = $value === [] ? '' : $value;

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

            if ($key === 'slug') {
                $str = strtolower($str);
            } elseif (in_array($key, $flagKeys, true) && $str !== '') {
                $lower = strtolower($str);
                if (in_array($lower, ['1', 'true', 'on', 'yes'], true)) {
                    $str = '1';
                } elseif (in_array($lower, ['0', 'false', 'off', 'no'], true)) {
                    $str = '0';
                }
            }

            $out[$key] = $str;
        }

        return $out;
    }

    /**
     * Returns validation rules for creating or updating a legal page.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function saveRules(): array
    {
        return [
            'module_key' => [
                'label'  => 'LegalMng.field_scope',
                'rules'  => ['permit_empty', 'max_length[64]', 'alpha_dash'],
                'errors' => [
                    'max_length' => 'LegalMng.val_imprint_max',
                    'alpha_dash' => 'LegalMng.val_slug_invalid',
                ],
            ],
            'slug' => [
                'label'  => 'LegalMng.field_slug',
                'rules'  => ['required', 'max_length[64]', 'regex_match[/^(?!api$)[a-z0-9]+(?:-[a-z0-9]+)*$/]'],
                'errors' => [
                    'required'    => 'LegalMng.val_slug_required',
                    'max_length'  => 'LegalMng.val_slug_invalid',
                    'regex_match' => 'LegalMng.val_slug_invalid',
                ],
            ],
            'title_tr' => [
                'label'  => 'LegalMng.field_title_tr',
                'rules'  => ['required', 'min_length[2]', 'max_length[255]'],
                'errors' => [
                    'required'   => 'LegalMng.val_title_required',
                    'min_length' => 'LegalMng.val_title_required',
                    'max_length' => 'LegalMng.val_title_max',
                ],
            ],
            'content_tr' => [
                'label'  => 'LegalMng.field_content_tr',
                'rules'  => ['required', 'min_length[10]', 'max_length[200000]'],
                'errors' => [
                    'required'   => 'LegalMng.val_content_required',
                    'min_length' => 'LegalMng.val_content_required',
                    'max_length' => 'LegalMng.val_content_max',
                ],
            ],
            'title_en' => [
                'label'  => 'LegalMng.field_title_en',
                'rules'  => ['permit_empty', 'min_length[2]', 'max_length[255]'],
                'errors' => [
                    'min_length' => 'LegalMng.val_title_en_min',
                    'max_length' => 'LegalMng.val_title_max',
                ],
            ],
            'content_en' => [
                'label'  => 'LegalMng.field_content_en',
                'rules'  => ['permit_empty', 'min_length[10]', 'max_length[200000]'],
                'errors' => [
                    'min_length' => 'LegalMng.val_content_en_min',
                    'max_length' => 'LegalMng.val_content_max',
                ],
            ],
            'show_in_footer' => [
                'label'  => 'LegalMng.field_show_footer',
                'rules'  => ['permit_empty', 'in_list[0,1]'],
                'errors' => [
                    'in_list' => 'LegalMng.val_flag_invalid',
                ],
            ],
            'show_in_register' => [
                'label'  => 'LegalMng.field_show_register',
                'rules'  => ['permit_empty', 'in_list[0,1]'],
                'errors' => [
                    'in_list' => 'LegalMng.val_flag_invalid',
                ],
            ],
            'sort_order' => [
                'label'  => 'LegalMng.field_sort_order',
                'rules'  => ['permit_empty', 'integer', 'greater_than_equal_to[1]', 'less_than_equal_to[999]'],
                'errors' => [
                    'integer'               => 'LegalMng.val_sort_invalid',
                    'greater_than_equal_to' => 'LegalMng.val_sort_invalid',
                    'less_than_equal_to'    => 'LegalMng.val_sort_invalid',
                ],
            ],
            'is_active' => [
                'label'  => 'LegalMng.field_active',
                'rules'  => ['permit_empty', 'in_list[0,1]'],
                'errors' => [
                    'in_list' => 'LegalMng.val_flag_invalid',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for updating corporate imprint and data controller information.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function imprintRules(): array
    {
        return [
            'companyName' => [
                'label'  => 'LegalMng.field_company_name',
                'rules'  => ['permit_empty', 'max_length[255]'],
                'errors' => [
                    'max_length' => 'LegalMng.val_imprint_max',
                ],
            ],
            'companyAddress' => [
                'label'  => 'LegalMng.field_company_address',
                'rules'  => ['permit_empty', 'max_length[255]'],
                'errors' => [
                    'max_length' => 'LegalMng.val_imprint_max',
                ],
            ],
            'companyEmail' => [
                'label'  => 'LegalMng.field_company_email',
                'rules'  => ['permit_empty', 'max_length[190]', 'valid_email'],
                'errors' => [
                    'max_length'  => 'LegalMng.val_imprint_max',
                    'valid_email' => 'LegalMng.val_email_invalid',
                ],
            ],
            'companyPhone' => [
                'label'  => 'LegalMng.field_company_phone',
                'rules'  => ['permit_empty', 'max_length[64]'],
                'errors' => [
                    'max_length' => 'LegalMng.val_imprint_max',
                ],
            ],
            'companyTaxNo' => [
                'label'  => 'LegalMng.field_company_tax_no',
                'rules'  => ['permit_empty', 'max_length[120]'],
                'errors' => [
                    'max_length' => 'LegalMng.val_imprint_max',
                ],
            ],
            'companyKep' => [
                'label'  => 'LegalMng.field_company_kep',
                'rules'  => ['permit_empty', 'max_length[190]', 'valid_email'],
                'errors' => [
                    'max_length'  => 'LegalMng.val_imprint_max',
                    'valid_email' => 'LegalMng.val_email_invalid',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for reordering a legal page (`reorder`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function reorderRules(): array
    {
        return [
            'direction' => [
                'label'  => 'LegalMng.field_direction',
                'rules'  => ['required', 'in_list[up,down]'],
                'errors' => [
                    'required' => 'LegalMng.val_direction_invalid',
                    'in_list'  => 'LegalMng.val_direction_invalid',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for toggling a legal policy setting (`toggleSetting`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function toggleSettingRules(): array
    {
        return [
            'settingKey' => [
                'label'  => 'LegalMng.field_setting_key',
                'rules'  => ['required', 'in_list[requireRegisterConsent,showCookieBanner,showPanelFooter,showMarketingConsent]'],
                'errors' => [
                    'required' => 'LegalMng.val_setting_invalid',
                    'in_list'  => 'LegalMng.val_setting_invalid',
                ],
            ],
        ];
    }
}
