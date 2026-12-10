<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Default Site & Platform Settings Configuration.
 *
 * Provides fallback default values read by `codeigniter4/settings` (`setting('Site.*')`)
 * before database overrides are stored via `/settings`.
 */
class Site extends BaseConfig
{
    /**
     * Default platform title.
     *
     * @var string
     */
    public string $siteTitle = 'Farma-Web';

    /**
     * Default platform slogan.
     *
     * @var string
     */
    public string $siteSlogan = 'Yeni Nesil Eczane Yönetim ve İlaç Takas Platformu';

    /**
     * Default platform contact email address.
     *
     * @var string
     */
    public string $siteEmail = 'destek@farma-web.test';

    /**
     * Default platform contact phone number.
     *
     * @var string
     */
    public string $sitePhone = '0850 123 45 67';

    /**
     * Default platform street address.
     *
     * @var string
     */
    public string $siteAddress = 'Eczacılar Odası Yanı, İstanbul';

    /**
     * Default platform footer copyright notice.
     *
     * @var string
     */
    public string $siteFooter = '© 2026 Farma-Web Platformu. Tüm hakları saklıdır.';

    /**
     * Default frontend rendering engine (`html` or `vue`).
     *
     * @var string
     */
    public string $defaultEngine = 'html';

    /**
     * Default UI locale (`tr` or `en`).
     *
     * @var string
     */
    public string $defaultLanguage = 'tr';

    /**
     * Default appearance mode (`light` or `dark`).
     *
     * @var string
     */
    public string $defaultTheme = 'light';

    /**
     * Default TailwindAdmin color palette (`data-color-theme`).
     *
     * @var string
     */
    public string $defaultColorTheme = 'Blue_Theme';

    /**
     * Default public landing page theme key.
     *
     * @var string
     */
    public string $defaultLandingTheme = 'farma';

    /**
     * Whether users may switch between HTML and Vue 3 engines.
     *
     * @var bool
     */
    public bool $allowEngineSwitch = true;

    /**
     * Whether users may switch the UI language.
     *
     * @var bool
     */
    public bool $allowLanguageSwitch = true;

    /**
     * Whether users may switch between Light and Dark themes.
     *
     * @var bool
     */
    public bool $allowThemeSwitch = true;

    /**
     * Enabled UI language codes.
     *
     * @var list<string>
     */
    public array $supportedLanguages = ['tr', 'en'];

    /**
     * Enabled frontend rendering engines.
     *
     * @var list<string>
     */
    public array $supportedEngines = ['html', 'vue'];

    /**
     * Whether public self-registration is enabled.
     *
     * @var bool
     */
    public bool $allowRegistration = true;

    /**
     * Whether Email 2FA is mandatory for all users on login.
     *
     * @var bool
     */
    public bool $force2FA = false;

    /**
     * Whether global maintenance mode is active.
     *
     * @var bool
     */
    public bool $maintenanceMode = false;
}
