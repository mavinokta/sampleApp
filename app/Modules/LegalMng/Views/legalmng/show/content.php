<?php
/**
 * LegalMng — Vue 3 SSR Bridge (`legalmng/show/content.php`)
 *
 * - Included By : `Modules\LegalMng\Views\legalmng\show\index` (`frontend_engine === 'vue'`)
 * - Hydrates    : `Modules\LegalMng` Vue 3 SPA component
 *
 * @var \CodeIgniter\View\View      $this
 * @var string|null                   $siteTitle
 * @var string|null                   $activeLang
 * @var list<array<string, mixed>>|null $pages
 * @var array<string, mixed>|null     $currentPage
 * @var bool|null                     $canManage
 */
?>
<script <?= csp_script_nonce() ?>>
    window.vueComponent = 'LegalView';
    window.__LEGAL_PUBLIC_STATE__ = <?= json_encode([
        'siteTitle'   => $siteTitle ?? lang('App.fallback_brand.title'),
        'activeLang'  => $activeLang ?? 'tr',
        'pages'       => $pages ?? [],
        'currentPage' => $currentPage ?? null,
        'canManage'   => $canManage ?? false,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
</script>
<div id="vue-page-data" data-component="LegalView" class="hidden"></div>
