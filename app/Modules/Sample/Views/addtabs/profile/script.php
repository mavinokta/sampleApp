<?php
/**
 * Sample Profile AddTab (HTML + Alpine.js Engine) Script (`addtabs/profile/script.php`)
 *
 * - Included By : `app/Modules/Sample/Views/addtabs/profile/index.php`
 * - Provides    : `sampleProfileTab(initial)` Alpine.js state factory for the Sample Profile & UserMng tab.
 *
 * @var \CodeIgniter\View\View $this
 * @var array<string, mixed>   $mTab    Tab definition & resolved data from ModuleManager
 * @var array<string, mixed>   $tabData Rich data returned by `SampleTabProfileController::getData()`
 */
$vals = $tabData['values'] ?? ($mTab['values'] ?? []);
$jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
$defaultTabState = [
    'signature' => (string) ($vals['signature'] ?? 'Hello World!'),
    'note'      => (string) ($vals['note'] ?? ''),
];
?>
<script <?= csp_script_nonce() ?>>
/**
 * Alpine.js component factory for the Sample Profile & UserMng tab (`addtabs/profile/index.php`).
 *
 * @param {object} [initial] SSR-hydrated Sample profile values
 * @returns {object} Reactive state for live previewing of the personal greeting signature and note
 */
function sampleProfileTab(initial = <?= json_encode($defaultTabState, $jsonFlags) ?>) {
    return {
        signature: initial.signature ?? 'Hello World!',
        note: initial.note ?? '',
        saving: false
    };
}
</script>
