<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Config;

use Modules\SettingsMng\Filters\CoreRuntimeFilter;
use Modules\SettingsMng\Filters\CspFilter;
use Modules\SettingsMng\Filters\HostScopeFilter;
use Modules\SettingsMng\Filters\IpGuardFilter;
use Modules\SettingsMng\Filters\MaintenanceFilter;
use Modules\SettingsMng\Filters\ThrottleFilter;
use Modules\SettingsMng\Libraries\HostRegistrarCacheLibrary;

/**
 * CodeIgniter 4 Official Config Registrar for the SettingsMng Module.
 *
 * Automatically registers `Config\App` (`allowedHostnames`, `indexPage`, `supportedLocales`),
 * `Config\Security` (`csrfProtection`, `regenerate`), `Config\Session`, `Config\AuthToken`,
 * `Config\Exceptions`, `Config\AuthGroups` (`settings.*`), and global filters into `Config\Filters`.
 */
final class Registrar
{
    /**
     * Registers baseline URL/locale defaults (`indexPage`, `supportedLocales`), native CI4 CSP
     * (`CSPEnabled = true`), and dynamic allowed hostnames (`localhost`, `127.0.0.1`, `.env`
     * `app.allowedHostnames.*`, and saved Host Profiles cache) into `Config\App` without altering
     * stock `app/Config/App.php`.
     *
     * @return array{allowedHostnames: list<string>, indexPage: string, supportedLocales: list<string>, CSPEnabled: bool}
     */
    public static function App(): array
    {
        $dynamicHosts = HostRegistrarCacheLibrary::collectRegistrarAllowedHostnames();
        $allowedHosts = array_values(array_unique(array_merge(['localhost', '127.0.0.1'], $dynamicHosts)));

        return [
            'allowedHostnames' => $allowedHosts,
            'indexPage'        => '',
            'supportedLocales' => ['tr', 'de'],
            'CSPEnabled'       => true,
        ];
    }

    /**
     * Registers strict native CodeIgniter 4 Content Security Policy defaults (`default-src 'none'`,
     * per-request `csp_script_nonce()`, zero `'unsafe-inline'` in `script-src`) into
     * `Config\ContentSecurityPolicy` without altering stock `app/Config/ContentSecurityPolicy.php`.
     *
     * @return array<string, mixed>
     */
    public static function ContentSecurityPolicy(): array
    {
        return [
            'reportOnly'     => false,
            'reportURI'      => '/csp-report',
            'autoNonce'      => false,
            'defaultSrc'     => 'none',
            'baseURI'        => 'self',
            'objectSrc'      => 'none',
            'frameAncestors' => 'none',
            'formAction'     => ['self', 'https://accounts.google.com'],
            'scriptSrc'      => ['self', 'unsafe-eval', 'wasm-unsafe-eval', 'https://cdn.jsdelivr.net'],
            'scriptSrcElem'  => [],
            'scriptSrcAttr'  => [],
            'styleSrc'       => ['self', 'unsafe-inline', 'https://fonts.googleapis.com', 'https://cdn.jsdelivr.net'],
            'styleSrcElem'   => [],
            'styleSrcAttr'   => [],
            'fontSrc'        => ['self', 'data:', 'https://fonts.gstatic.com', 'https://cdn.jsdelivr.net'],
            'imageSrc'       => ['self', 'data:', 'blob:', 'https://*.googleusercontent.com'],
            'mediaSrc'       => ['self', 'blob:', 'data:'],
            'workerSrc'      => ['self', 'blob:'],
            'childSrc'       => ['self', 'blob:'],
            'manifestSrc'    => 'self',
            'connectSrc'     => ['self', 'https://cdn.jsdelivr.net', 'https://storage.googleapis.com'],
        ];
    }

    /**
     * Enforces session-backed CSRF protection (`Synchronizer Token Pattern`) and multi-tab safe token persistence
     * into `Config\Security` without altering stock `app/Config/Security.php`.
     *
     * @return array{csrfProtection: string, regenerate: bool}
     */
    public static function Security(): array
    {
        return [
            'csrfProtection' => 'session',
            'regenerate'     => false,
        ];
    }
    /**
     * Registers SettingsMng permissions and default role matrix into `Config\AuthGroups`.
     *
     * @return array{permissions: array<string, string>, matrix: array<string, list<string>>}
     */
    public static function AuthGroups(): array
    {
        return [
            'permissions' => [
                'settings.access' => lang('Settings.registrar.settings_access'),
                'settings.view'   => lang('Settings.registrar.settings_view'),
                'settings.action' => lang('Settings.registrar.settings_action'),
            ],
            'matrix' => [
                'superadmin' => ['settings.*'],
                'admin'      => ['settings.*'],
            ],
        ];
    }

    /**
     * Registers SettingsMng filters (`maintenance`, `throttle`, `invalidchars`, `secureheaders`) into `Config\Filters`.
     *
     * Automatically applies:
     * - `invalidchars` (UTF-8 & control character validation) before every request,
     * - `secureheaders` (OWASP HTTP security headers) after every request,
     * - `throttle` (Token-bucket rate limiting) to all HTTP `POST` requests.
     *
     * @return array{aliases: array<string, class-string>, globals: array{before: list<string>, after: list<string>}, methods: array<string, list<string>>, filters: array<string, array{before: list<string>}>}
     */
    public static function Filters(): array
    {
        return [
            'aliases' => [
                'core_runtime' => CoreRuntimeFilter::class,
                'ip_guard'     => IpGuardFilter::class,
                'csp_guard'    => CspFilter::class,
                'maintenance'  => MaintenanceFilter::class,
                'throttle'     => ThrottleFilter::class,
                'host_scope'   => HostScopeFilter::class,
            ],
            'globals' => [
                'before' => [
                    'core_runtime',
                    'ip_guard',
                    'csp_guard',
                    'invalidchars',
                    'host_scope',
                    'maintenance',
                ],
                'after' => [
                    'secureheaders',
                    'csp_guard',
                    'ip_guard',
                ],
            ],
            'methods' => [
                'POST' => ['throttle'],
            ],
        ];
    }

    /**
     * Customizes CodeIgniter's built-in Honeypot bot trap without inline `style` attributes.
     *
     * @return array{hidden: bool, label: string, name: string, template: string, container: string}
     */
    public static function Honeypot(): array
    {
        return [
            'hidden'    => true,
            'label'     => 'Website',
            'name'      => 'hp_website_url',
            'template'  => '<label for="hp_website_url">{label}</label><input type="text" id="hp_website_url" name="{name}" value="" tabindex="-1" autocomplete="off">',
            'container' => '<div class="hidden" aria-hidden="true">{template}</div>',
        ];
    }

    /**
     * Narrows default Session lifetime from 72 hours to 2 hours and enables
     * immediate old-session cleanup on ID regeneration without altering locked `app/Config/Session.php`.
     *
     * @return array{expiration: int, regenerateDestroy: bool}
     */
    public static function Session(): array
    {
        return [
            'expiration'        => 7200,
            'regenerateDestroy' => true,
        ];
    }

    /**
     * Narrows Shield's inactive Personal Access Token (PAT) lifetime from 1 year to 30 days.
     *
     * @return array{unusedTokenLifetime: int}
     */
    public static function AuthToken(): array
    {
        return [
            'unusedTokenLifetime' => 30 * DAY,
        ];
    }

    /**
     * Registers sensitive argument/key paths redacted from debug exception stack traces
     * into `Config\Exceptions::$sensitiveDataInTrace` (`general/errors.html`).
     *
     * @return array{sensitiveDataInTrace: list<string>}
     */
    public static function Exceptions(): array
    {
        return [
            'sensitiveDataInTrace' => [
                'password',
                'password_confirm',
                'current_password',
                'new_password',
                'secret',
                'secret2',
                'token',
                'access_token',
                'authorization',
                'csrf_test_name',
                'SMTPPass',
                'GOOGLE_CLIENT_SECRET',
                'TELEGRAM_BOT_TOKEN',
                'SUPPORT_IMAP_PASS',
            ],
        ];
    }
}
