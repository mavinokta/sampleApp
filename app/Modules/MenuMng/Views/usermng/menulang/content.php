<?php
/**
 * MenuMng — Vue 3 SSR Bridge (`usermng/menulang/content.php`)
 *
 * - Included By : `Modules\MenuMng\Views\usermng\menulang\index` (`frontend_engine === 'vue'`)
 * - Hydrates    : `Modules\MenuMng` Vue 3 MPA component
 *
 * @var \CodeIgniter\View\View           $this
 * @var bool|null                        $canAction
 * @var string|null                      $activeLocale
 * @var string|null                      $defaultLanguage
 * @var string|null                      $snapshotHash
 * @var list<array<string, mixed>>|null  $menuTree
 * @var list<array<string, mixed>>|null  $headers
 * @var list<array<string, mixed>>|null  $languages
 * @var list<array<string, mixed>>|null  $allLanguages
 */
$menulangPayload = [
    'canAction'       => ! empty($canAction),
    'activeLocale'    => $activeLocale ?? 'tr',
    'defaultLanguage' => $defaultLanguage ?? 'tr',
    'snapshotHash'    => $snapshotHash ?? '',
    'menuTree'        => $menuTree ?? [],
    'headers'         => $headers ?? [],
    'languages'       => $languages ?? [],
    'allLanguages'    => $allLanguages ?? [],
    'csrfName'        => csrf_token(),
    'csrfHash'        => csrf_hash(),
    'flash'           => [
        'error'   => (string) (session()->getFlashdata('error') ?? ''),
        'success' => (string) (session()->getFlashdata('success') ?? ''),
    ],
];
$encodedPayload = json_encode($menulangPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<div id="menumng-init-state" class="hidden" data-payload="<?= esc($encodedPayload, 'attr') ?>"></div>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'menulangmng';
    window.vuePage = 'list';
    window.vueComponent = 'MenuLangMngList';
    window.vueData = <?= $encodedPayload ?>;
</script>
