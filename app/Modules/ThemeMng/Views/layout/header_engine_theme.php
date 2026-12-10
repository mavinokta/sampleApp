<?php
/**
 * Main Layout — Frontend Engine & Dark/Light Theme Switcher (`layout/header_engine_theme.php`)
 * - Included By : `Modules\ThemeMng\Views\layout\header`
 *
 * @var \CodeIgniter\View\View $this
 * @var bool                   $siteAllowEngineSwitch
 * @var list<string>           $siteSupportedEngines
 * @var bool                   $siteAllowThemeSwitch
 */
declare(strict_types=1);
?>
<?php if ($siteAllowEngineSwitch && count($siteSupportedEngines) > 1): ?>
<!-- Segmented Engine Switcher -->
<div class="hidden sm:inline-flex items-center p-0.5 rounded-md bg-lightgray dark:bg-darkgray/40 border border-ld text-xs font-semibold">
    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded bg-white dark:bg-dark text-primary shadow-2xs">
        <i class="pi pi-bolt text-xs"></i>
        <span>HTML</span>
    </span>
    <form method="post" action="<?= esc(site_url('/switch-engine/vue'), 'attr') ?>" class="inline-flex">
        <?= csrf_field() ?>
        <button
            type="submit"
            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded text-muted hover:text-ld transition cursor-pointer"
            title="<?= esc(lang('App.dashboard_page.engine_switch_vue'), 'attr') ?>"
        >
            <i class="pi pi-code text-xs"></i>
            <span>Vue 3</span>
        </button>
    </form>
</div>
<?php endif; ?>

<?php if ($siteAllowThemeSwitch): ?>
<!-- Dark / Light Mode Toggle Button -->
<button
    type="button"
    @click="toggleDarkMode()"
    class="p-2 rounded-md text-muted hover:text-primary hover:bg-lightprimary dark:hover:bg-darkprimary transition focus:outline-hidden cursor-pointer"
    title="<?= esc(lang('App.header.toggle_theme'), 'attr') ?>"
    aria-label="<?= esc(lang('App.header.toggle_theme'), 'attr') ?>"
>
    <i x-show="!darkMode" class="pi pi-moon text-base"></i>
    <i x-show="darkMode" class="pi pi-sun text-base" x-cloak></i>
</button>
<?php endif; ?>
