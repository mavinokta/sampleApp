<?php
/**
 * ThemeMng — Brand Logo Component Template (`layout/logo.php`)
 *
 * - Included By : `Modules\ThemeMng` host layout / tab container
 *
 * @var \CodeIgniter\View\View $this
 * @var string|null            $logoHref
 */
    $pubCtx        = \Modules\ThemeMng\Libraries\LayoutViewData::resolvePublicContext($logoHref ?? null, null, false);
    $activeLanding = $pubCtx['activeLanding'];
    $resolvedHref  = $pubCtx['resolvedHref'];
    $logoView      = $pubCtx['logoView'];
    $canRender     = $pubCtx['canRender'];
    $fallbackTitle  = $pubCtx['siteTitle'];
    $fallbackSlogan = $pubCtx['siteSlogan'];
?>
<?php if ($canRender): ?>
    <?= $this->setData(['logoHref' => $resolvedHref, 'activeLanding' => $activeLanding])->include($logoView) ?>
<?php else: ?>
    <a href="<?= esc($resolvedHref, 'attr') ?>" class="inline-flex items-center gap-3 group">
        <div class="w-11 h-11 rounded-md bg-primary text-white flex items-center justify-center shadow-sm group-hover:scale-105 transition-transform shrink-0">
            <i class="pi pi-th-large text-lg"></i>
        </div>
        <div class="text-left">
            <span class="text-2xl font-bold tracking-tight text-ld block font-outfit leading-none">
                <?= esc((string) $fallbackTitle) ?>
            </span>
            <span class="text-xs font-semibold text-muted tracking-wider uppercase block mt-1 truncate max-w-50">
                <?= esc((string) $fallbackSlogan) ?>
            </span>
        </div>
    </a>
<?php endif; ?>
