<?php
/**
 * Main Layout — Global Page Footer (`layout/footer.php`)
 * - Included By : `Modules\ThemeMng` host layout / tab container
 *
 * @var \CodeIgniter\View\View     $this
 * @var string                     $siteFooter
 * @var list<array<string, mixed>> $legalFooterLinks
 */
?>
<!-- Global Page Footer (Copyright + LegalMng Links) -->
<footer class="mt-8 pt-4 border-t border-ld flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-muted">
    <span><?= esc($siteFooter) ?></span>
    <?php if (! empty($legalFooterLinks)): ?>
        <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1">
            <?php foreach ($legalFooterLinks as $idx => $lItem): ?>
                <?php if ($idx > 0): ?>
                    <span class="text-bordergray dark:text-darkborder">·</span>
                <?php endif; ?>
                <?php
                    $rawFooterHref = trim((string) ($lItem['url'] ?? '/legal/' . ($lItem['slug'] ?? '')));
                    $safeFooterUrl = (str_starts_with($rawFooterHref, '/') && ! str_starts_with($rawFooterHref, '//'))
                        ? site_url(ltrim($rawFooterHref, '/'))
                        : '#';
                ?>
                <a
                    href="<?= esc($safeFooterUrl, 'attr') ?>"
                    class="hover:text-primary font-medium transition-colors"
                ><?= esc((string) ($lItem['title'] ?? '')) ?></a>
            <?php endforeach; ?>
            <?php
                $cookieBtnLabel = lang('LegalMng.cookie_footer_link');
                if ($cookieBtnLabel === 'LegalMng.cookie_footer_link') {
                    $cookieBtnLabel = lang('App.header.cookie_preferences');
                }
            ?>
            <span class="text-bordergray dark:text-darkborder">·</span>
            <button
                type="button"
                onclick="return window.openCi4CookiePrefsModal ? window.openCi4CookiePrefsModal() : false"
                class="hover:text-primary font-medium transition-colors cursor-pointer"
            ><?= esc($cookieBtnLabel) ?></button>
        </div>
    <?php endif; ?>
</footer>
