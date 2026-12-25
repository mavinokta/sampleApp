<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Config;

use Modules\SettingsMng\Filters\CoreRuntimeFilter;
use Modules\SettingsMng\Filters\CspFilter;
use Modules\SettingsMng\Filters\CsrfProtectionFilter;
use Modules\SettingsMng\Filters\HostScopeFilter;
use Modules\SettingsMng\Filters\IpGuardFilter;
use Modules\SettingsMng\Filters\MaintenanceFilter;
use Modules\SettingsMng\Filters\SudoFilter;
use Modules\SettingsMng\Filters\ThrottleFilter;
use Modules\SettingsMng\Handlers\CachedDatabaseHandler;
use Modules\SettingsMng\Libraries\HostRegistrarCacheLibrary;

/**
 * CodeIgniter 4 Official Config Registrar for the SettingsMng Module.
 *
 * Automatically registers `Config\App` (`allowedHostnames`, `indexPage`, `supportedLocales`, `proxyIPs`),
 * `Config\Security` (`csrfProtection`, `regenerate`), `Config\Session`, `Config\AuthToken`,
 * `Config\Exceptions`, `Config\AuthGroups` (`settings.*`), and global filters into `Config\Filters`.
 */
final class Registrar
{
    /**
     * Registers baseline URL/locale defaults (`indexPage`, `supportedLocales`), native CI4 CSP
     * (`CSPEnabled = true`), dynamic allowed hostnames (local loopback in non-production,
     * `.env` `app.allowedHostnames.*`, and saved Host Profiles cache), and trusted reverse proxies
     * (`proxyIPs` from `.env` `TRUSTED_PROXY_IPS` / `TRUSTED_PROXY_HEADER`) into `Config\App` without
     * altering stock `app/Config/App.php`.
     *
     * @return array{allowedHostnames: list<string>, indexPage: string, supportedLocales: list<string>, CSPEnabled: bool, proxyIPs: array<string, string>}
     */
    public static function App(): array
    {
        $dynamicHosts = HostRegistrarCacheLibrary::collectRegistrarAllowedHostnames();
        $localHosts   = (! defined('ENVIRONMENT') || ENVIRONMENT !== 'production')
            ? ['localhost', '127.0.0.1']
            : [];
        $allowedHosts = array_values(array_unique(array_merge($localHosts, $dynamicHosts)));

        $overrides = [
            'allowedHostnames' => $allowedHosts,
            'indexPage'        => '',
            'supportedLocales' => ['tr', 'de'],
            'CSPEnabled'       => true,
            'proxyIPs'         => HostRegistrarCacheLibrary::resolveTrustedProxyIps(
                (string) env('TRUSTED_PROXY_IPS', ''),
                (string) env('TRUSTED_PROXY_HEADER', 'X-Forwarded-For')
            ),
        ];

        if (defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
            $overrides['forceGlobalSecureRequests'] = true;
        }

        return $overrides;
    }

    /**
     * Enforces `Secure` cookies by default in `production` without modifying locked `app/Config/Cookie.php`.
     * `.env` (`cookie.secure`) always overrides Registrar values via `BaseConfig::__construct()`.
     *
     * @return array<string, bool>
     */
    public static function Cookie(): array
    {
        if (defined('ENVIRONMENT') && ENVIRONMENT === 'production') {
            return [
                'secure' => true,
            ];
        }

        return [];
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
            'styleSrcAttr'   => 'unsafe-inline',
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
     * Enforces session-backed CSRF protection (`Synchronizer Token Pattern`), BREACH-mitigating token
     * randomization (`tokenRandomize`), and multi-tab safe token persistence (`regenerate = false`)
     * into `Config\Security` without altering stock `app/Config/Security.php`.
     *
     * @return array{csrfProtection: string, tokenRandomize: bool, regenerate: bool}
     */
    public static function Security(): array
    {
        return [
            'csrfProtection' => 'session',
            'tokenRandomize' => true,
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
                'settings.access' => 'Settings.registrar.settings_access',
                'settings.view'   => 'Settings.registrar.settings_view',
                'settings.action' => 'Settings.registrar.settings_action',
            ],
            'matrix' => [
                'superadmin' => ['settings.*'],
                'admin'      => ['settings.*'],
            ],
        ];
    }

    /**
     * Registers SettingsMng filters (`ip_guard`, `core_runtime`, `csp_guard`, `maintenance`, `throttle`, `host_scope`, `sudo`) into `Config\Filters`.
     *
     * Places `ip_guard` ahead of `core_runtime` and `csp_guard` in `$required['before']` (`ban -> rate-limit -> locale`)
     * so banned or flooding traffic is rejected before hitting runtime locale/settings or bootstrap snapshot checks.
     * Places `secureheaders`, `csp_guard`, and `ip_guard` in `$required['after']` so OWASP/CSP headers and 404 strikes
     * apply to every Response including filter short-circuits (`401`/`403`/`429`/`503`) and 404 pages rendered through
     * `ThemeMng`'s official `Config\Routing::$override404` handler.
     *
     * @return array{aliases: array<string, class-string>, required: array{before: list<string>, after: list<string>}, globals: array{before: list<string>, after: list<string>}, methods: array<string, list<string>>}
     */
    public static function Filters(): array
    {
        return [
            'aliases' => [
                'csrf'         => CsrfProtectionFilter::class,
                'core_runtime' => CoreRuntimeFilter::class,
                'ip_guard'     => IpGuardFilter::class,
                'csp_guard'    => CspFilter::class,
                'maintenance'  => MaintenanceFilter::class,
                'throttle'     => ThrottleFilter::class,
                'host_scope'   => HostScopeFilter::class,
                'sudo'         => SudoFilter::class,
            ],
            'required' => [
                'before' => [
                    'forcehttps',
                    'pagecache',
                    'ip_guard',
                    'core_runtime',
                    'csp_guard',
                ],
                'after' => [
                    'secureheaders',
                    'csp_guard',
                    'ip_guard',
                    'pagecache',
                    'performance',
                    'toolbar',
                ],
            ],
            'globals' => [
                'before' => [
                    'invalidchars',
                    'host_scope',
                    'maintenance',
                ],
                'after' => [],
            ],
            'methods' => [
                'POST' => ['throttle'],
            ],
        ];
    }

    /**
     * Customizes CodeIgniter's built-in Honeypot bot trap without inline `style` attributes.
     *
     * @return array{label: string, name: string, template: string, container: string}
     */
    public static function Honeypot(): array
    {
        return [
            'label'     => 'Website',
            'name'      => 'hp_website_url',
            'template'  => '<label for="hp_website_url">{label}</label><input type="text" id="hp_website_url" name="{name}" value="" tabindex="-1" autocomplete="off">',
            'container' => '<div class="hidden" aria-hidden="true">{template}</div>',
        ];
    }

    /**
     * Enables immediate old-session cleanup on ID regeneration (`regenerateDestroy`) without altering
     * locked `app/Config/Session.php` (stock `expiration` already defaults to 7200 seconds; `.env` values win).
     *
     * @return array{regenerateDestroy: bool}
     */
    public static function Session(): array
    {
        return [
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

    /**
     * Registers the cache-backed `CachedDatabaseHandler` for `CodeIgniter\Settings\Config\Settings`
     * without modifying locked `app/Config/*` files while preserving `.env` override priority (`DEBT-10`).
     *
     * @return array{database: array{class: class-string<CachedDatabaseHandler>, cacheTTL: int}}
     */
    public static function Settings(): array
    {
        return [
            'database' => [
                'class'    => CachedDatabaseHandler::class,
                'cacheTTL' => CachedDatabaseHandler::DEFAULT_CACHE_TTL,
            ],
        ];
    }
}
