<?php
/**
 * Sample Landing Brand Logo Component (`sample/landing/logo.php`)
 *
 * - Included By : `Modules\Sample\Views\sample\landing\index` and `Modules\UserMng\Views\auth\layout`
 *
 * @var \CodeIgniter\View\View    $this
 * @var string|null               $logoHref      Optional target URL for the logo link
 * @var array<string, mixed>|null $activeLanding Optional landing manifest array
 */
$href   = $logoHref ?? site_url('/');
$slogan = $activeLanding['siteSlogan'] ?? lang('Sample.manifest.landing_slogan');
?>
<a href="<?= esc($href, 'attr') ?>" class="inline-flex items-center gap-3 group">
    <div class="w-11 h-11 rounded-md bg-warning text-white flex items-center justify-center shadow-md group-hover:scale-105 transition-transform shrink-0">
        <i class="pi pi-star-fill text-lg"></i>
    </div>
    <div class="text-left">
        <span class="text-2xl font-bold tracking-tight text-ld block font-outfit leading-none">
            Sample<span class="text-warning">App</span>
        </span>
        <span class="text-xs font-semibold text-muted tracking-wider uppercase block mt-1 truncate max-w-50">
            <?= esc($slogan) ?>
        </span>
    </div>
</a>
