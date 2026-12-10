<?php

declare(strict_types=1);

namespace Modules\UserMng\Config;

use CodeIgniter\Events\Events;
use Modules\UserMng\Handlers\UserCreatedHandler;

/**
 * UserMng Module Official CodeIgniter 4 Event Listeners (`app/Modules/UserMng/Config/Events.php`).
 *
 * Listens to the CodeIgniter Shield `register` event and automatically creates
 * a corresponding profile record for newly registered users.
 */
Events::on('register', static function (mixed $user): void {
    if (class_exists(\Modules\ModuleMng\Libraries\ModuleManager::class)
        && ! \Modules\ModuleMng\Libraries\ModuleManager::isInstalled('usermng')) {
        return;
    }

    UserCreatedHandler::handle($user);
});
