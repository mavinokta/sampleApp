<?php
/**
 * Biblio Landing Page View (`biblio/landing/index.php`)
 *
 * - Called By : `ThemeMng\Controllers\Home::index()` when `Site.landingTheme` is set to `'biblio'`
 * - Includes  : `Modules\Biblio\Views\biblio\landing\logo`
 *
 * @var \CodeIgniter\View\View    $this
 * @var array<string, mixed>|null $publicCtx
 */
$publicCtx            = is_array($publicCtx ?? null) ? $publicCtx : [];
$activeLang           = (string) ($publicCtx['activeLang'] ?? 'tr');
$siteColorTheme       = (string) ($publicCtx['siteColorTheme'] ?? 'Blue_Theme');
$landDefaultTheme     = (string) ($publicCtx['landDefaultTheme'] ?? 'light');
$landAllowThemeSwitch = (bool) ($publicCtx['landAllowThemeSwitch'] ?? true);
$landAllowLangSwitch  = (bool) ($publicCtx['landAllowLangSwitch'] ?? true);
$landSupportedLangs   = (array) ($publicCtx['landSupportedLangs'] ?? ['tr', 'en', 'de']);
$landSiteTitle        = (string) ($publicCtx['siteTitle'] ?? lang('BiblioSystem.landing.page_title'));
$landAllowReg         = (bool) ($publicCtx['landAllowReg'] ?? false);
$isLoggedIn           = (bool) ($publicCtx['isLoggedIn'] ?? false);
$viteAssets           = (array) ($publicCtx['viteAssets'] ?? []);
$faviconDataUri       = (string) ($publicCtx['faviconDataUri'] ?? '');
$hasViteCss           = ! empty($viteAssets['hasCss']);
$landSiteFooter       = lang('BiblioSystem.landing.default_footer', [date('Y')]);
$enablePublicCatalog  = (bool) ($publicCtx['enablePublicCatalog'] ?? true);
$publicSummary        = (array) ($publicCtx['publicSummary'] ?? []);
$publicBooks          = (array) ($publicCtx['publicBooks'] ?? []);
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
    <title><?= esc(lang('BiblioSystem.landing.page_title')) ?> - <?= esc($landSiteTitle) ?></title>
    <script <?= csp_script_nonce() ?>>
        (function() {
            const def = <?= json_encode($landDefaultTheme, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const allow = <?= json_encode($landAllowThemeSwitch, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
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
    <meta name="description" content="<?= esc(lang('BiblioSystem.landing.meta_desc'), 'attr') ?>">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,100..1000;1,9..40,100..1000&family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <?php foreach (($viteAssets['css'] ?? []) as $cssFile): ?>
        <link rel="stylesheet" href="<?= esc(base_url("dist/{$cssFile}"), 'attr') ?>">
    <?php endforeach; ?>

    <?php if (! $hasViteCss): ?>
        <?= $this->include('Modules\ThemeMng\Views\layout\tailwind_cdn_fallback', ['debug' => false]) ?>
    <?php endif; ?>
    <script <?= csp_script_nonce() ?> defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js" integrity="sha384-X9kJyAubVxnP0hcA+AMMs21U445qsnqhnUF8EBlEpP3a42Kh/JwWjlv2ZcvGfphb" crossorigin="anonymous"></script>
</head>
<body class="min-h-full font-sans bg-white dark:bg-dark text-ld antialiased selection:bg-primary selection:text-white transition-colors duration-200 overflow-x-hidden">

    <!-- TOP NAVIGATION BAR -->
    <header class="sticky top-0 z-40 w-full backdrop-blur-md bg-white/85 dark:bg-dark/85 border-b border-ld transition-colors">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-20">
                <?= $this->setData(['logoHref' => site_url('/')])->include('Modules\Biblio\Views\biblio\landing\logo') ?>

                <nav class="hidden md:flex items-center space-x-8 text-sm font-medium text-muted">
                    <a href="#features" class="hover:text-primary transition-colors"><?= esc(lang('BiblioSystem.landing.nav_catalog')) ?></a>
                    <a href="#audit" class="hover:text-primary transition-colors"><?= esc(lang('BiblioSystem.landing.nav_audit')) ?></a>
                </nav>

                <div class="flex items-center gap-3">
                    <?php if ($landAllowLangSwitch && count($landSupportedLangs) > 1): ?>
                        <div class="inline-flex items-center rounded-md border border-ld p-0.5 bg-lightgray dark:bg-dark">
                            <?php foreach ($landSupportedLangs as $lCode): ?>
                                <a
                                    href="<?= esc(site_url('/switch-language/' . rawurlencode((string) $lCode)), 'attr') ?>"
                                    class="px-2.5 py-1.5 rounded-sm text-xs font-bold uppercase transition-colors <?= $activeLang === $lCode ? 'bg-primary text-white shadow-sm' : 'text-muted hover:text-ld' ?>"
                                >
                                    <?= esc(strtoupper($lCode)) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($landAllowThemeSwitch): ?>
                        <button
                            type="button"
                            @click="darkMode = !darkMode; localStorage.setItem('theme', darkMode ? 'dark' : 'light')"
                            class="p-2.5 rounded-md border border-ld text-link dark:text-darklink light-dark-hoverbg transition-colors cursor-pointer"
                            title="<?= esc(lang('BiblioSystem.landing.toggle_theme'), 'attr') ?>"
                        >
                            <i class="pi pi-sun text-warning" x-show="darkMode"></i>
                            <i class="pi pi-moon text-link dark:text-darklink" x-show="!darkMode"></i>
                        </button>
                    <?php endif; ?>

                    <?php if (! empty($isLoggedIn)): ?>
                        <a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="btn text-xs sm:text-sm font-bold px-5 py-2.5">
                            <i class="pi pi-th-large text-xs"></i>
                            <span><?= esc(lang('BiblioSystem.landing.go_to_dashboard')) ?></span>
                        </a>
                    <?php else: ?>
                        <a href="<?= esc(site_url('/login'), 'attr') ?>" class="btn text-xs sm:text-sm font-bold px-5 py-2.5">
                            <i class="pi pi-sign-in text-xs"></i>
                            <span><?= esc(lang('BiblioSystem.landing.login')) ?></span>
                        </a>
                        <?php if ($landAllowReg): ?>
                            <a href="<?= esc(site_url('/register'), 'attr') ?>" class="hidden sm:inline-flex btn-outline text-xs sm:text-sm font-semibold px-4 py-2.5">
                                <span><?= esc(lang('BiblioSystem.landing.register')) ?></span>
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </header>

    <!-- HERO SECTION -->
    <section class="relative overflow-hidden py-20 lg:py-28">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
                <div class="lg:col-span-7 space-y-6">
                    <div class="badge-primary rounded-full">
                        <i class="pi pi-book text-xs"></i>
                        <span><?= esc(lang('BiblioSystem.landing.hero_badge')) ?></span>
                    </div>

                    <h1 class="text-4xl sm:text-5xl lg:text-6xl font-extrabold tracking-tight text-ld font-outfit leading-tight">
                        <?= esc(lang('BiblioSystem.landing.hero_title_1')) ?> <span class="text-primary"><?= esc(lang('BiblioSystem.landing.hero_title_highlight')) ?></span> <?= esc(lang('BiblioSystem.landing.hero_title_2')) ?>
                    </h1>

                    <p class="text-base sm:text-lg text-muted leading-relaxed max-w-2xl">
                        <?= esc(lang('BiblioSystem.landing.hero_desc')) ?>
                    </p>

                    <div class="flex flex-wrap items-center gap-4 pt-2">
                        <a href="<?= esc(site_url(! empty($isLoggedIn) ? '/bibliobook' : '/login'), 'attr') ?>" class="btn px-6 py-3.5 font-bold text-sm">
                            <i class="pi pi-book"></i>
                            <span><?= esc(lang('BiblioSystem.landing.open_catalog_btn')) ?></span>
                        </a>
                        <a href="#features" class="btn-outline px-6 py-3.5 font-bold text-sm">
                            <span><?= esc(lang('BiblioSystem.landing.explore_features_btn')) ?></span>
                            <i class="pi pi-arrow-down text-xs"></i>
                        </a>
                    </div>
                </div>

                <div class="lg:col-span-5">
                    <div class="card p-6 sm:p-8 space-y-5 bg-linear-to-br from-lightprimary via-white to-lightsecondary dark:from-dark dark:via-dark dark:to-darkprimary">
                        <div class="flex items-center justify-between border-b border-ld pb-4">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-md bg-primary text-white flex items-center justify-center">
                                    <i class="pi pi-bookmark"></i>
                                </div>
                                <div>
                                    <h3 class="text-sm font-bold text-ld"><?= esc(lang('BiblioSystem.landing.card_arch_title')) ?></h3>
                                    <p class="text-xs text-muted"><?= esc(lang('BiblioSystem.landing.card_arch_subtitle')) ?></p>
                                </div>
                            </div>
                            <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-lightsuccess text-successemphasis dark:bg-darksuccess dark:text-success border border-success/20"><?= esc(lang('BiblioSystem.landing.card_live_badge')) ?></span>
                        </div>

                        <div class="grid grid-cols-2 gap-3.5">
                            <div class="p-4 rounded-md bg-white dark:bg-darkgray/30 border border-ld">
                                <i class="pi pi-book text-primary text-lg mb-2"></i>
                                <div class="text-xs font-bold text-ld"><?= esc(lang('BiblioSystem.landing.stat_books_title')) ?></div>
                                <div class="text-xs text-muted mt-0.5"><?= esc(lang('BiblioSystem.landing.stat_books_desc')) ?></div>
                            </div>
                            <div class="p-4 rounded-md bg-white dark:bg-darkgray/30 border border-ld">
                                <i class="pi pi-users text-secondary text-lg mb-2"></i>
                                <div class="text-xs font-bold text-ld"><?= esc(lang('BiblioSystem.landing.stat_authors_title')) ?></div>
                                <div class="text-xs text-muted mt-0.5"><?= esc(lang('BiblioSystem.landing.stat_authors_desc')) ?></div>
                            </div>
                            <div class="p-4 rounded-md bg-white dark:bg-darkgray/30 border border-ld">
                                <i class="pi pi-history text-warning text-lg mb-2"></i>
                                <div class="text-xs font-bold text-ld"><?= esc(lang('BiblioSystem.landing.stat_audit_title')) ?></div>
                                <div class="text-xs text-muted mt-0.5"><?= esc(lang('BiblioSystem.landing.stat_audit_desc')) ?></div>
                            </div>
                            <div class="p-4 rounded-md bg-white dark:bg-darkgray/30 border border-ld">
                                <i class="pi pi-replay text-success text-lg mb-2"></i>
                                <div class="text-xs font-bold text-ld"><?= esc(lang('BiblioSystem.landing.stat_trash_title')) ?></div>
                                <div class="text-xs text-muted mt-0.5"><?= esc(lang('BiblioSystem.landing.stat_trash_desc')) ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- FEATURES SECTION -->
    <section id="features" class="py-16 bg-lightgray/70 dark:bg-darkgray/20 border-t border-ld">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
            <div class="text-center max-w-2xl mx-auto space-y-2">
                <h2 class="text-2xl sm:text-3xl font-bold text-ld font-outfit"><?= esc(lang('BiblioSystem.landing.features_title')) ?></h2>
                <p class="text-sm text-muted"><?= esc(lang('BiblioSystem.landing.features_subtitle')) ?></p>
            </div>

            <div id="audit" class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="card card-body space-y-3">
                    <div class="w-11 h-11 rounded-md bg-lightprimary dark:bg-darkprimary text-primary flex items-center justify-center">
                        <i class="pi pi-book text-lg"></i>
                    </div>
                    <h3 class="text-base font-bold text-ld"><?= esc(lang('BiblioSystem.landing.feat1_title')) ?></h3>
                    <p class="text-xs text-muted leading-relaxed">
                        <?= esc(lang('BiblioSystem.landing.feat1_desc')) ?>
                    </p>
                </div>

                <div class="card card-body space-y-3">
                    <div class="w-11 h-11 rounded-md bg-lightsecondary dark:bg-darkinfo text-secondary dark:text-info flex items-center justify-center">
                        <i class="pi pi-history text-lg"></i>
                    </div>
                    <h3 class="text-base font-bold text-ld"><?= esc(lang('BiblioSystem.landing.feat2_title')) ?></h3>
                    <p class="text-xs text-muted leading-relaxed">
                        <?= esc(lang('BiblioSystem.landing.feat2_desc')) ?>
                    </p>
                </div>

                <div class="card card-body space-y-3">
                    <div class="w-11 h-11 rounded-md bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success flex items-center justify-center">
                        <i class="pi pi-trash text-lg"></i>
                    </div>
                    <h3 class="text-base font-bold text-ld"><?= esc(lang('BiblioSystem.landing.feat3_title')) ?></h3>
                    <p class="text-xs text-muted leading-relaxed">
                        <?= esc(lang('BiblioSystem.landing.feat3_desc')) ?>
                    </p>
                </div>
            </div>

            <?php if ($enablePublicCatalog && ! empty($publicBooks)): ?>
                <div class="pt-6">
                    <div class="card overflow-hidden">
                        <div class="flex items-center justify-between border-b border-ld px-5 py-4">
                            <div class="flex items-center gap-2.5">
                                <i class="pi pi-book text-primary"></i>
                                <h3 class="text-sm font-bold text-ld"><?= esc(lang('BiblioAddTabs.dashboard_tab.recent_title')) ?></h3>
                            </div>
                            <span class="badge-primary">
                                <?= esc(lang('BiblioAddTabs.dashboard_tab.kpi_books')) ?>: <?= (int) ($publicSummary['booksCount'] ?? count($publicBooks)) ?>
                            </span>
                        </div>
                        <div class="divide-y divide-border dark:divide-darkborder text-xs">
                            <?php foreach ($publicBooks as $pubBook): ?>
                                <div class="px-5 py-3 flex items-center justify-between gap-4">
                                    <span class="font-semibold text-ld"><?= esc((string) ($pubBook['name'] ?? '')) ?></span>
                                    <span class="font-mono text-muted"><?= esc((string) ($pubBook['isbn'] ?? '-')) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <footer class="py-8 border-t border-ld text-center text-xs text-muted">
        <div class="max-w-7xl mx-auto px-4">
            <?= esc($landSiteFooter) ?>
        </div>
    </footer>
</body>
</html>
