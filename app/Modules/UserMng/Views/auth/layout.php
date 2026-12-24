<?php
/**
 * UserMng Authentication Layout (`auth/layout.php`)
 *
 * - Called By : Shield authentication views (`login`, `register`, `magic_link_form`, `magic_link_message`)
 *
 * @var \CodeIgniter\View\View $this
 */
$publicCtx            = \Modules\ThemeMng\Libraries\LayoutViewData::resolvePublicContext();
$currentLang          = (string) ($publicCtx['currentLang'] ?? ($publicCtx['activeLang'] ?? 'tr'));
$authSiteTitle        = (string) ($publicCtx['authSiteTitle'] ?? ($publicCtx['siteTitle'] ?? lang('App.fallback_brand.title')));
$authSiteFooter       = (string) ($publicCtx['authSiteFooter'] ?? ($publicCtx['siteFooter'] ?? ''));
$authFooterHtml       = (string) ($publicCtx['authFooterHtml'] ?? '');
$authDefaultTheme     = (string) ($publicCtx['authDefaultTheme'] ?? 'light');
$siteColorTheme       = (string) ($publicCtx['siteColorTheme'] ?? 'Blue_Theme');
$authAllowThemeSwitch = (bool) ($publicCtx['authAllowThemeSwitch'] ?? true);
$authAllowLangSwitch  = (bool) ($publicCtx['authAllowLangSwitch'] ?? true);
$authSupportedLangs   = (array) ($publicCtx['authSupportedLangs'] ?? ['tr', 'en']);
$viteAssets           = (array) ($publicCtx['viteAssets'] ?? []);
$faviconDataUri       = (string) ($publicCtx['faviconDataUri'] ?? '');
$hasViteCss           = ! empty($viteAssets['hasCss']);
$pageTitle            = trim((string) $this->renderSection('title'));
$fullTitle            = $pageTitle !== '' ? $pageTitle . ' - ' . $authSiteTitle : $authSiteTitle;
?>
<!DOCTYPE html>
<html
    lang="<?= esc($currentLang, 'attr') ?>"
    data-color-theme="<?= esc($siteColorTheme, 'attr') ?>"
    class="h-full"
    x-data="{
        darkMode: document.documentElement.classList.contains('dark'),
        allowThemeSwitch: <?= json_encode($authAllowThemeSwitch, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        toggleTheme() {
            if (!this.allowThemeSwitch) {
                return;
            }
            this.darkMode = !this.darkMode;
            document.documentElement.classList.toggle('dark', this.darkMode);
            localStorage.setItem('theme', this.darkMode ? 'dark' : 'light');
        }
    }"
    :class="{ 'dark': darkMode }"
>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if ($faviconDataUri !== ''): ?>
        <link rel="icon" type="image/svg+xml" href="<?= esc($faviconDataUri, 'attr') ?>">
    <?php endif; ?>
    <title><?= esc($fullTitle) ?></title>
    <script <?= csp_script_nonce() ?>>
        (function() {
            const def = <?= json_encode($authDefaultTheme, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const allow = <?= json_encode($authAllowThemeSwitch, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const resolve = (themeMode) => {
                if (themeMode === 'dark') {
                    return true;
                }
                if (themeMode === 'light') {
                    return false;
                }
                return window.matchMedia('(prefers-color-scheme: dark)').matches;
            };
            const saved = localStorage.getItem('theme');
            let isDark = resolve(def);
            if (allow && (saved === 'dark' || saved === 'light')) {
                isDark = (saved === 'dark');
            }
            if (isDark) {
                document.documentElement.classList.add('dark');
            } else {
                document.documentElement.classList.remove('dark');
            }
        })();
    </script>

    <!-- Google Fonts: DM Sans, Outfit & Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,100..1000;1,9..40,100..1000&family=Inter:wght@300;400;500;600;700&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Compiled Vite Production CSS -->
    <?php foreach (($viteAssets['css'] ?? []) as $cssFile): ?>
        <link rel="stylesheet" href="<?= esc(base_url("dist/{$cssFile}"), 'attr') ?>">
    <?php endforeach; ?>

    <?php if (! $hasViteCss): ?>
        <?= $this->include('Modules\ThemeMng\Views\layout\tailwind_cdn_fallback', ['debug' => false]) ?>
    <?php endif; ?>

    <!-- Alpine.js -->
    <script <?= csp_script_nonce() ?> defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js" integrity="sha384-X9kJyAubVxnP0hcA+AMMs21U445qsnqhnUF8EBlEpP3a42Kh/JwWjlv2ZcvGfphb" crossorigin="anonymous"></script>
</head>

<body class="h-full font-sans bg-lightgray dark:bg-dark text-ld antialiased selection:bg-primary selection:text-white transition-colors duration-200 select-text">
    <!-- Dark Mode & Brand Corner Toggle -->
    <div class="fixed top-4 right-4 z-50 flex items-center space-x-2">
        <!-- Language Switcher -->
        <?php if ($authAllowLangSwitch && count($authSupportedLangs) > 1): ?>
            <div class="inline-flex items-center rounded-md border border-ld p-0.5 bg-white/90 dark:bg-dark/90 backdrop-blur shadow-xs">
                <?php foreach ($authSupportedLangs as $lCode): ?>
                    <?php
                    $langLabel = strtoupper((string) $lCode);
                    if ($lCode === 'en') {
                        $langTitle = lang('UserMng.auth_page.switch_to_en');
                    } elseif ($lCode === 'tr') {
                        $langTitle = lang('UserMng.auth_page.switch_to_tr');
                    } elseif ($lCode === 'de') {
                        $langTitle = 'Deutsch';
                    } else {
                        $langTitle = $langLabel;
                    }
                    ?>
                    <form method="post" action="<?= esc(site_url('/switch-language/' . $lCode), 'attr') ?>" class="inline">
                        <?= csrf_field() ?>
                        <button
                            type="submit"
                            class="px-2.5 py-1.5 rounded text-xs font-bold uppercase transition-colors cursor-pointer <?= $currentLang === $lCode ? 'bg-primary text-white shadow-xs' : 'text-muted hover:text-ld' ?>"
                            title="<?= esc($langTitle, 'attr') ?>"
                            aria-label="<?= esc($langTitle, 'attr') ?>"
                        >
                            <?= esc($langLabel) ?>
                        </button>
                    </form>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Dark / Light Mode Toggle -->
        <?php if ($authAllowThemeSwitch): ?>
            <button
                type="button"
                @click="toggleTheme()"
                class="p-2 rounded-md bg-white/90 dark:bg-dark/90 backdrop-blur border border-ld shadow-xs text-muted hover:text-primary transition-colors focus:outline-hidden cursor-pointer"
                title="<?= esc(lang('App.header.toggle_theme'), 'attr') ?>"
                aria-label="<?= esc(lang('App.header.toggle_theme'), 'attr') ?>"
            >
                <i class="pi pi-sun text-sm" x-show="darkMode" x-cloak></i>
                <i class="pi pi-moon text-sm" x-show="!darkMode"></i>
            </button>
        <?php endif; ?>
    </div>

    <!-- Main Auth Container -->
    <main class="min-h-screen flex flex-col justify-center items-center py-12 px-4 sm:px-6 lg:px-8 relative overflow-hidden">
        <!-- Background Ambient Glow -->
        <div class="absolute -top-40 -left-40 w-96 h-96 bg-primary/10 dark:bg-primary/20 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -bottom-40 -right-40 w-96 h-96 bg-secondary/10 dark:bg-secondary/20 rounded-full blur-3xl pointer-events-none"></div>

        <?= $this->renderSection('main') ?>

        <!-- Footer -->
        <div class="mt-8 text-center text-xs text-muted">
            <span><?= esc($authSiteFooter) ?></span>
            <?= $authFooterHtml ?>
        </div>
    </main>
</body>
</html>
