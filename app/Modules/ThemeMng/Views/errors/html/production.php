<?php
/**
 * ThemeMng — Error View Template (`errors/html/production.php`)
 *
 * - Called By : `CodeIgniter\Debug\BaseExceptionHandler::render()`
 *
 * @var \CodeIgniter\Debug\ExceptionHandler $this
 */
    $pubCtx     = \Modules\ThemeMng\Libraries\LayoutViewData::resolvePublicContext(null, null, false);
    $activeLang = $pubCtx['activeLang'];
    $siteColorTheme = (string) ($pubCtx['siteColorTheme'] ?? 'Blue_Theme');
    $siteTitle  = $pubCtx['siteTitle'];
    $siteEmail  = $pubCtx['siteEmail'];
    $sitePhone  = $pubCtx['sitePhone'];
    $defTheme   = $pubCtx['defTheme'];
    $allowTheme = $pubCtx['allowTheme'];
    $isLoggedIn = $pubCtx['isLoggedIn'];
    $homeUrl    = $pubCtx['homeUrl'];
    $refreshUrl = (string) ($pubCtx['refreshUrl'] ?? $homeUrl);
    $errTitle   = $pubCtx['errTitle'];
    $errDesc    = $pubCtx['errDesc'];
    $btnRefresh = $pubCtx['btnRefresh'];
    $btnHome    = $pubCtx['btnHome'];
    $viteAssets = $pubCtx['viteAssets'];
    $faviconDataUri = (string) ($pubCtx['faviconDataUri'] ?? '');
    $hasViteCss = ! empty($viteAssets['hasCss']);
?>
<!DOCTYPE html>
<html lang="<?= esc($activeLang) ?>" data-color-theme="<?= esc($siteColorTheme, 'attr') ?>" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <?php if ($faviconDataUri !== ''): ?>
    <link rel="icon" type="image/svg+xml" href="<?= esc($faviconDataUri, 'attr') ?>">
    <?php endif; ?>
    <title>500 - <?= esc($errTitle) ?> | <?= esc($siteTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Outfit:wght@500;600;700;800&display=swap" rel="stylesheet">
    <?php foreach (($viteAssets['css'] ?? []) as $cssFile): ?>
        <link rel="stylesheet" href="<?= esc(base_url("dist/{$cssFile}"), 'attr') ?>">
    <?php endforeach; ?>
    <?php if (! $hasViteCss): ?>
        <?= view('Modules\ThemeMng\Views\layout\tailwind_cdn_fallback', ['debug' => false]) ?>
    <?php endif; ?>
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
            let isDark = resolve(def);
            if (allow) {
                const saved = localStorage.getItem('theme');
                if (saved === 'dark' || saved === 'light') {
                    isDark = saved === 'dark';
                }
            }
            if (isDark) {
                document.documentElement.classList.add('dark');
            } else {
                document.documentElement.classList.remove('dark');
            }
        })();
    </script>
</head>
<body class="h-full font-sans bg-lightgray dark:bg-dark text-ld antialiased selection:bg-primary selection:text-white flex items-center justify-center p-4">
    <div class="w-full max-w-lg text-center">
        <div class="card p-8 sm:p-12 relative overflow-hidden">
            <div class="mb-8 flex justify-center">
                <?= view('Modules\ThemeMng\Views\layout\logo', ['logoHref' => $homeUrl]) ?>
            </div>

            <div class="mx-auto mb-5 w-20 h-20 rounded-md bg-lighterror dark:bg-darkerror border border-error/30 text-error flex items-center justify-center">
                <span class="text-3xl font-extrabold font-outfit">500</span>
            </div>

            <h1 class="text-2xl sm:text-3xl font-bold text-ld tracking-tight font-outfit">
                <?= esc($errTitle) ?>
            </h1>

            <p class="mt-3 text-xs sm:text-sm text-muted leading-relaxed max-w-md mx-auto">
                <?= esc($errDesc) ?>
            </p>

            <div class="mt-8 flex flex-col sm:flex-row items-center justify-center gap-3">
                <a
                    href="<?= esc($refreshUrl, 'attr') ?>"
                    class="w-full sm:w-auto btn-outline text-xs"
                >
                    <i class="pi pi-refresh text-xs"></i>
                    <span><?= esc($btnRefresh) ?></span>
                </a>

                <a 
                    href="<?= esc($homeUrl, 'attr') ?>" 
                    class="w-full sm:w-auto btn text-xs"
                >
                    <i class="pi pi-home text-xs"></i>
                    <span><?= esc($isLoggedIn ? lang('App.error_pages.go_dashboard') : $btnHome) ?></span>
                </a>
            </div>

            <div class="mt-8 pt-6 border-t border-ld text-xs text-muted flex flex-wrap items-center justify-center gap-2">
                <span><?= esc($siteTitle) ?></span>
                <span>•</span>
                <a href="mailto:<?= esc($siteEmail, 'attr') ?>" class="text-primary hover:underline font-medium"><?= esc($siteEmail) ?></a>
                <?php if (! empty($sitePhone)): ?>
                    <span>•</span>
                    <span><?= esc($sitePhone) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
