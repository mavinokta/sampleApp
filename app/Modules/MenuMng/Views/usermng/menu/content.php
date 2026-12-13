<?php
/**
 * MenuMng — Vue 3 SSR Bridge (`usermng/menu/content.php`)
 *
 * - Included By : `Modules\MenuMng\Views\usermng\menu\index` (`frontend_engine === 'vue'`)
 * - Hydrates    : `Modules\MenuMng` Vue 3 MPA component
 *
 * @var \CodeIgniter\View\View           $this
 * @var bool|null                        $canAction
 * @var bool|null                        $canViewDetails
 * @var list<array<string, mixed>>|null  $menuTree
 * @var list<array<string, mixed>>|null  $headers
 * @var list<array<string, mixed>>|null  $languages
 * @var list<array<string, mixed>>|null  $allPermissions
 * @var list<array<string, mixed>>|null  $availableIcons
 * @var array<string, mixed>|null        $controllerRoutesMap
 * @var list<array<string, mixed>>|null  $auditLogs
 */
$menumngPayload = [
    'canAction'           => ! empty($canAction),
    'canViewDetails'      => ! empty($canViewDetails) || ! empty($canAction),
    'menuTree'            => $menuTree ?? [],
    'headers'             => $headers ?? [],
    'languages'           => $languages ?? [],
    'allPermissions'      => $allPermissions ?? [],
    'availableIcons'      => $availableIcons ?? [],
    'controllerRoutesMap' => $controllerRoutesMap ?? [],
    'auditLogs'           => $auditLogs ?? [],
    'csrfName'            => csrf_token(),
    'csrfHash'            => csrf_hash(),
    'flash'               => [
        'error'   => (string) (session()->getFlashdata('error') ?? ''),
        'success' => (string) (session()->getFlashdata('success') ?? ''),
    ],
];
$encodedPayload = json_encode($menumngPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<div id="menumng-init-state" class="hidden" data-payload="<?= esc($encodedPayload, 'attr') ?>"></div>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'menumng';
    window.vuePage = 'list';
    window.vueComponent = 'UserMngMenu';
    window.vueData = <?= $encodedPayload ?>;
</script>
