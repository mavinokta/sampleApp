<?php

declare(strict_types=1);

namespace Modules\ThemeMng\Config;

use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\IncomingRequest;
use Modules\ThemeMng\Libraries\LayoutViewData;
use Modules\ThemeMng\Libraries\PublicLayoutContextLibrary;
use Modules\ThemeMng\Libraries\ThemeVueTranslationLibrary;

/**
 * ThemeMng Module Official CodeIgniter 4 Event Listeners (`app/Modules/ThemeMng/Config/Events.php`).
 *
 * Zero-Build Dual-Engine Fallback (`X-Hybrid-Html-Fallback: 1`):
 * When an authenticated user in Vue 3 SPA mode navigates to a module view that has not yet
 * been bundled by Vite (`npm run build`), `ZeroBuildHtmlFallback.vue` requests that URL in the
 * background with the `X-Hybrid-Html-Fallback: 1` header. When `html` is allowed by Site
 * Settings, `LayoutViewData` temporarily switches the active request engine to `html` without
 * permanently altering session state if an error/404 occurs, and restores it cleanly.
 */
Events::on('post_system', [LayoutViewData::class, 'restoreHybridFallback']);
Events::on('system.cache_cleared', [PublicLayoutContextLibrary::class, 'clearCache']);
Events::on('system.cache_cleared', [ThemeVueTranslationLibrary::class, 'clearCache']);

Events::on('post_controller_constructor', static function (): void {
    $request = service('request');
    if (! ($request instanceof IncomingRequest) || $request->getHeaderLine('X-Hybrid-Html-Fallback') !== '1') {
        return;
    }

    if (! function_exists('auth') || ! auth('session')->loggedIn()) {
        return;
    }

    if (LayoutViewData::resolveActiveEngine() !== 'vue') {
        return;
    }

    $supportedEngines = (array) (setting('Site.supportedEngines') ?? ['html', 'vue']);
    if (! in_array('html', $supportedEngines, true)) {
        return;
    }

    LayoutViewData::activateHybridFallback();
});
