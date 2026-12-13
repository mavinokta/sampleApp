<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Config;

use CodeIgniter\Events\Events;
use Modules\ModuleMng\Libraries\ModuleManager;

/**
 * ModuleMng Event Listeners (`app/Modules/ModuleMng/Config/Events.php`).
 *
 * Subscribes ModuleMng's discovery and metadata caches to core system events so
 * external cache flushes automatically invalidate in-process and file-backed module caches.
 */
Events::on('system.cache_cleared', static function (): void {
    ModuleManager::clearCache();
});
