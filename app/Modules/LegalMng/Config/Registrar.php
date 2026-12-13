<?php

declare(strict_types=1);

namespace Modules\LegalMng\Config;

use CodeIgniter\Filters\CSRF;
use Modules\LegalMng\Filters\LegalConsentFilter;

/**
 * CodeIgniter 4 Official Config Registrar for the LegalMng Module.
 *
 * Automatically integrates `legalmng.*` permissions and role matrix definitions
 * into `Config\AuthGroups` via the official CI4 Registrar mechanism (`general/configuration.html#registrars`).
 */
final class Registrar
{
    /**
     * Registers LegalMng permissions and default role matrix into `Config\AuthGroups`.
     *
     * @return array{permissions: array<string, string>, matrix: array<string, list<string>>}
     */
    public static function AuthGroups(): array
    {
        return [
            'permissions' => [
                'legalmng.access' => lang('LegalMng.registrar.legalmng_access'),
                'legalmng.view'   => lang('LegalMng.registrar.legalmng_view'),
                'legalmng.action' => lang('LegalMng.registrar.legalmng_action'),
            ],
            'matrix' => [
                'superadmin' => ['legalmng.*'],
                'admin'      => ['legalmng.*'],
                'developer'  => ['legalmng.*'],
            ],
        ];
    }

    /**
     * Registers LegalMng filters and route assignments into `Config\Filters`.
     *
     * Uses CI4's official multi-class filter alias (`legal_register_guard`) so `CSRF` runs
     * strictly once before `LegalConsentFilter` on `register` and `register/*` without
     * colliding with `UserMng\Config\Registrar::Filters()` (`filters['csrf']`).
     *
     * @return array{aliases: array<string, class-string|list<class-string>>, filters: array{legal_register_guard: array{before: list<string>}}}
     */
    public static function Filters(): array
    {
        return [
            'aliases' => [
                'legal_consent'        => LegalConsentFilter::class,
                'legal_register_guard' => [
                    CSRF::class,
                    LegalConsentFilter::class,
                ],
            ],
            'filters' => [
                'legal_register_guard' => [
                    'before' => [
                        'register',
                        'register/*',
                    ],
                ],
            ],
        ];
    }
}
