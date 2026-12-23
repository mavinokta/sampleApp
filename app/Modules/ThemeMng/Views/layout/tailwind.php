<?php
/**
 * ============================================================================
 * Main Dual-Engine Application Layout (`layout/tailwind.php`)
 * ============================================================================
 * ARCHITECTURE LINKS (Official CI4 User Guide `outgoing/view_layouts.html`):
 * - Data Builder : `Modules\ThemeMng\Libraries\LayoutViewData::build()`
 * - Partials     :
 *   - `layout/head_assets.php` (Meta, Translations, Vite/Tailwind CSS, Base Styles)
 *   - `layout/header.php`      (Top Bar, Engine/Theme/Language Switcher, Notifications, Profile)
 *   - `layout/sidebar.php`     (Left Dynamic Accordion Sidebar Menu)
 *   - `layout/footer.php`      (Bottom Copyright & Legal Links)
 *   - `layout/global_delete_modal.php` (Global Delete Confirmation Modal)
 * ============================================================================
 * - Included By : `Modules\ThemeMng` host layout / tab container
 *
 * @var \CodeIgniter\View\View $this
 * @var string|null            $frontendEngine
 */
$frontendEngine = \Modules\ThemeMng\Libraries\LayoutViewData::resolveActiveEngine($frontendEngine ?? null);
$layoutVars     = \Modules\ThemeMng\Libraries\LayoutViewData::build(null, $frontendEngine);
$this->setData($layoutVars);
$activeLang     = (string) ($layoutVars['activeLang'] ?? 'tr');
$siteColorTheme = (string) ($layoutVars['siteColorTheme'] ?? 'Blue_Theme');
$viteAssets     = (array) ($layoutVars['viteAssets'] ?? []);
$activeGroupIdx = (int) ($layoutVars['activeGroupIdx'] ?? -1);
$legalModalHtml = (string) ($layoutVars['legalModalHtml'] ?? '');
$siteTitle      = (string) ($layoutVars['siteTitle'] ?? lang('App.fallback_brand.title'));
$brandIconClass = (string) ($layoutVars['brandIconClass'] ?? 'pi pi-th-large');
?>
<!DOCTYPE html>
<html lang="<?= esc($activeLang) ?>" data-color-theme="<?= esc($siteColorTheme, 'attr') ?>" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= csrf_meta() ?>
    <title><?= $this->renderSection('title') ?? esc(lang('App.fallback_brand.title')) ?></title>

    <?= $this->include('Modules\ThemeMng\Views\layout\head_assets', ['debug' => false]) ?>

    <?= $this->renderSection('styles') ?>
    <?= $this->renderSection('page_style') ?>
</head>
<?php if ($frontendEngine === 'vue'): ?>
<body class="h-full antialiased font-sans bg-lightgray text-bodytext dark:bg-dark dark:text-darklink selection:bg-primary selection:text-white transition-colors duration-200">
        <!-- Full Page Vue 3 SPA Engine Container (No Double Header/Sidebar) -->
        <div id="app">
            <div class="fixed inset-0 z-50 flex items-center justify-center bg-lightgray dark:bg-dark text-ld font-sans">
                <div class="flex flex-col items-center gap-3">
                    <div class="w-10 h-10 border-4 border-primary/20 border-t-primary rounded-full animate-spin"></div>
                    <span class="text-xs font-semibold text-muted"><?= esc(lang('App.loading')) ?></span>
                </div>
            </div>
        </div>
        <?= $this->renderSection('content') ?>

        <!-- Dynamic Production Vue 3 SPA Assets from Vite Manifest -->
        <?php $viteJs = (string) ($viteAssets['js'] ?? ''); ?>
        <?php if ($viteJs !== ''): ?>
        <script <?= csp_script_nonce() ?> type="module" crossorigin src="<?= esc(base_url('/dist/' . $viteJs), 'attr') ?>"></script>
        <?php else: ?>
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-lightgray dark:bg-dark p-6">
            <div class="card max-w-md w-full p-6 text-center space-y-4">
                <div class="section-icon-box-warning mx-auto"><i class="pi pi-exclamation-triangle text-base"></i></div>
                <p class="text-sm font-semibold text-ld"><?= esc(lang('App.header.engine_html')) ?></p>
                <a href="<?= esc(site_url('/switch-engine/html'), 'attr') ?>" class="btn text-xs">
                    <i class="pi pi-code text-xs"></i>
                    <span><?= esc(lang('App.header.engine_html')) ?></span>
                </a>
            </div>
        </div>
        <?php endif; ?>
    <?php else: ?>
<body 
    x-data="{
        sidebarOpen: false,
        isNarrowViewport: window.innerWidth < 1024,
        darkMode: document.documentElement.classList.contains('dark'),
        toggleDarkMode() {
            if (window.__SITE_SETTINGS__ && window.__SITE_SETTINGS__.allowThemeSwitch === false) {
                return;
            }
            this.darkMode = !this.darkMode;
            document.documentElement.classList.toggle('dark', this.darkMode);
            localStorage.setItem('theme', this.darkMode ? 'dark' : 'light');
        }
    }"
    @resize.window="isNarrowViewport = window.innerWidth < 1024"
    @keydown.escape.window="sidebarOpen = false"
    :class="{ 'dark': darkMode }" 
    class="h-full antialiased font-sans bg-lightgray text-bodytext dark:bg-dark dark:text-darklink selection:bg-primary selection:text-white transition-colors duration-200"
>
        <!-- HTML + Alpine.js Engine Layout -->
        <div class="h-screen flex flex-col overflow-hidden">
            <!-- Top Navbar -->
            <header class="shrink-0 z-40 bg-white/95 dark:bg-dark/95 backdrop-blur-md border-b border-ld transition-colors duration-200">
                <?= $this->include('Modules\ThemeMng\Views\layout\header') ?>
            </header>

            <div class="flex-1 flex overflow-hidden min-h-0">
                <!-- Dynamic Database-Driven Sidebar Navigation -->
                <aside 
                    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
                    class="fixed inset-y-0 left-0 z-30 w-64 bg-white dark:bg-dark border-r border-ld transform transition-transform duration-200 ease-in-out lg:static lg:inset-auto lg:h-full pt-16 lg:pt-0 flex flex-col shrink-0"
                >
                    <div 
                        class="flex-1 overflow-y-auto overflow-x-hidden min-h-0 p-4 space-y-1 custom-scrollbar" 
                        x-data="{
                            openGroups: <?= $activeGroupIdx >= 0 ? '{ ' . (int) $activeGroupIdx . ': true }' : '{}' ?>,
                            toggleGroup(idx) {
                                const wasOpen = this.openGroups[idx] === true;
                                this.openGroups = {};
                                if (!wasOpen) {
                                    this.openGroups[idx] = true;
                                }
                            }
                        }"
                    >
                        <?= $this->include('Modules\ThemeMng\Views\layout\sidebar') ?>
                    </div>

                    <div class="p-3.5 border-t border-ld bg-lightgray dark:bg-darkgray/20 shrink-0">
                        <a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="flex items-center gap-2.5 text-xs font-bold text-ld hover:text-primary transition-colors min-w-0">
                            <span class="w-6 h-6 rounded-md bg-lightprimary text-primary border border-primary/20 flex items-center justify-center shrink-0">
                                <i class="<?= esc($brandIconClass, 'attr') ?> text-xs"></i>
                            </span>
                            <span class="truncate"><?= esc($siteTitle) ?></span>
                        </a>
                    </div>
                </aside>

                <!-- Main Content Overlay for Mobile -->
                <div 
                    x-show="sidebarOpen" 
                    @click="sidebarOpen = false" 
                    class="fixed inset-0 z-20 bg-dark/60 backdrop-blur-sm lg:hidden"
                    x-cloak
                ></div>

                <!-- Page Container (Renders CodeIgniter HTML Content) -->
                <main
                    id="ci4-html-main"
                    :inert="sidebarOpen && isNarrowViewport"
                    class="flex-1 overflow-y-auto min-h-0 bg-lightgray dark:bg-dark p-4 sm:p-6 lg:p-8 transition-colors duration-200 flex flex-col justify-between"
                >
                    <div class="flex-1">
                        <?= $this->include('Modules\ThemeMng\Views\layout\header_banners') ?>
                        <?= $this->renderSection('content') ?>
                    </div>

                    <?= $this->include('Modules\ThemeMng\Views\layout\footer') ?>
                </main>
            </div>
        </div>

        <?= $legalModalHtml ?>
        <?= $this->include('Modules\ThemeMng\Views\layout\global_delete_modal') ?>
    <?php endif; ?>

    <div id="ci4-html-scripts">
        <?= $this->renderSection('scripts') ?>
        <?= $this->renderSection('page_script') ?>
    </div>
</body>
</html>
