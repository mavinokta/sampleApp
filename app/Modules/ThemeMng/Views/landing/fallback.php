<?php
/**
 * Neutral Fallback Landing Page View (`landing/fallback.php`)
 *
 * - Called By : `ThemeMng\Controllers\Home::index()` when the configured landing module is not installed
 * - Includes  : `Modules\ThemeMng\Views\layout\logo`
 *
 * @var \CodeIgniter\View\View    $this
 * @var array<string, mixed>|null $publicCtx
 */
$publicCtx    = is_array($publicCtx ?? null) ? $publicCtx : [];
$activeLang   = (string) ($publicCtx['activeLang'] ?? 'tr');
$siteTitle    = (string) ($publicCtx['siteTitle'] ?? lang('App.fallback_brand.title'));
$siteSlogan   = (string) ($publicCtx['siteSlogan'] ?? '');
$siteFooter   = (string) ($publicCtx['siteFooter'] ?? '');
$defTheme     = (string) ($publicCtx['defTheme'] ?? 'light');
$siteColorTheme = (string) ($publicCtx['siteColorTheme'] ?? 'Blue_Theme');
$allowTheme   = (bool) ($publicCtx['allowTheme'] ?? true);
$allowLang    = (bool) ($publicCtx['allowLang'] ?? true);
$suppLangs    = (array) ($publicCtx['suppLangs'] ?? ['tr', 'en']);
$allowReg     = (bool) ($publicCtx['allowReg'] ?? false);
$isLoggedIn   = (bool) ($publicCtx['isLoggedIn'] ?? false);
$viteAssets   = (array) ($publicCtx['viteAssets'] ?? []);
$faviconDataUri = (string) ($publicCtx['faviconDataUri'] ?? '');
$hasViteCss   = ! empty($viteAssets['hasCss']);
?>
<!DOCTYPE html>
<html
    lang="<?= esc($activeLang) ?>"
    data-color-theme="<?= esc($siteColorTheme, 'attr') ?>"
    class="h-full scroll-smooth"
    x-data="{
        allowTheme: <?= $allowTheme ? 'true' : 'false' ?>,
        darkMode: document.documentElement.classList.contains('dark'),
        toggleTheme() {
            if (!this.allowTheme) {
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
    <title><?= esc($siteSlogan !== '' ? "{$siteTitle} — {$siteSlogan}" : $siteTitle) ?></title>
    <script <?= csp_script_nonce() ?>>
        (function() {
            const def = <?= json_encode($defTheme, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const allow = <?= json_encode($allowTheme, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const resolve = (t) => {
                if (t === 'dark') {
                    return true;
                }
                if (t === 'light') {
                    return false;
                }
                return window.matchMedia('(prefers-color-scheme: dark)').matches;
            };
            const saved = localStorage.getItem('theme');
            let isDark = resolve(def);
            if (allow && (saved === 'dark' || saved === 'light')) {
                isDark = saved === 'dark';
            }
            if (isDark) {
                document.documentElement.classList.add('dark');
            } else {
                document.documentElement.classList.remove('dark');
            }
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Outfit:wght@500;600;700;800&display=swap" rel="stylesheet">
    <?php foreach (($viteAssets['css'] ?? []) as $cssFile): ?>
        <link rel="stylesheet" href="<?= esc(base_url("dist/{$cssFile}"), 'attr') ?>">
    <?php endforeach; ?>
    <?php if (! $hasViteCss): ?>
        <?= $this->include('Modules\ThemeMng\Views\layout\tailwind_cdn_fallback', ['debug' => false]) ?>
    <?php endif; ?>
    <script <?= csp_script_nonce() ?> defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js" integrity="sha384-X9kJyAubVxnP0hcA+AMMs21U445qsnqhnUF8EBlEpP3a42Kh/JwWjlv2ZcvGfphb" crossorigin="anonymous"></script>
</head>
<body class="min-h-screen font-sans bg-lightgray dark:bg-dark text-ld antialiased selection:bg-primary selection:text-white flex flex-col justify-between">
    <header class="border-b border-ld bg-white/85 dark:bg-dark/85 backdrop-blur sticky top-0 z-40">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 h-20 flex items-center justify-between gap-4">
            <?= $this->include('Modules\ThemeMng\Views\layout\logo') ?>
            <div class="flex items-center gap-2.5">
                <?php if ($allowLang && count($suppLangs) > 1): ?>
                    <div class="inline-flex items-center rounded-md border border-ld p-0.5 bg-lightgray dark:bg-dark">
                        <?php foreach ($suppLangs as $lCode): ?>
                            <a
                                href="<?= esc(site_url('/switch-language/' . $lCode), 'attr') ?>"
                                class="px-2.5 py-1.5 rounded-sm text-xs font-bold uppercase transition-colors <?= $activeLang === $lCode ? 'bg-primary text-white shadow-sm' : 'text-muted hover:text-ld' ?>"
                            >
                                <?= esc(strtoupper($lCode)) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($allowTheme): ?>
                    <button
                        type="button"
                        @click="toggleTheme()"
                        class="p-2 rounded-md border border-ld bg-white dark:bg-dark text-link dark:text-darklink hover:text-primary transition cursor-pointer"
                        title="<?= esc(lang('App.header.toggle_theme'), 'attr') ?>"
                        aria-label="<?= esc(lang('App.header.toggle_theme'), 'attr') ?>"
                    >
                        <i class="pi text-sm" :class="darkMode ? 'pi-sun text-warning' : 'pi-moon'"></i>
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="max-w-xl mx-auto px-4 py-16 text-center space-y-6">
        <h1 class="text-3xl sm:text-4xl font-extrabold font-outfit text-ld tracking-tight">
            <?= esc($siteTitle) ?>
        </h1>
        <p class="text-sm sm:text-base text-muted leading-relaxed">
            <?= esc(lang('App.fallback_brand.welcome_desc')) ?>
        </p>
        <div class="flex flex-wrap items-center justify-center gap-3 pt-2">
            <?php if ($isLoggedIn): ?>
                <a href="<?= esc(site_url('dashboard'), 'attr') ?>" class="btn px-6 py-3">
                    <i class="pi pi-th-large text-xs"></i>
                    <span><?= esc(lang('App.dashboard')) ?></span>
                </a>
            <?php else: ?>
                <a href="<?= esc(site_url('login'), 'attr') ?>" class="btn px-6 py-3">
                    <i class="pi pi-sign-in text-xs"></i>
                    <span><?= esc(lang('App.nav.login')) ?></span>
                </a>
                <?php if ($allowReg): ?>
                    <a href="<?= esc(site_url('register'), 'attr') ?>" class="btn-outline px-5 py-3">
                        <span><?= esc(lang('App.nav.register')) ?></span>
                    </a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>

    <footer class="py-6 border-t border-ld text-center text-xs text-muted">
        <?= esc($siteFooter) ?>
    </footer>
</body>
</html>
