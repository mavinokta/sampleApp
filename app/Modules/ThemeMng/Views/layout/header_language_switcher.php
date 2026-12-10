<?php
/**
 * Main Layout — Language Switcher Dropdown (`layout/header_language_switcher.php`)
 * - Included By : `Modules\ThemeMng\Views\layout\header`
 *
 * @var \CodeIgniter\View\View       $this
 * @var bool                         $siteAllowLanguageSwitch
 * @var list<array<string, mixed>>   $menuLanguages
 * @var string                       $activeLang
 * @var string|null                  $activeLangFlagSvg
 */
declare(strict_types=1);
?>
<?php if ($siteAllowLanguageSwitch && count($menuLanguages) > 1): ?>
<!-- Language Switcher Dropdown (Synced Strictly With Site.supportedLanguages & Inline SVG Flags) -->
<div class="relative" x-data="{ langOpen: false }" @click.outside="langOpen = false" @keydown.escape.window="langOpen = false">
    <?php
        $activeLangLower = strtolower((string) $activeLang);
        $activeFlag      = (string) ($activeLangFlagSvg ?? '');
    ?>
    <button
        type="button"
        @click="langOpen = !langOpen"
        class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-md border border-ld bg-lightgray dark:bg-darkgray/30 text-xs font-semibold text-link dark:text-darklink hover:bg-lightprimary dark:hover:bg-darkprimary hover:text-primary transition focus:outline-hidden cursor-pointer"
        title="<?= esc(lang('App.header.select_language'), 'attr') ?>"
        aria-label="<?= esc(lang('App.header.select_language'), 'attr') ?>"
        :aria-expanded="langOpen"
        aria-haspopup="menu"
    >
        <?= $activeFlag ?>
        <span><?= esc(strtoupper($activeLangLower)) ?></span>
        <i class="pi pi-chevron-down text-xs text-muted"></i>
    </button>
    <div
        x-show="langOpen"
        x-transition
        role="menu"
        class="absolute right-0 mt-2 w-44 rounded-md bg-white dark:bg-dark border border-ld shadow-md dark:shadow-dark-md p-1 z-50 space-y-0.5"
        x-cloak
    >
        <?php foreach ($menuLanguages as $mLang):
            $lCode  = strtolower((string) ($mLang['code'] ?? ''));
            $lFlag  = (string) ($mLang['flagSvg'] ?? '');
            $lNames = is_array($mLang['name'] ?? null) ? $mLang['name'] : [];
            $lLabel = (string) ($lNames[$activeLangLower] ?? $lNames['tr'] ?? $lNames['en'] ?? strtoupper($lCode));
        ?>
        <form method="post" action="<?= esc(site_url('/switch-language/' . $lCode), 'attr') ?>">
            <?= csrf_field() ?>
            <button
                type="submit"
                role="menuitem"
                <?= $activeLangLower === $lCode ? 'aria-current="true"' : '' ?>
                class="w-full text-left flex items-center gap-2 px-3 py-1.5 rounded-md text-xs font-semibold cursor-pointer <?= $activeLangLower === $lCode ? 'bg-lightprimary text-primary dark:bg-darkprimary font-bold' : 'text-link dark:text-darklink hover:bg-lightprimary hover:text-primary dark:hover:bg-darkprimary' ?>"
            >
                <?= $lFlag ?>
                <span><?= esc($lLabel) . ' (' . esc(strtoupper($lCode)) . ')' ?></span>
            </button>
        </form>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
