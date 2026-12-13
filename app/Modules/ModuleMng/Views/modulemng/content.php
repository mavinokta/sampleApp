<?php
/**
 * ModuleMng — Vue 3 SSR Bridge (`modulemng/content.php`)
 *
 * - Included By : `Modules\ModuleMng\Views\modulemng\index` (`frontend_engine === 'vue'`)
 * - Hydrates    : `Modules\ModuleMng` Vue 3 MPA component
 *
 * @var \CodeIgniter\View\View           $this
 * @var list<array<string, mixed>>         $landingOptions
 * @var array<int|string, mixed>         $installedModules
 * @var array<int, array<string, mixed>> $moduleSettingsTabs
 * @var list<array<string, mixed>>|null  $auditHistory
 * @var bool|null                        $canAction
 * @var bool|null                        $canViewDetails
 * @var bool|null                        $isSuperadmin
 * @var bool|null                        $canAccessAuditMng
 * @var bool|null                        $canAccessMenuMng
 * @var bool|null                        $canAccessRoleMng
 * @var bool|null                        $canAccessUserMng
 */
$modulemngPayload = [
    'landingOptions'     => $landingOptions ?? [],
    'installedModules'   => $installedModules ?? [],
    'moduleSettingsTabs' => $moduleSettingsTabs ?? [],
    'auditHistory'       => $auditHistory ?? [],
    'canAction'          => ! empty($canAction),
    'canViewDetails'     => ! empty($canViewDetails),
    'isSuperadmin'       => ! empty($isSuperadmin),
    'canAccessAuditMng'  => ! empty($canAccessAuditMng),
    'canAccessMenuMng'   => ! empty($canAccessMenuMng),
    'canAccessRoleMng'   => ! empty($canAccessRoleMng),
    'canAccessUserMng'   => ! empty($canAccessUserMng),
    'baseUrl'            => rtrim(site_url(), '/'),
    'flash'              => [
        'message' => (string) (session()->getFlashdata('message') ?? ''),
        'error'   => (string) (session()->getFlashdata('error') ?? ''),
    ],
    'csrfName'           => csrf_token(),
    'csrfHeader'         => csrf_header(),
    'csrfHash'           => csrf_hash(),
];
$encodedPayload = json_encode($modulemngPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<div id="modulemng-init-state" class="hidden" data-payload="<?= esc($encodedPayload, 'attr') ?>"></div>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'modulemng';
    window.vuePage = 'list';
    window.vueComponent = 'ModuleMngView';
    window.vueData = <?= $encodedPayload ?>;
</script>
