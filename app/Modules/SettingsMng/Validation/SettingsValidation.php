<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Validation;

/**
 * SettingsValidation Class (Official CI4 Validation & Biblio Gold Standard)
 *
 * Provides input normalization and server-side validation rules for central site settings
 * (`SettingsController::save`, `apiSave`, `setLandingTheme`).
 */
final class SettingsValidation
{
    /**
     * Cleans `"null"` or `"undefined"` string values received via Form or JSON,
     * converts native JSON booleans to `'1'`/`'0'` for CI4 `StrictRules::in_list`,
     * trims scalar strings, and preserves array fields (`supportedLanguages`, `supportedEngines`).
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public static function normalizeInput(array $input): array
    {
        $cleaned   = [];
        $arrayKeys = ['supportedLanguages', 'supportedEngines'];

        foreach ($input as $key => $value) {
            if (is_string($value)) {
                $trimmed       = trim(strip_tags($value));
                $cleaned[$key] = in_array(strtolower($trimmed), ['null', 'undefined'], true) ? '' : $trimmed;
            } elseif (is_bool($value)) {
                $cleaned[$key] = $value ? '1' : '0';
            } elseif (is_array($value)) {
                if (in_array((string) $key, $arrayKeys, true)) {
                    $cleaned[$key] = array_values(array_filter(array_map(
                        static fn ($item) => is_scalar($item) ? trim(strip_tags((string) $item)) : '',
                        $value
                    ), static fn ($v) => $v !== ''));
                } else {
                    $cleaned[$key] = $value === [] ? '' : $value;
                }
            } else {
                $cleaned[$key] = $value;
            }
        }

        return $cleaned;
    }

    /**
     * Returns validation rules for central site settings.
     *
     * @param list<string> $allowedLandingKeys   Valid landing theme keys provided by active modules.
     * @param list<string> $allowedLanguageCodes Active language codes configured in MenuMng.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function rules(array $allowedLandingKeys = ['default', 'login_only'], array $allowedLanguageCodes = ['tr', 'en']): array
    {
        $landingList = implode(',', array_filter(array_map('trim', $allowedLandingKeys))) ?: 'default,login_only';
        $langList    = implode(',', array_unique(array_filter(array_map(
            static fn (string $c): string => strtolower(trim($c)),
            $allowedLanguageCodes
        )))) ?: 'tr,en';

        return [
            'siteTitle' => [
                'label'  => 'Settings.lbl_site_title',
                'rules'  => ['required', 'min_length[2]', 'max_length[120]'],
                'errors' => [
                    'required'   => 'Settings.validation.site_title_required',
                    'min_length' => 'Settings.validation.site_title_min',
                    'max_length' => 'Settings.validation.site_title_max',
                ],
            ],
            'siteSlogan' => [
                'label'  => 'Settings.lbl_site_slogan',
                'rules'  => ['permit_empty', 'max_length[255]'],
                'errors' => [
                    'max_length' => 'Settings.validation.max_length_255',
                ],
            ],
            'siteEmail' => [
                'label'  => 'Settings.lbl_site_email',
                'rules'  => ['permit_empty', 'max_length[150]', 'valid_email'],
                'errors' => [
                    'max_length'  => 'Settings.validation.site_email_max',
                    'valid_email' => 'Settings.validation.site_email_valid',
                ],
            ],
            'sitePhone' => [
                'label'  => 'Settings.lbl_site_phone',
                'rules'  => ['permit_empty', 'max_length[40]', 'regex_match[/^[0-9+\-\s().]{0,40}$/]'],
                'errors' => [
                    'max_length'  => 'Settings.validation.site_phone_max',
                    'regex_match' => 'Settings.validation.site_phone_format',
                ],
            ],
            'siteAddress' => [
                'label'  => 'Settings.lbl_site_address',
                'rules'  => ['permit_empty', 'max_length[255]'],
                'errors' => [
                    'max_length' => 'Settings.validation.max_length_255',
                ],
            ],
            'siteFooter' => [
                'label'  => 'Settings.lbl_site_footer',
                'rules'  => ['permit_empty', 'max_length[255]'],
                'errors' => [
                    'max_length' => 'Settings.validation.max_length_255',
                ],
            ],
            'defaultEngine' => [
                'label'  => 'Settings.engine_title',
                'rules'  => ['permit_empty', 'in_list[html,vue]'],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'supportedEngines' => [
                'label'  => 'Settings.engine_title',
                'rules'  => [
                    'permit_empty',
                    static function (mixed $value, array $data, ?string &$error = null): bool {
                        if (is_array($value)) {
                            return true;
                        }
                        $error = lang('Settings.validation.invalid_choice');

                        return false;
                    },
                ],
            ],
            'supportedEngines.*' => [
                'label'  => 'Settings.engine_title',
                'rules'  => ['permit_empty', 'in_list[html,vue]'],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'defaultLanguage' => [
                'label'  => 'Settings.lang_title',
                'rules'  => ['permit_empty', "in_list[{$langList}]"],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'supportedLanguages' => [
                'label'  => 'Settings.lang_title',
                'rules'  => [
                    'permit_empty',
                    static function (mixed $value, array $data, ?string &$error = null): bool {
                        if (is_array($value)) {
                            return true;
                        }
                        $error = lang('Settings.validation.invalid_choice');

                        return false;
                    },
                ],
            ],
            'supportedLanguages.*' => [
                'label'  => 'Settings.lang_title',
                'rules'  => ['permit_empty', "in_list[{$langList}]"],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'defaultTheme' => [
                'label'  => 'Settings.theme_title',
                'rules'  => ['permit_empty', 'in_list[light,dark,system]'],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'defaultColorTheme' => [
                'label'  => 'Settings.color_theme_title',
                'rules'  => ['permit_empty', 'in_list[Blue_Theme,Aqua_Theme,Purple_Theme,Green_Theme,Cyan_Theme,Orange_Theme]'],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'defaultLandingTheme' => [
                'label'  => 'Settings.landing_title',
                'rules'  => ['permit_empty', "in_list[{$landingList}]"],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'allowEngineSwitch' => [
                'label'  => 'Settings.engine_title',
                'rules'  => ['permit_empty', 'in_list[0,1,true,false,on]'],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'allowLanguageSwitch' => [
                'label'  => 'Settings.lang_title',
                'rules'  => ['permit_empty', 'in_list[0,1,true,false,on]'],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'allowThemeSwitch' => [
                'label'  => 'Settings.theme_title',
                'rules'  => ['permit_empty', 'in_list[0,1,true,false,on]'],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'allowRegistration' => [
                'label'  => 'Settings.reg_title',
                'rules'  => ['permit_empty', 'in_list[0,1,true,false,on]'],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'requireEmailActivation' => [
                'label'  => 'Settings.email_act_title',
                'rules'  => ['permit_empty', 'in_list[0,1,true,false,on]'],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'allowGoogleLogin' => [
                'label'  => 'Settings.google_login_title',
                'rules'  => ['permit_empty', 'in_list[0,1,true,false,on]'],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'force2FA' => [
                'label'  => 'Settings.twofa_title',
                'rules'  => ['permit_empty', 'in_list[0,1,true,false,on]'],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
            'maintenanceMode' => [
                'label'  => 'Settings.maint_title',
                'rules'  => ['permit_empty', 'in_list[0,1,true,false,on]'],
                'errors' => [
                    'in_list' => 'Settings.validation.invalid_choice',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for instantly updating the active landing page theme (`setLandingTheme`).
     *
     * @param list<string> $allowedLandingKeys Valid landing theme keys provided by active modules.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function landingThemeRules(array $allowedLandingKeys = ['default', 'login_only']): array
    {
        $landingList = implode(',', array_filter(array_map('trim', $allowedLandingKeys))) ?: 'default,login_only';

        return [
            'theme' => [
                'label'  => 'Settings.landing_title',
                'rules'  => ['required', "in_list[{$landingList}]"],
                'errors' => [
                    'required' => 'Settings.invalid_landing',
                    'in_list'  => 'Settings.invalid_landing',
                ],
            ],
        ];
    }

    /**
     * Returns strict bounded validation rules for operational Security Shield policy parameters.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function securityPolicyRules(): array
    {
        $numErrors = [
            'required'              => 'Settings.validation.sec_required',
            'is_natural_no_zero'    => 'Settings.validation.sec_range',
            'greater_than_equal_to' => 'Settings.validation.sec_range',
            'less_than_equal_to'    => 'Settings.validation.sec_range',
        ];

        return [
            'autoBanMinutes' => [
                'label'  => 'Settings.sec_policy.auto_ban_minutes',
                'rules'  => ['required', 'is_natural_no_zero', 'greater_than_equal_to[1]', 'less_than_equal_to[1440]'],
                'errors' => $numErrors,
            ],
            'globalGetLimitPerMinute' => [
                'label'  => 'Settings.sec_policy.global_get_limit',
                'rules'  => ['required', 'is_natural_no_zero', 'greater_than_equal_to[60]', 'less_than_equal_to[1000]'],
                'errors' => $numErrors,
            ],
            'strikeHoneypot' => [
                'label'  => 'Settings.sec_policy.strike_honeypot',
                'rules'  => ['required', 'is_natural_no_zero', 'greater_than_equal_to[1]', 'less_than_equal_to[10]'],
                'errors' => $numErrors,
            ],
            'strikeHostScope' => [
                'label'  => 'Settings.sec_policy.strike_host_scope',
                'rules'  => ['required', 'is_natural_no_zero', 'greater_than_equal_to[3]', 'less_than_equal_to[50]'],
                'errors' => $numErrors,
            ],
            'strikeHttp403' => [
                'label'  => 'Settings.sec_policy.strike_403',
                'rules'  => ['required', 'is_natural_no_zero', 'greater_than_equal_to[5]', 'less_than_equal_to[50]'],
                'errors' => $numErrors,
            ],
            'strikeHttp404' => [
                'label'  => 'Settings.sec_policy.strike_404',
                'rules'  => ['required', 'is_natural_no_zero', 'greater_than_equal_to[10]', 'less_than_equal_to[100]'],
                'errors' => $numErrors,
            ],
            'sudoTtlMinutes' => [
                'label'  => 'Settings.sec_policy.sudo_ttl_minutes',
                'rules'  => ['required', 'is_natural_no_zero', 'greater_than_equal_to[5]', 'less_than_equal_to[60]'],
                'errors' => $numErrors,
            ],
            'auditRetentionDays' => [
                'label'  => 'Settings.sec_policy.audit_retention_days',
                'rules'  => ['required', 'is_natural_no_zero', 'greater_than_equal_to[30]', 'less_than_equal_to[3650]'],
                'errors' => $numErrors,
            ],
            'cspMode' => [
                'label'  => 'Settings.sec_policy.csp_mode',
                'rules'  => ['required', 'in_list[enforce,report_only]'],
                'errors' => [
                    'required' => 'Settings.validation.sec_required',
                    'in_list'  => 'Settings.validation.invalid_choice',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for saving Telegram alert settings (`POST /settings/telegram/save`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function telegramConfigRules(): array
    {
        return [
            'chat_id' => [
                'label'  => 'Settings.telegram.field_chat_id',
                'rules'  => ['permit_empty', 'max_length[64]', 'regex_match[/^-?\d{5,20}$/]'],
                'errors' => [
                    'regex_match' => 'Settings.telegram.val_chat_id_invalid',
                ],
            ],
            'cooldown_minutes' => [
                'label'  => 'Settings.telegram.field_cooldown',
                'rules'  => ['required', 'is_natural_no_zero', 'greater_than_equal_to[1]', 'less_than_equal_to[1440]'],
                'errors' => [
                    'required'              => 'Settings.telegram.val_cooldown_invalid',
                    'is_natural_no_zero'    => 'Settings.telegram.val_cooldown_invalid',
                    'greater_than_equal_to' => 'Settings.telegram.val_cooldown_invalid',
                    'less_than_equal_to'    => 'Settings.telegram.val_cooldown_invalid',
                ],
            ],
            'failed_login_threshold' => [
                'label'  => 'Settings.telegram.field_fail_threshold',
                'rules'  => ['required', 'is_natural_no_zero', 'greater_than_equal_to[1]', 'less_than_equal_to[50]'],
                'errors' => [
                    'required'              => 'Settings.telegram.val_threshold_invalid',
                    'is_natural_no_zero'    => 'Settings.telegram.val_threshold_invalid',
                    'greater_than_equal_to' => 'Settings.telegram.val_threshold_invalid',
                    'less_than_equal_to'    => 'Settings.telegram.val_threshold_invalid',
                ],
            ],
            'login_mode' => [
                'label'  => 'Settings.telegram.field_login_mode',
                'rules'  => ['required', 'in_list[off,admin_only,all]'],
                'errors' => [
                    'required' => 'Settings.telegram.val_login_mode_invalid',
                    'in_list'  => 'Settings.telegram.val_login_mode_invalid',
                ],
            ],
            'imap_interval_minutes' => [
                'label'  => 'Settings.telegram.field_imap_interval',
                'rules'  => ['required', 'in_list[15,30,60,120]'],
                'errors' => [
                    'required' => 'Settings.telegram.val_imap_interval_invalid',
                    'in_list'  => 'Settings.telegram.val_imap_interval_invalid',
                ],
            ],
        ];
    }

    /**
     * Returns validation rules for sending a live test Telegram message (`POST /settings/telegram/test`).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function telegramTestRules(): array
    {
        return [
            'chat_id' => [
                'label'  => 'Settings.telegram.field_chat_id',
                'rules'  => ['permit_empty', 'max_length[64]', 'regex_match[/^-?\d{5,20}$/]'],
                'errors' => [
                    'regex_match' => 'Settings.telegram.val_chat_id_invalid',
                ],
            ],
        ];
    }
}
