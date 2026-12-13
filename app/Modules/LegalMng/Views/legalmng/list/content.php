<?php
/**
 * LegalMng — Vue 3 SSR Bridge (`legalmng/list/content.php`)
 *
 * - Included By : `Modules\LegalMng\Views\legalmng\list\index` (`frontend_engine === 'vue'`)
 * - Hydrates    : `Modules\LegalMng` Vue 3 SPA component (`LegalMngList`)
 *
 * @var \CodeIgniter\View\View           $this
 * @var list<array<string, mixed>>|null  $legalPages
 * @var array<string, bool>|null         $policySettings
 * @var array<string, string>|null       $companyImprint
 * @var bool|null                        $canAction
 * @var bool|null                        $canView
 * @var bool|null                        $canHostPreview
 */
?>
<script <?= csp_script_nonce() ?>>
    window.vueComponent = 'LegalMngList';
    window.__LEGALMNG_STATE__ = <?= json_encode([
        'legalPages'     => $legalPages ?? [],
        'policySettings' => $policySettings ?? ['requireRegisterConsent' => true, 'showCookieBanner' => true, 'showPanelFooter' => true, 'showMarketingConsent' => true],
        'companyImprint' => $companyImprint ?? ['companyName' => '', 'companyAddress' => '', 'companyEmail' => '', 'companyPhone' => '', 'companyTaxNo' => '', 'companyKep' => ''],
        'canAction'      => $canAction ?? false,
        'canView'        => $canView ?? ($canAction ?? false),
        'canHostPreview' => $canHostPreview ?? true,
        'csrfHash'       => csrf_hash(),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>
<div id="vue-page-data" data-component="LegalMngList" class="hidden"></div>
