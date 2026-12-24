<?php

declare(strict_types=1);

namespace Modules\Biblio\Config;

use CodeIgniter\Events\Events;
use Modules\Biblio\Libraries\BiblioBookService;

/**
 * Biblio Module Official CodeIgniter 4 Event Listeners (`app/Modules/Biblio/Config/Events.php`).
 *
 * Supplies Biblio public catalog summary and recent books to ThemeMng
 * without hardcoding `BiblioBookService` inside core modules (`MOD-04`).
 */
Events::on('landing.public_context', static function (\ArrayObject $payload): void {
    if (class_exists(\Modules\ModuleMng\Libraries\ModuleManager::class)
        && ! \Modules\ModuleMng\Libraries\ModuleManager::isInstalled('biblio')) {
        return;
    }

    if (class_exists(\Modules\SettingsMng\Libraries\HostProfileLibrary::class)
        && ! \Modules\SettingsMng\Libraries\HostProfileLibrary::isModuleAllowedForHost('biblio')) {
        return;
    }

    $activeLanding = is_array($payload['activeLanding'] ?? null) ? $payload['activeLanding'] : [];
    $key           = (string) ($activeLanding['key'] ?? '');
    $moduleKey     = (string) ($activeLanding['moduleKey'] ?? '');

    if ($key !== 'biblio' && $moduleKey !== 'biblio') {
        return;
    }

    try {
        $enablePublicCatalog = true;
        if (function_exists('setting')) {
            $rawCatalogSetting   = setting('Biblio.enablePublicCatalog');
            $enablePublicCatalog = $rawCatalogSetting === null ? true : (bool) $rawCatalogSetting;
        }
        $payload['enablePublicCatalog'] = $enablePublicCatalog;

        if ($enablePublicCatalog) {
            $publicSummary            = BiblioBookService::getPublicCatalogData();
            $payload['publicSummary'] = $publicSummary;
            $payload['publicBooks']   = (array) ($publicSummary['recentBooks'] ?? []);
        }
    } catch (\Throwable $e) {
        $payload['enablePublicCatalog'] = true;
        $payload['publicSummary']       = [];
        $payload['publicBooks']         = [];
    }
});
