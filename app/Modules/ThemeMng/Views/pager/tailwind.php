<?php
/**
 * Official CodeIgniter 4 Tailwind CSS Pager Template (`Modules\ThemeMng\Views\pager\tailwind.php`)
 *
 * Dual-Engine visual and behavioral pagination template for CI4 `PagerRenderer`:
 * - Always renders First (`<<`), Previous (`<`), `Page X / Y`, Next (`>`), and Last (`>>`) controls.
 * - Uses official `PagerRenderer::hasPreviousPage()`, `getPreviousPage()`, `hasNextPage()`, `getNextPage()`,
 *   `getFirst()`, `getLast()`, `getCurrentPageNumber()`, and `getPageCount()` methods.
 *
 * - Included By : `CodeIgniter\Pager\Pager::links('default', 'tailwind')`
 *
 * @var \CodeIgniter\Pager\PagerRenderer $pager
 * @var \CodeIgniter\View\View $this
 */
$pager->setSurroundCount(2);

$currentPage = max(1, (int) $pager->getCurrentPageNumber());
$totalPages  = max(1, (int) $pager->getPageCount());
$hasPrev     = $currentPage > 1 && $pager->hasPreviousPage();
$hasNext     = $currentPage < $totalPages && $pager->hasNextPage();
?>

<nav aria-label="<?= esc(lang('Pager.pageNavigation'), 'attr') ?>" class="flex items-center gap-1 font-sans">
    <?php if ($hasPrev) : ?>
        <a href="<?= esc($pager->getFirst(), 'attr') ?>" class="btn-icon-outline" title="<?= esc(lang('Pager.first'), 'attr') ?>" aria-label="<?= esc(lang('Pager.first'), 'attr') ?>">
            <i class="pi pi-angle-double-left text-xs"></i>
        </a>
        <a href="<?= esc($pager->getPreviousPage(), 'attr') ?>" class="btn-icon-outline" title="<?= esc(lang('Pager.previous'), 'attr') ?>" aria-label="<?= esc(lang('Pager.previous'), 'attr') ?>">
            <i class="pi pi-angle-left text-xs"></i>
        </a>
    <?php else : ?>
        <button type="button" disabled class="btn-icon-outline opacity-40 cursor-not-allowed" title="<?= esc(lang('Pager.first'), 'attr') ?>" aria-label="<?= esc(lang('Pager.first'), 'attr') ?>">
            <i class="pi pi-angle-double-left text-xs"></i>
        </button>
        <button type="button" disabled class="btn-icon-outline opacity-40 cursor-not-allowed" title="<?= esc(lang('Pager.previous'), 'attr') ?>" aria-label="<?= esc(lang('Pager.previous'), 'attr') ?>">
            <i class="pi pi-angle-left text-xs"></i>
        </button>
    <?php endif ?>

    <span class="px-3 text-xs font-medium text-ld">
        <?= esc(lang('App.pagination.page')) ?> <?= (int) $currentPage ?> / <?= (int) $totalPages ?>
    </span>

    <?php if ($hasNext) : ?>
        <a href="<?= esc($pager->getNextPage(), 'attr') ?>" class="btn-icon-outline" title="<?= esc(lang('Pager.next'), 'attr') ?>" aria-label="<?= esc(lang('Pager.next'), 'attr') ?>">
            <i class="pi pi-angle-right text-xs"></i>
        </a>
        <a href="<?= esc($pager->getLast(), 'attr') ?>" class="btn-icon-outline" title="<?= esc(lang('Pager.last'), 'attr') ?>" aria-label="<?= esc(lang('Pager.last'), 'attr') ?>">
            <i class="pi pi-angle-double-right text-xs"></i>
        </a>
    <?php else : ?>
        <button type="button" disabled class="btn-icon-outline opacity-40 cursor-not-allowed" title="<?= esc(lang('Pager.next'), 'attr') ?>" aria-label="<?= esc(lang('Pager.next'), 'attr') ?>">
            <i class="pi pi-angle-right text-xs"></i>
        </button>
        <button type="button" disabled class="btn-icon-outline opacity-40 cursor-not-allowed" title="<?= esc(lang('Pager.last'), 'attr') ?>" aria-label="<?= esc(lang('Pager.last'), 'attr') ?>">
            <i class="pi pi-angle-double-right text-xs"></i>
        </button>
    <?php endif ?>
</nav>

