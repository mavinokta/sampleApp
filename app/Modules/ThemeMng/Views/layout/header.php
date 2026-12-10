<?php
/**
 * Main Layout — Top Header Bar (`layout/header.php`)
 * - Included By : `Modules\ThemeMng` host layout / tab container
 *
 * @var \CodeIgniter\View\View            $this
 * @var array{bg: string, text: string}   $hdrTheme
 * @var string                            $brandIcon
 * @var string                            $siteTitle
 * @var callable(string, string=): string $mapToPrimeIcon
 */
?>
<div class="px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
    <!-- Left: Brand Logo (Manifest-Driven) -->
    <div class="flex items-center gap-3 sm:gap-4">
        <button
            type="button"
            @click="sidebarOpen = !sidebarOpen"
            class="lg:hidden p-2 rounded-md text-link dark:text-darklink hover:bg-lightprimary hover:text-primary dark:hover:bg-darkprimary transition focus:outline-hidden cursor-pointer"
            aria-label="<?= esc(lang('App.header.menu_toggle'), 'attr') ?>"
            :aria-expanded="sidebarOpen"
        >
            <i class="pi" :class="sidebarOpen ? 'pi-times' : 'pi-bars'"></i>
        </button>
        <a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="flex items-center gap-3 group">
            <div class="w-9 h-9 rounded-md <?= esc($hdrTheme['bg'], 'attr') ?> text-white flex items-center justify-center shadow-md shrink-0 group-hover:scale-105 transition-transform duration-200">
                <i class="<?= esc($mapToPrimeIcon($brandIcon, 'pi pi-th-large'), 'attr') ?> text-base"></i>
            </div>
            <div class="flex flex-col">
                <span class="font-bold text-base tracking-tight text-ld leading-none"><?= esc($siteTitle) ?></span>
                <span class="text-xs <?= esc($hdrTheme['text'], 'attr') ?> font-medium tracking-wide"><?= esc(lang('App.header.admin_panel')) ?></span>
            </div>
        </a>
    </div>

    <!-- Right: Engine/Theme Switcher, Language Switcher, Notifications & User Profile -->
    <div class="flex items-center gap-3 sm:gap-4">
        <?= $this->include('Modules\ThemeMng\Views\layout\header_engine_theme') ?>
        <?= $this->include('Modules\ThemeMng\Views\layout\header_language_switcher') ?>
        <?= $this->include('Modules\ThemeMng\Views\layout\header_notification_bell') ?>
        <?= $this->include('Modules\ThemeMng\Views\layout\header_user_menu') ?>
    </div>
</div>
