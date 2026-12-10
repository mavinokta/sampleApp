<?php
/**
 * Main Layout — Dynamic Database-Driven Sidebar Navigation (`layout/sidebar.php`)
 * - Included By : `Modules\ThemeMng` host layout / tab container
 *
 * @var \CodeIgniter\View\View                       $this
 * @var list<array<string, mixed>>                 $dynamicMenuGroups
 * @var callable(string): bool                     $isPathActive
 * @var callable(string, string=): string          $mapToPrimeIcon
 * @var callable(string, bool): string             $getGroupBtnClass
 * @var callable(string, bool): string             $getGroupIconClass
 * @var callable(string, bool): string             $getSubItemBtnClass
 * @var callable(string, bool): string             $getSubItemIconClass
 */
?>
<nav class="space-y-1">
    <?php if (! empty($dynamicMenuGroups)): ?>
        <?php foreach ($dynamicMenuGroups as $groupIndex => $group): ?>
            <?php 
                $groupHasActive = false;
                if (! empty($group['items'])) {
                    foreach ($group['items'] as $item) {
                        if ($isPathActive($item['path'] ?? '')) {
                            $groupHasActive = true;
                            break;
                        }
                    }
                } elseif (! empty($group['route_path']) && $isPathActive($group['route_path'])) {
                    $groupHasActive = true;
                }
                $gColor = (string) ($group['color'] ?? 'brand');
            ?>

            <div class="space-y-1">
                <?php if (! empty($group['items'])): ?>
                    <!-- Collapsible Group Header Button (TailwindAdmin Accordion Trigger) -->
                    <button 
                        type="button"
                        @click="toggleGroup(<?= (int) $groupIndex ?>)" 
                        :aria-expanded="Boolean(openGroups[<?= (int) $groupIndex ?>])"
                        class="group w-full flex items-center justify-between px-3 py-2.5 rounded-md text-sm font-medium transition-all duration-200 ease-in-out cursor-pointer <?= esc($getGroupBtnClass($gColor, $groupHasActive), 'attr') ?>"
                    >
                        <div class="flex items-center gap-3 min-w-0">
                            <i class="<?= esc($mapToPrimeIcon($group['icon'] ?? ''), 'attr') ?> text-sm shrink-0 transition-colors duration-200 <?= esc($getGroupIconClass($gColor, $groupHasActive), 'attr') ?>"></i>
                            <span class="truncate"><?= esc($group['title']) ?></span>
                        </div>
                        <i 
                            class="pi pi-chevron-down text-xs transition-all duration-200 shrink-0 <?= $groupHasActive ? 'text-white' : 'text-muted group-hover:text-primary' ?>" 
                            :class="openGroups[<?= (int) $groupIndex ?>] ? 'rotate-180' : ''"
                        ></i>
                    </button>

                    <!-- Collapsible Submenu Child Items (TailwindAdmin Indented Navigation) -->
                    <div 
                        x-show="openGroups[<?= (int) $groupIndex ?>]" 
                        x-transition
                        class="mt-1 space-y-1 ml-3.5 pl-3 border-l border-ld"
                    >
                        <?php foreach ($group['items'] as $item): ?>
                            <?php
                                $itemActive = $isPathActive($item['path'] ?? '');
                                $itemColor  = (string) (($item['color'] ?? '') ?: $gColor);
                            ?>
                            <a 
                                href="<?= esc(site_url($item['path'] ?? '/'), 'attr') ?>" 
                                <?= $itemActive ? 'aria-current="page"' : '' ?>
                                class="group flex items-center gap-3 px-3 py-2 rounded-md text-sm transition-colors duration-200 <?= esc($getSubItemBtnClass($itemColor, $itemActive), 'attr') ?>"
                            >
                                <i class="<?= esc($mapToPrimeIcon($item['icon'] ?? '', 'pi pi-circle'), 'attr') ?> text-xs shrink-0 transition-colors duration-200 <?= esc($getSubItemIconClass($itemColor, $itemActive), 'attr') ?>"></i>
                                <span class="truncate"><?= esc($item['name']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <!-- Single Top-Level Link (TailwindAdmin Nav Item) -->
                    <?php $groupActive = $isPathActive($group['route_path'] ?? '/'); ?>
                    <a 
                        href="<?= esc(site_url($group['route_path'] ?? '/'), 'attr') ?>" 
                        <?= $groupActive ? 'aria-current="page"' : '' ?>
                        class="group flex items-center gap-3 px-3 py-2.5 rounded-md text-sm font-medium transition-all duration-200 ease-in-out <?= esc($getGroupBtnClass($gColor, $groupActive), 'attr') ?>"
                    >
                        <i class="<?= esc($mapToPrimeIcon($group['icon'] ?? ''), 'attr') ?> text-sm shrink-0 transition-colors duration-200 <?= esc($getGroupIconClass($gColor, $groupActive), 'attr') ?>"></i>
                        <span class="truncate"><?= esc($group['title']) ?></span>
                    </a>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <!-- Fallback Navigation if database menu is empty -->
        <?php $fallbackDashActive = $isPathActive('/dashboard'); ?>
        <div>
            <a
                href="<?= esc(site_url('/dashboard'), 'attr') ?>"
                <?= $fallbackDashActive ? 'aria-current="page"' : '' ?>
                class="group flex items-center gap-3 px-3 py-2.5 rounded-md text-sm font-medium transition-all duration-200 ease-in-out <?= esc($getGroupBtnClass('brand', $fallbackDashActive), 'attr') ?>"
            >
                <i class="pi pi-th-large text-sm shrink-0 transition-colors duration-200 <?= esc($getGroupIconClass('brand', $fallbackDashActive), 'attr') ?>"></i>
                <span class="truncate"><?= esc(lang('App.dashboard')) ?></span>
            </a>
        </div>
    <?php endif; ?>
</nav>
