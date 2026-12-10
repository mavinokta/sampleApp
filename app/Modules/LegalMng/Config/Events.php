<?php

declare(strict_types=1);

namespace Modules\LegalMng\Config;

use CodeIgniter\Events\Events;
use Config\Database;
use Modules\LegalMng\Database\Seeds\LegalInitSeeder;
use Modules\LegalMng\Libraries\LegalRenderer;
use Modules\LegalMng\Models\LegalPageModel;
use Modules\ModuleMng\Libraries\ModuleManager;

/**
 * LegalMng Module Official CodeIgniter 4 Event Listeners (`app/Modules/LegalMng/Config/Events.php`).
 *
 * Operates under the Zero-Hook principle without modifying business modules (`Biblio`, `Rx`, `Medlax`, `Sample`, `Yxl`):
 * 1. `module.sql_synced`: Seeds the 4 core legal pages (`about`, `kvkk`, `terms`, `privacy`) when `legalmng` is synchronized.
 * 2. `landing.rendered`: Injects footer legal links, cookie preferences modal, and cookie banner into landing footers.
 * 3. `auth.register_form`: Injects dynamic `show_in_register` privacy notices, consent checkbox, and marketing opt-in into `/register`.
 * 4. `auth.footer`: Injects legal links, cookie preferences modal, and cookie banner into auth footers.
 * 5. `layout.head_state`: Supplies global footer legal links to administration layouts (`layout/tailwind.php` & `AdminLayout.vue`).
 * 6. `register` (Official CodeIgniter Shield event): Records accepted legal slugs, marketing opt-in, and IP address in `activity_logs`.
 * 7. `system.cache_cleared`: Flushes resolved legal link, policy, and imprint caches when system caches are cleared.
 */
Events::on('module.sql_synced', static function (string $moduleKey): void {
    if (! class_exists(ModuleManager::class) || ! ModuleManager::isInstalled('legalmng') || ! LegalRenderer::isEnabled()) {
        return;
    }

    if ($moduleKey !== 'legalmng') {
        return;
    }

    try {
        Database::seeder()->call(LegalInitSeeder::class);
    } catch (\Throwable $e) {
        log_message('error', '[LegalMng] Seeder execution during module.sql_synced failed: ' . $e->getMessage());
    }
});

Events::on('landing.rendered', static function (\ArrayObject $payload): void {
    if (! class_exists(ModuleManager::class) || ! ModuleManager::isInstalled('legalmng') || ! LegalRenderer::isEnabled()) {
        return;
    }

    LegalRenderer::injectIntoLandingPayload($payload);
});

Events::on('auth.register_form', static function (\ArrayObject $payload): void {
    if (! class_exists(ModuleManager::class) || ! ModuleManager::isInstalled('legalmng') || ! LegalRenderer::isEnabled()) {
        return;
    }

    LegalRenderer::injectIntoRegisterForm($payload);
});

Events::on('auth.footer', static function (\ArrayObject $payload): void {
    if (! class_exists(ModuleManager::class) || ! ModuleManager::isInstalled('legalmng') || ! LegalRenderer::isEnabled()) {
        return;
    }

    LegalRenderer::injectIntoAuthFooter($payload);
});

Events::on('layout.head_state', static function (\ArrayObject $payload): void {
    if (! class_exists(ModuleManager::class) || ! ModuleManager::isInstalled('legalmng') || ! LegalRenderer::isEnabled()) {
        return;
    }

    LegalRenderer::populateLayoutHeadState($payload);
});

Events::on('register', static function (mixed $user): void {
    if (is_cli()) {
        return;
    }

    if (! class_exists(ModuleManager::class) || ! ModuleManager::isInstalled('legalmng') || ! LegalRenderer::isEnabled()) {
        return;
    }

    try {
        $req                 = service('request');
        $ipAddr              = method_exists($req, 'getIPAddress') ? (string) ($req->getIPAddress() ?: '127.0.0.1') : '127.0.0.1';
        $userId              = is_object($user) && isset($user->id) ? (int) $user->id : 0;
        $termsAccepted       = method_exists($req, 'getPost') && (string) $req->getPost('accept_legal_terms') === '1';
        $hasMarketingConsent = method_exists($req, 'getPost') && (string) $req->getPost('accept_marketing_etk') === '1';

        if ($userId > 0) {
            try {
                service('settings')->set('LegalMng.userMarketingConsent', $hasMarketingConsent ? 1 : 0, 'user:' . $userId);
            } catch (\Throwable $e) {
                log_message('error', '[LegalMng] Failed persisting user marketing consent: ' . $e->getMessage());
            }
        }

        if (! $termsAccepted && ! $hasMarketingConsent) {
            return;
        }

        $model         = new LegalPageModel();
        $acceptedSlugs = $termsAccepted
            ? array_values(array_map(
                static fn (array $page): string => (string) ($page['slug'] ?? ''),
                $model->getRegisterConsentPages(LegalRenderer::resolveLocale())
            ))
            : [];

        $model->recordRegistrationConsent($userId, $ipAddr, $hasMarketingConsent, $termsAccepted, $acceptedSlugs);
    } catch (\Throwable $e) {
        log_message('error', '[LegalMng] Registration consent event failed: ' . $e->getMessage());
    }
});

Events::on('system.cache_cleared', static function (): void {
    LegalPageModel::clearResolvedCache();
});
