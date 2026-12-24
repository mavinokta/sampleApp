<?php
/**
 * Sample List Vue 3 SSR Bridge (`sample/list/content.php`)
 *
 * - Included By : `Modules\Sample\Views\sample\list\index` when `frontend_engine === 'vue'`
 * - Hydrates    : `app/Modules/Sample/Frontend/views/SampleView.vue`
 *
 * @var \CodeIgniter\View\View      $this
 * @var array<string, mixed>|null   $item
 * @var array<string, mixed>|null   $profileAddon
 * @var int|null                    $currentUserId
 * @var bool|null                   $canView
 * @var bool|null                   $canAction
 * @var bool|null                   $canManageUsers
 * @var bool|null                   $showDeveloperBanner
 * @var list<array<string, mixed>>  $activityHistory
 */
$flashSuccess = session()->getFlashdata('success') ?? session()->getFlashdata('message');
$flashError   = session()->getFlashdata('error');
$flashPayload = $flashSuccess
    ? ['status' => 'success', 'message' => $flashSuccess]
    : ($flashError ? ['status' => 'error', 'message' => $flashError] : null);
$jsonFlags    = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'sample';
    window.vuePage = 'list';
    window.vueFlash = <?= json_encode($flashPayload, $jsonFlags) ?>;
    window.sampleCsrf = <?= json_encode(['tokenName' => csrf_token(), 'headerName' => csrf_header(), 'hash' => csrf_hash()], $jsonFlags) ?>;
    window.vueData = <?= json_encode([
        'item'                => $item ?? [],
        'profileAddon'        => $profileAddon ?? [],
        'currentUserId'       => $currentUserId ?? 0,
        'canView'             => (bool) ($canView ?? false),
        'canAction'           => (bool) ($canAction ?? false),
        'canManageUsers'      => (bool) ($canManageUsers ?? false),
        'showDeveloperBanner' => (bool) ($showDeveloperBanner ?? true),
        'activityHistory'     => $activityHistory ?? [],
        'csrfName'            => csrf_token(),
        'csrfHash'            => csrf_hash(),
    ], $jsonFlags) ?>;
</script>
