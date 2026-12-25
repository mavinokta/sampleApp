<?php
/**
 * ThemeMng — Shared Alpine.js Loader Template (`layout/alpine_script.php`)
 *
 * Serves the self-hosted Vite ES module Alpine.js v3 bundle (`'self'`, zero external CDN)
 * whenever compiled Vite assets exist, falling back to SRI-pinned jsDelivr strictly in
 * non-production zero-build development environments (`A3a`).
 *
 * - Included By : `Modules\ThemeMng\Views\layout\head_assets`, `UserMng\Views\auth\layout`,
 *                 `LegalMng\Views\public\show`, and landing views via `$this->include(..., ['debug' => false])`
 *
 * @var \CodeIgniter\View\View    $this
 * @var array<string, mixed>|null $viteAssets
 */
$resolvedViteAssets = is_array($viteAssets ?? null)
    ? $viteAssets
    : \Modules\ThemeMng\Libraries\LayoutViewData::resolveViteAssets();
$alpineAssetFile = trim((string) ($resolvedViteAssets['alpineJs'] ?? ''));
?>
<?php if ($alpineAssetFile !== ''): ?>
<script <?= csp_script_nonce() ?> type="module" src="<?= esc(base_url("dist/{$alpineAssetFile}"), 'attr') ?>"></script>
<?php elseif (! defined('ENVIRONMENT') || ENVIRONMENT !== 'production'): ?>
<script <?= csp_script_nonce() ?> defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js" integrity="sha384-X9kJyAubVxnP0hcA+AMMs21U445qsnqhnUF8EBlEpP3a42Kh/JwWjlv2ZcvGfphb" crossorigin="anonymous"></script>
<?php endif; ?>
