<?php

declare(strict_types=1);

namespace Modules\UserMng\Config;

use CodeIgniter\Events\Events;
use Modules\UserMng\Handlers\UserCreatedHandler;
use Modules\UserMng\Libraries\UserAccountLifecycleLibrary;

/**
 * UserMng Module Official CodeIgniter 4 Event Listeners (`app/Modules/UserMng/Config/Events.php`).
 *
 * 1. `register` (Shield event): Creates a corresponding profile record for newly registered users.
 * 2. `login` (Shield event): Sanitizes `beforeLoginUrl` session tempdata before `loginRedirect()`
 *    executes, blocking external/malformed redirect URLs (CWE-601 defense-in-depth).
 */
Events::on('register', static function (mixed $user): void {
    if (class_exists(\Modules\ModuleMng\Libraries\ModuleManager::class)
        && ! \Modules\ModuleMng\Libraries\ModuleManager::isInstalled('usermng')) {
        return;
    }

    UserCreatedHandler::handle($user);
});

Events::on('login', static function (mixed $user): void {
    if (is_cli()) {
        return;
    }

    try {
        $session = service('session');
        $rawUrl  = $session->getTempdata('beforeLoginUrl');
        if (is_string($rawUrl) && UserAccountLifecycleLibrary::sanitizeBeforeLoginUrl($rawUrl) === null) {
            $session->removeTempdata('beforeLoginUrl');
            log_message('warning', '[UserMng] Cleared unsafe beforeLoginUrl tempdata during Shield login event.');
        }
    } catch (\Throwable $e) {
        // Never interrupt authentication flow on optional session cleanup
    }
});
