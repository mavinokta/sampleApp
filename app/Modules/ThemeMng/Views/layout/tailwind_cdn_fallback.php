<?php
/**
 * ThemeMng — View Template (`layout/tailwind_cdn_fallback.php`)
 *
 * Provides official Tailwind CSS v4 Browser CDN (`@tailwindcss/browser@4`), PrimeIcons v8.0.2 CDN,
 * and TailwindAdmin (`https://tailwind-admin.com`) design token / utility fallback definitions
 * when compiled Vite CSS assets are not built yet.
 *
 * - Included By : `Modules\ThemeMng\Views\layout\head_assets`, auth, error, and landing templates
 *
 * @var \CodeIgniter\View\View $this
 */
?>
    <!-- Tailwind CSS v4 Browser & PrimeIcons CDN Fallback (Loaded only when Vite CSS is not built yet) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/primeicons@8.0.2/primeicons.css" integrity="sha384-DAHPN4EswgtmFVKsZVOMNEkuoxH+fQGqsQW7kMLm5ulr1fFsbBcBQTMptgc5fgJ+" crossorigin="anonymous">
    <script <?= csp_script_nonce() ?>>
        (function() {
            const tag = 'st' + 'yle';
            const el = document.createElement(tag);
            el.setAttribute('type', 'text/tailwindcss');
            el.textContent = [
                '@custom-variant dark (&:is(.dark *));',
                ':root, html[data-color-theme="Blue_Theme"] { --primary: #5D87FF; --secondary: #49BEFF; }',
                'html[data-color-theme="Aqua_Theme"] { --primary: #0074BA; --secondary: #47D7BC; }',
                'html[data-color-theme="Purple_Theme"] { --primary: #763EBD; --secondary: #95CFD5; }',
                'html[data-color-theme="Green_Theme"] { --primary: #0A7EA4; --secondary: #CCDA4E; }',
                'html[data-color-theme="Cyan_Theme"] { --primary: #01C0C8; --secondary: #FB9678; }',
                'html[data-color-theme="Orange_Theme"] { --primary: #FA896B; --secondary: #0074BA; }',
                ':root, html[data-color-theme] {',
                '  --theme-font: "DM Sans", "Outfit", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;',
                '  --theme-shadow-md: rgba(145, 158, 171, 0.2) 0px 0px 2px 0px, rgba(145, 158, 171, 0.12) 0px 12px 24px -4px;',
                '  --theme-shadow-sm: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);',
                '  --theme-shadow-dark-md: rgba(145, 158, 171, 0.3) 0px 0px 2px 0px, rgba(145, 158, 171, 0.02) 0px 12px 24px -4px;',
                '  --theme-radius-sm: 4px;',
                '  --theme-radius-md: 7px;',
                '  --primary-emphasis: color-mix(in oklab, var(--primary) 82%, black);',
                '  --lightprimary: color-mix(in oklab, var(--primary) 13%, transparent);',
                '  --darkprimary: color-mix(in oklab, var(--primary) 22%, transparent);',
                '  --secondary-emphasis: color-mix(in oklab, var(--secondary) 82%, black);',
                '  --lightsecondary: color-mix(in oklab, var(--secondary) 13%, transparent);',
                '  --darksecondary: color-mix(in oklab, var(--secondary) 22%, transparent);',
                '  --info: oklch(68.98% 0.165 257.10); --lightinfo: oklch(96.13% 0.017 256.28); --darkinfo: oklch(34.05% 0.082 264.13);',
                '  --success: oklch(64.50% 0.155 162.50); --success-emphasis: oklch(56.00% 0.140 162.50); --lightsuccess: oklch(95.50% 0.032 165.00); --darksuccess: oklch(33.68% 0.044 224.24);',
                '  --warning: oklch(76.50% 0.165 74.03); --warning-emphasis: oklch(67.00% 0.150 74.27); --lightwarning: oklch(97.29% 0.023 82.12); --darkwarning: oklch(36.49% 0.037 61.35);',
                '  --error: oklch(63.68% 0.207 25.33); --error-emphasis: oklch(55.50% 0.185 25.33); --lighterror: oklch(95.74% 0.019 38.15); --darkerror: oklch(34.83% 0.042 350.24);',
                '  --white: #ffffff; --dark: oklch(26.43% 0.0345 262.71);',
                '  --border: oklch(92.03% 0.015 260.73); --bordergray: oklch(88.50% 0.018 260.73); --darkborder: oklch(36.67% 0.041 262.29);',
                '  --link: oklch(32.70% 0.035 260.11); --bodytext: oklch(52.16% 0.047 260.80); --darklink: oklch(72.00% 0.035 258.74);',
                '  --lightgray: oklch(97.80% 0.004 247.88); --darkgray: oklch(40.00% 0.045 259.98);',
                '}',
                '@theme {',
                '  --font-sans: var(--theme-font); --font-outfit: var(--theme-font); --font-dmsans: var(--theme-font);',
                '  --font-mono: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;',
                '  --shadow-md: var(--theme-shadow-md); --shadow-sm: var(--theme-shadow-sm); --shadow-dark-md: var(--theme-shadow-dark-md);',
                '  --radius-sm: var(--theme-radius-sm); --radius-md: var(--theme-radius-md);',
                '  --z-index-1: 1; --z-index-9: 9; --z-index-99: 99; --z-index-999: 999; --z-index-9999: 9999;',
                '  --color-white: var(--white); --color-black: #101828;',
                '  --color-primary: var(--primary); --color-primaryemphasis: var(--primary-emphasis); --color-lightprimary: var(--lightprimary); --color-darkprimary: var(--darkprimary);',
                '  --color-secondary: var(--secondary); --color-secondaryemphasis: var(--secondary-emphasis); --color-lightsecondary: var(--lightsecondary); --color-darksecondary: var(--darksecondary);',
                '  --color-info: var(--info); --color-lightinfo: var(--lightinfo); --color-darkinfo: var(--darkinfo);',
                '  --color-success: var(--success); --color-successemphasis: var(--success-emphasis); --color-lightsuccess: var(--lightsuccess); --color-darksuccess: var(--darksuccess);',
                '  --color-warning: var(--warning); --color-warningemphasis: var(--warning-emphasis); --color-lightwarning: var(--lightwarning); --color-darkwarning: var(--darkwarning);',
                '  --color-error: var(--error); --color-erroremphasis: var(--error-emphasis); --color-lighterror: var(--lighterror); --color-darkerror: var(--darkerror);',
                '  --color-dark: var(--dark); --color-border: var(--border); --color-bordergray: var(--bordergray); --color-darkborder: var(--darkborder);',
                '  --color-link: var(--link); --color-bodytext: var(--bodytext); --color-muted: var(--bodytext); --color-darklink: var(--darklink); --color-lightgray: var(--lightgray); --color-darkgray: var(--darkgray);',
                '}',
                '[x-cloak] { display: none !important; }',
                '@utility card { @apply rounded-md border border-border bg-white shadow-md relative w-full break-words dark:border-darkborder dark:bg-dark dark:shadow-dark-md; }',
                '@utility card-body { @apply p-5 sm:p-6; }',
                '@utility card-header { @apply px-5 py-4 sm:px-6 sm:py-5 border-b border-border dark:border-darkborder flex items-center justify-between gap-3; }',
                '@utility card-title { @apply text-lg font-semibold text-dark dark:text-white; }',
                '@utility card-subtitle { @apply text-sm text-bodytext dark:text-darklink font-normal; }',
                '@utility page-header { @apply flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between; }',
                '@utility page-title { @apply text-xl font-semibold text-dark dark:text-white flex items-center gap-3; }',
                '@utility page-subtitle { @apply text-xs text-bodytext dark:text-darklink mt-1; }',
                '@utility breadcrumb { @apply flex flex-wrap items-center gap-1.5 text-xs text-bodytext dark:text-darklink mt-1; }',
                '@utility breadcrumb-link { @apply hover:text-primary transition-colors; }',
                '@utility section-header { @apply flex items-center justify-between gap-3 pb-3 border-b border-border dark:border-darkborder; }',
                '@utility section-title { @apply text-sm font-bold text-dark dark:text-white; }',
                '@utility section-subtitle { @apply text-xs text-bodytext dark:text-darklink mt-0.5; }',
                '@utility section-icon-box { @apply w-9 h-9 rounded-md bg-lightprimary dark:bg-darkprimary text-primary border border-primary/20 flex items-center justify-center shrink-0; }',
                '@utility section-icon-box-error { @apply w-9 h-9 rounded-md bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error border border-error/30 flex items-center justify-center shrink-0; }',
                '@utility alert-success { @apply flex items-start gap-3 p-4 rounded-md bg-lightsuccess dark:bg-darksuccess border border-success/30 text-successemphasis dark:text-success text-sm; }',
                '@utility alert-error { @apply flex items-start gap-3 p-4 rounded-md bg-lighterror dark:bg-darkerror border border-error/30 text-erroremphasis dark:text-error text-sm; }',
                '@utility alert-warning { @apply flex items-start gap-3 p-4 rounded-md bg-lightwarning dark:bg-darkwarning border border-warning/30 text-warningemphasis dark:text-warning text-sm; }',
                '@utility alert-info { @apply flex items-start gap-3 p-4 rounded-md bg-lightinfo dark:bg-darkinfo border border-info/30 text-info text-sm; }',
                '@utility tab-bar { @apply p-1.5 rounded-md border border-border dark:border-darkborder bg-white dark:bg-dark shadow-xs flex flex-wrap items-center gap-1.5; }',
                '@utility tab-item { @apply px-4 py-2.5 rounded-md text-xs sm:text-sm font-medium border border-l-[3px] border-transparent text-bodytext dark:text-darklink hover:text-dark dark:hover:text-white hover:bg-lightgray dark:hover:bg-darkgray/60 transition-all flex items-center gap-2 cursor-pointer; }',
                '@utility tab-item-active { @apply bg-lightprimary dark:bg-darkprimary text-primary font-bold shadow-xs border-primary/30 dark:border-primary/40; border-left-color: var(--primary); }',
                '@utility sub-tab-bar { @apply p-1 rounded-md border border-border dark:border-darkborder bg-lightgray/60 dark:bg-darkgray/40 flex flex-wrap items-center gap-1; }',
                '@utility sub-tab-item { @apply px-3.5 py-2 rounded-md text-xs font-medium border border-l-[3px] border-transparent text-bodytext dark:text-darklink hover:text-dark dark:hover:text-white transition-all flex items-center gap-1.5 cursor-pointer; }',
                '@utility sub-tab-item-active { @apply bg-lightsecondary dark:bg-darksecondary text-secondaryemphasis dark:text-secondary font-bold shadow-2xs border-secondary/35; border-left-color: var(--secondary); }',
                '@utility form-error { @apply mt-1.5 text-xs text-error; }',
                '@utility form-actions { @apply flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-3 pt-4 border-t border-border dark:border-darkborder; }',
                '@utility toggle-track { @apply relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-hidden; }',
                '@utility toggle-thumb { @apply pointer-events-none inline-block h-5 w-5 rounded-full bg-white shadow ring-0 transition-all duration-200 ease-in-out; }',
                '@utility border-ld { @apply border-border dark:border-darkborder; }',
                '@utility text-ld { @apply text-dark dark:text-white; }',
                '@utility text-muted { @apply text-bodytext dark:text-darklink; }',
                '@utility bg-hover { @apply hover:bg-lightprimary dark:hover:bg-darkprimary; }',
                '@utility btn { @apply inline-flex items-center justify-center gap-2 rounded-md bg-primary hover:bg-primaryemphasis text-white text-sm py-2 px-4 font-medium shadow-sm transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed; }',
                '@utility btn-outline { @apply inline-flex items-center justify-center gap-2 rounded-md bg-transparent border border-bordergray dark:border-darkborder text-link dark:text-darklink text-sm py-2 px-3.5 hover:bg-lightgray dark:hover:bg-darkgray/30 font-medium transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed; }',
                '@utility btn-error { @apply inline-flex items-center justify-center gap-2 rounded-md bg-error hover:bg-erroremphasis text-white text-sm py-2 px-4 font-medium shadow-sm transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed; }',
                '@utility btn-sm { @apply inline-flex items-center justify-center gap-1.5 rounded-md bg-primary hover:bg-primaryemphasis text-white text-xs py-1.5 px-3 font-medium shadow-sm transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed; }',
                '@utility btn-outline-sm { @apply inline-flex items-center justify-center gap-1.5 rounded-md bg-transparent border border-bordergray dark:border-darkborder text-link dark:text-darklink text-xs py-1.5 px-3 hover:bg-lightgray dark:hover:bg-darkgray/30 font-medium transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed; }',
                '@utility btn-icon-outline { @apply inline-flex items-center justify-center w-8 h-8 rounded-md border border-border dark:border-darkborder text-dark dark:text-white hover:bg-lightprimary dark:hover:bg-darkprimary hover:text-primary disabled:opacity-40 disabled:cursor-not-allowed transition-colors cursor-pointer; }',
                '@utility form-label { @apply mb-1.5 block text-xs font-semibold text-link dark:text-darklink; }',
                '@utility form-control { @apply rounded-md border border-bordergray dark:border-darkborder bg-white dark:bg-dark text-link dark:text-white w-full text-sm py-2 px-3 focus:border-primary focus:outline-hidden focus:ring-2 focus:ring-primary/20 transition-colors; }',
                '@utility form-select { @apply rounded-md border border-bordergray dark:border-darkborder bg-white dark:bg-dark text-link dark:text-white w-full text-sm py-2 px-3 focus:border-primary focus:outline-hidden focus:ring-2 focus:ring-primary/20 transition-colors cursor-pointer; }',
                '@utility form-check-input { @apply h-4 w-4 rounded border border-bordergray dark:border-darkborder text-primary focus:ring-2 focus:ring-primary/20 cursor-pointer; }',
                '@utility badge-md { @apply inline-flex items-center gap-1.5 rounded-md text-xs px-2.5 py-1 font-semibold bg-lightprimary text-primary dark:bg-darkprimary; }',
                '@utility badge-primary { @apply inline-flex items-center gap-1.5 rounded-md text-xs px-2.5 py-1 font-semibold bg-lightprimary text-primary dark:bg-darkprimary; }',
                '@utility badge-pill-primary { @apply inline-flex items-center justify-center px-1.5 py-0.5 rounded-full text-xs font-semibold bg-primary text-white; }',
                '@utility badge-secondary { @apply inline-flex items-center gap-1.5 rounded-md text-xs px-2.5 py-1 font-semibold bg-lightsecondary text-secondary dark:bg-darksecondary; }',
                '@utility badge-success { @apply inline-flex items-center gap-1.5 rounded-md text-xs px-2.5 py-1 font-semibold bg-lightsuccess text-successemphasis dark:bg-darksuccess dark:text-success; }',
                '@utility badge-warning { @apply inline-flex items-center gap-1.5 rounded-md text-xs px-2.5 py-1 font-semibold bg-lightwarning text-warningemphasis dark:bg-darkwarning dark:text-warning; }',
                '@utility badge-error { @apply inline-flex items-center gap-1.5 rounded-md text-xs px-2.5 py-1 font-semibold bg-lighterror text-erroremphasis dark:bg-darkerror dark:text-error; }',
                '@utility badge-info { @apply inline-flex items-center gap-1.5 rounded-md text-xs px-2.5 py-1 font-semibold bg-lightinfo text-info dark:bg-darkinfo dark:text-info; }',
                '@utility badge-neutral { @apply inline-flex items-center gap-1.5 rounded-md text-xs px-2.5 py-1 font-semibold bg-lightgray text-bodytext dark:bg-darkgray/40 dark:text-darklink; }',
                '@utility table-header-row { @apply border-b border-border dark:border-darkborder bg-lightgray dark:bg-darkgray/30 text-xs uppercase font-semibold text-bodytext dark:text-darklink; }',
                '@utility table-row { @apply hover:bg-lightgray/50 dark:hover:bg-darkgray/30 transition-colors; }',
                '@utility table-actions { @apply inline-flex items-center justify-end gap-1.5; }',
                '@utility empty-state { @apply py-10 text-center text-xs text-bodytext dark:text-darklink space-y-1.5; }',
                '@utility modal-backdrop { @apply fixed inset-0 z-9999 flex items-center justify-center p-4 bg-dark/70 backdrop-blur-xs; }',
                '@utility modal-card { @apply bg-white dark:bg-dark border border-border dark:border-darkborder rounded-md w-full p-6 shadow-md dark:shadow-dark-md space-y-4; }'
            ].join('\n');
            document.head.appendChild(el);
        })();
    </script>
    <script <?= csp_script_nonce() ?> src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4.1.11/dist/index.global.js" integrity="sha384-XXN6/S6yXj8EpXnBTw3JGR9ZM+hixGxFCLYn0FHtg9cWh0ziKmAgTPEhecbCDOmj" crossorigin="anonymous"></script>
