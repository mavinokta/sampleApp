<?php
/**
 * Public Full-Page Legal Document & Static Page Reader (`/legal/{slug}`)
 * Path: `app/Modules/LegalMng/Views/public/show.php`
 *
 * - Called By : `Modules\LegalMng\Controllers\LegalPublicController::show()` (guest / pending mode)
 *
 * @var string                                                               $siteTitle
 * @var string                                                               $activeLang
 * @var list<array{id: int, slug: string, title: string, content: string, showInFooter?: bool, url: string}> $pages
 * @var array{id: int, slug: string, title: string, content: string, showInFooter?: bool, url: string}       $currentPage
 * @var array<string, mixed>|null                                            $pubCtx
 * @var string|null                                                          $legalModalHtml
 * @var \CodeIgniter\View\View                                               $this
 */
$pubCtx               = is_array($pubCtx ?? null) ? $pubCtx : [];
$activeLang           = $activeLang ?? ($pubCtx['activeLang'] ?? 'tr');
$siteColorTheme       = (string) ($pubCtx['siteColorTheme'] ?? 'Blue_Theme');
$landDefaultTheme     = (string) ($pubCtx['landDefaultTheme'] ?? ($pubCtx['defTheme'] ?? 'light'));
$landAllowThemeSwitch = (bool) ($pubCtx['landAllowThemeSwitch'] ?? true);
$siteTitle            = $siteTitle ?? ($pubCtx['siteTitle'] ?? lang('App.fallback_brand.title'));
$isLoggedIn           = ! empty($isLoggedIn) || ! empty($pubCtx['isLoggedIn']);
$landAllowLangSwitch  = (bool) ($pubCtx['landAllowLangSwitch'] ?? true);
$landSupportedLangs   = (array) ($pubCtx['landSupportedLangs'] ?? ['tr', 'en']);
$viteAssets           = (array) ($pubCtx['viteAssets'] ?? []);
$faviconDataUri       = (string) ($pubCtx['faviconDataUri'] ?? '');
$hasViteCss           = ! empty($viteAssets['hasCss']);
$footerPages          = array_values(array_filter(
    $pages,
    static fn (array $fp): bool => ! isset($fp['showInFooter']) || (bool) $fp['showInFooter']
));
?>
<!DOCTYPE html>
<html lang="<?= esc($activeLang, 'attr') ?>" data-color-theme="<?= esc($siteColorTheme, 'attr') ?>" class="h-full" x-data="{ darkMode: document.documentElement.classList.contains('dark') }" :class="{ 'dark': darkMode }">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if ($faviconDataUri !== ''): ?>
        <link rel="icon" type="image/svg+xml" href="<?= esc($faviconDataUri, 'attr') ?>">
    <?php endif; ?>
    <title><?= esc($currentPage['title']) ?> — <?= esc($siteTitle) ?></title>
    <script <?= csp_script_nonce() ?>>
        (function() {
            const def = <?= json_encode($landDefaultTheme, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const allow = <?= json_encode($landAllowThemeSwitch, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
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
    <?php foreach (($viteAssets['css'] ?? []) as $cssFile): ?>
        <link rel="stylesheet" href="<?= esc(base_url("dist/{$cssFile}"), 'attr') ?>">
    <?php endforeach; ?>
    <?php if (! $hasViteCss): ?>
        <?= $this->include('Modules\ThemeMng\Views\layout\tailwind_cdn_fallback', ['debug' => false]) ?>
    <?php endif; ?>
    <script <?= csp_script_nonce() ?> defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js" integrity="sha384-X9kJyAubVxnP0hcA+AMMs21U445qsnqhnUF8EBlEpP3a42Kh/JwWjlv2ZcvGfphb" crossorigin="anonymous"></script>
</head>
<body class="min-h-screen bg-lightgray dark:bg-dark text-ld font-sans antialiased flex flex-col justify-between select-text">
    <!-- Top Bar -->
    <header class="sticky top-0 z-30 bg-white/95 dark:bg-dark/95 backdrop-blur border-b border-ld print:hidden">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <a href="<?= esc(site_url('/'), 'attr') ?>" class="inline-flex items-center gap-2.5 font-bold text-ld hover:text-primary transition">
                <span class="w-8 h-8 rounded-xl bg-primary text-white flex items-center justify-center shadow-xs">
                    <i class="pi pi-shield text-xs"></i>
                </span>
                <span><?= esc($siteTitle) ?></span>
            </a>

            <div class="flex items-center gap-2">
                <?php if ($landAllowLangSwitch && count($landSupportedLangs) > 1): ?>
                    <div class="inline-flex items-center rounded-xl border border-ld p-0.5 bg-lightgray dark:bg-darkgray/40">
                        <?php foreach ($landSupportedLangs as $lCode): ?>
                            <a
                                href="<?= esc(site_url('/switch-language/' . $lCode), 'attr') ?>"
                                class="px-2.5 py-1.5 rounded-lg text-xs font-bold uppercase transition-colors <?= $activeLang === $lCode ? 'bg-primary text-white shadow-xs' : 'text-muted hover:text-ld' ?>"
                            >
                                <?= esc(strtoupper((string) $lCode)) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($landAllowThemeSwitch): ?>
                    <button type="button" @click="darkMode = !darkMode; document.documentElement.classList.toggle('dark', darkMode); localStorage.setItem('theme', darkMode ? 'dark' : 'light')" aria-label="<?= esc(lang('App.header.toggle_theme'), 'attr') ?>" class="btn-outline p-2">
                        <i class="pi text-xs" :class="darkMode ? 'pi-sun' : 'pi-moon'"></i>
                    </button>
                <?php endif; ?>
                <?php if ($isLoggedIn): ?>
                    <a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="btn-sm">
                        <i class="pi pi-th-large text-xs"></i>
                        <span><?= esc(lang('LegalMng.public_go_dashboard')) ?></span>
                    </a>
                <?php else: ?>
                    <a href="<?= esc(site_url('/login'), 'attr') ?>" class="btn-sm">
                        <?= esc(lang('LegalMng.public_login_register')) ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-5xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12 space-y-6 flex-1">
        <!-- Navigation Tabs across Legal Pages -->
        <nav class="tab-bar print:hidden" role="tablist">
            <?php foreach ($pages as $p): ?>
                <?php $active = strtolower((string) $p['slug']) === strtolower((string) $currentPage['slug']); ?>
                <a
                    href="<?= esc(site_url('legal/' . $p['slug']), 'attr') ?>"
                    role="tab"
                    aria-selected="<?= $active ? 'true' : 'false' ?>"
                    class="tab-item <?= $active ? 'tab-item-active' : '' ?>"
                >
                    <i class="pi pi-file text-xs"></i>
                    <span><?= esc($p['title']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <!-- Document Card -->
        <article class="card card-body sm:p-10 space-y-6">
            <div class="border-b border-ld pb-5 page-header">
                <div>
                    <span class="badge-md text-xs mb-2">
                        <i class="pi pi-shield text-xs"></i>
                        <span><?= esc(lang('LegalMng.public_official_doc_badge')) ?></span>
                    </span>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-ld">
                        <?= esc($currentPage['title']) ?>
                    </h1>
                </div>
                <button type="button" data-print-page="1" class="btn-outline-sm self-start print:hidden">
                    <i class="pi pi-print text-xs"></i>
                    <span><?= esc(lang('LegalMng.public_print_btn')) ?></span>
                </button>
            </div>

            <div class="text-sm text-ld leading-relaxed whitespace-pre-line font-sans"><?= esc($currentPage['content']) ?></div>
        </article>
    </main>

    <!-- Footer -->
    <footer class="border-t border-ld bg-white dark:bg-dark py-6 print:hidden">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-muted">
            <span>© <?= date('Y') ?> <?= esc($siteTitle) ?></span>
            <div class="flex flex-wrap items-center justify-center gap-3">
                <?php foreach ($footerPages as $fp): ?>
                    <a href="<?= esc(site_url('legal/' . $fp['slug']), 'attr') ?>" class="hover:text-primary font-medium"><?= esc($fp['title']) ?></a>
                <?php endforeach; ?>
                <?php if ($footerPages !== []): ?>
                    <span class="text-ld opacity-50">·</span>
                <?php endif; ?>
                <button type="button" data-cookie-action="open" class="hover:text-primary font-medium cursor-pointer">
                    <?= esc(lang('LegalMng.cookie_footer_link')) ?>
                </button>
            </div>
        </div>
    </footer>

    <?= $legalModalHtml ?? '' ?>
    <script <?= csp_script_nonce() ?>>
        document.addEventListener('click', function(ev) {
            if (ev.target && ev.target.closest && ev.target.closest('[data-print-page]')) {
                window.print();
            }
        });
    </script>
</body>
</html>
