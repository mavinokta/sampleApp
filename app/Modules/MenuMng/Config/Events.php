<?php

declare(strict_types=1);

use CodeIgniter\Events\Events;
use Modules\MenuMng\Models\MenuModel;

/**
 * MenuMng Module Events (`app/Modules/MenuMng/Config/Events.php`).
 *
 * Clears in-memory and file-backed menu/language caches whenever the global
 * `system.cache_cleared` event is triggered.
 */
Events::on('system.cache_cleared', static function (): void {
    if (class_exists(MenuModel::class)) {
        MenuModel::clearCache();
    }
});
