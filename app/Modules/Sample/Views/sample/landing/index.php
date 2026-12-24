<?php
/**
 * Sample Landing Page View (`sample/landing/index.php`)
 *
 * - Called By : `ThemeMng\Controllers\Home::index()` when `Site.landingTheme` is set to `'sample'`
 * - Includes  : `Modules\Sample\Views\sample\landing\logo`
 *
 * @var \CodeIgniter\View\View    $this
 * @var array<string, mixed>|null $publicCtx
 */
$publicCtx         = is_array($publicCtx ?? null) ? $publicCtx : [];
$activeLang        = (string) ($publicCtx['activeLang'] ?? 'tr');
$siteColorTheme    = (string) ($publicCtx['siteColorTheme'] ?? 'Blue_Theme');
$defTheme          = (string) ($publicCtx['defTheme'] ?? ($publicCtx['landDefaultTheme'] ?? 'light'));
$allowTheme        = (bool) ($publicCtx['allowTheme'] ?? ($publicCtx['landAllowThemeSwitch'] ?? true));
$allowLang         = (bool) ($publicCtx['allowLang'] ?? ($publicCtx['landAllowLangSwitch'] ?? true));
$supportedLangs    = (array) ($publicCtx['supportedLangs'] ?? ($publicCtx['landSupportedLangs'] ?? ['tr', 'en', 'de']));
$siteTitle         = (string) ($publicCtx['siteTitle'] ?? 'SampleApp');
$isLoggedIn        = (bool) ($publicCtx['isLoggedIn'] ?? false);
$helloTitle        = (string) ($publicCtx['helloTitle'] ?? 'Hello World!');
$helloMsg          = (string) ($publicCtx['helloMsg'] ?? lang('Sample.landing.default_msg'));
$viteAssets        = (array) ($publicCtx['viteAssets'] ?? []);
$faviconDataUri    = (string) ($publicCtx['faviconDataUri'] ?? '');
$hasViteCss        = ! empty($viteAssets['hasCss']);
?>
<!DOCTYPE html>
<html
    lang="<?= esc($activeLang, 'attr') ?>"
    data-color-theme="<?= esc($siteColorTheme, 'attr') ?>"
    class="h-full scroll-smooth"
    x-data="{ darkMode: document.documentElement.classList.contains('dark') }"
    :class="{ 'dark': darkMode }"
>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if ($faviconDataUri !== ''): ?>
        <link rel="icon" type="image/svg+xml" href="<?= esc($faviconDataUri, 'attr') ?>">
    <?php endif; ?>
    <title><?= esc($siteTitle) ?> — <?= esc($helloTitle) ?></title>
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
    <?php foreach (($viteAssets['css'] ?? []) as $cssFile): ?>
        <link rel="stylesheet" href="<?= esc(base_url("dist/{$cssFile}"), 'attr') ?>">
    <?php endforeach; ?>
    <?php if (! $hasViteCss): ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Outfit:wght@500;600;700;800&display=swap" rel="stylesheet">
        <?= $this->include('Modules\ThemeMng\Views\layout\tailwind_cdn_fallback', ['debug' => false]) ?>
    <?php endif; ?>
    <script <?= csp_script_nonce() ?> defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js" integrity="sha384-X9kJyAubVxnP0hcA+AMMs21U445qsnqhnUF8EBlEpP3a42Kh/JwWjlv2ZcvGfphb" crossorigin="anonymous"></script>
</head>
<body class="min-h-screen font-sans bg-lightgray dark:bg-dark text-ld antialiased selection:bg-primary selection:text-white flex flex-col justify-between">

    <!-- Header -->
    <header class="border-b border-ld bg-white/85 dark:bg-dark/85 backdrop-blur sticky top-0 z-40">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
            <?= $this->setData(['logoHref' => site_url('/')])->include('Modules\Sample\Views\sample\landing\logo') ?>

            <div class="flex items-center gap-2.5">
                <?php if ($allowLang && count($supportedLangs) > 1): ?>
                    <div class="inline-flex items-center rounded-md border border-ld p-0.5 bg-lightgray dark:bg-dark">
                        <?php foreach ($supportedLangs as $lCode): ?>
                            <a
                                href="<?= esc(site_url('/switch-language/' . $lCode), 'attr') ?>"
                                class="px-2.5 py-1.5 rounded-sm text-xs font-bold uppercase transition-colors <?= $activeLang === $lCode ? 'bg-warning text-white shadow-sm' : 'text-muted hover:text-ld' ?>"
                            >
                                <?= esc(strtoupper($lCode)) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($allowTheme): ?>
                    <button
                        type="button"
                        @click="darkMode = !darkMode; localStorage.setItem('theme', darkMode ? 'dark' : 'light')"
                        class="p-2 rounded-md border border-ld bg-white dark:bg-dark text-link dark:text-darklink hover:text-warning transition cursor-pointer"
                    >
                        <i class="pi pi-sun text-sm" x-show="darkMode" x-cloak></i>
                        <i class="pi pi-moon text-sm" x-show="!darkMode"></i>
                    </button>
                <?php endif; ?>

                <?php if ($isLoggedIn): ?>
                    <a
                        href="<?= esc(site_url('/sample'), 'attr') ?>"
                        class="btn-md bg-warning text-dark hover:bg-warningemphasis hover:text-white text-xs font-bold shadow-sm"
                    >
                        <i class="pi pi-sparkles text-xs"></i>
                        <span><?= esc(lang('Sample.landing.go_module_btn')) ?></span>
                    </a>
                    <a
                        href="<?= esc(site_url('/dashboard'), 'attr') ?>"
                        class="btn-outline text-xs font-bold"
                    >
                        <i class="pi pi-th-large text-xs"></i>
                        <span><?= esc(lang('Sample.landing.dashboard_btn')) ?></span>
                    </a>
                <?php else: ?>
                    <a
                        href="<?= esc(site_url('/login'), 'attr') ?>"
                        class="btn-md bg-warning text-dark hover:bg-warningemphasis hover:text-white text-xs font-bold shadow-sm"
                    >
                        <i class="pi pi-sign-in text-xs"></i>
                        <span><?= esc(lang('Sample.landing.login_btn')) ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- Main Hero Content (Pulls Hello World from SQL) -->
    <main class="flex-1 flex items-center justify-center px-4 py-16">
        <div class="max-w-3xl w-full text-center space-y-6">
            <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-lightwarning dark:bg-darkwarning border border-warning/30 text-xs font-bold text-warningemphasis dark:text-warning">
                <i class="pi pi-database text-xs"></i>
                <span><?= esc(lang('Sample.landing.live_badge')) ?></span>
            </div>

            <h1 class="text-4xl sm:text-6xl font-extrabold text-ld tracking-tight font-outfit">
                <?= esc($helloTitle) ?>
            </h1>

            <p class="text-sm sm:text-base text-muted max-w-2xl mx-auto leading-relaxed">
                <?= nl2br(esc($helloMsg)) ?>
            </p>

            <div class="pt-4 flex flex-wrap items-center justify-center gap-3">
                <a
                    href="<?= esc(site_url('/sample'), 'attr') ?>"
                    class="btn-md bg-warning text-dark hover:bg-warningemphasis hover:text-white px-6 py-3 text-xs sm:text-sm font-bold shadow-md"
                >
                    <i class="pi pi-code text-xs"></i>
                    <span><?= esc(lang('Sample.landing.open_admin_btn')) ?></span>
                </a>
                <?php if (! $isLoggedIn): ?>
                    <a
                        href="<?= esc(site_url('/login'), 'attr') ?>"
                        class="btn-outline px-6 py-3 text-xs sm:text-sm font-bold"
                    >
                        <i class="pi pi-lock text-xs"></i>
                        <span><?= esc(lang('Sample.landing.login_scr_btn')) ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="border-t border-ld py-6 text-center text-xs text-muted">
        © <?= date('Y') ?> <?= esc($siteTitle) ?> — <?= esc(lang('Sample.landing.footer_desc')) ?> (<code>app/Modules/Sample</code>)
    </footer>

</body>
</html>
