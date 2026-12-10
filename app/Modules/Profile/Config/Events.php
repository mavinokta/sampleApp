<?php

declare(strict_types=1);

namespace Modules\Profile\Config;

use CodeIgniter\Events\Events;
use Modules\Profile\Libraries\UserDeviceTracker;

/**
 * Profile Module Official CodeIgniter 4 Event Listeners (`app/Modules/Profile/Config/Events.php`).
 *
 * 1. `login` (CodeIgniter Shield event): Records the browser/device signing in.
 * 2. `logout` (CodeIgniter Shield event): Removes the signing-out device from the active device list.
 *
 * Per-request remote revocation enforcement is executed before controllers by `DeviceSessionFilter`.
 */
Events::on('login', static function (mixed $user): void {
    if (class_exists(\Modules\ModuleMng\Libraries\ModuleManager::class)
        && ! \Modules\ModuleMng\Libraries\ModuleManager::isInstalled('profile')) {
        return;
    }

    try {
        $userId = is_object($user) && isset($user->id) ? (int) $user->id : (int) (auth()->id() ?? 0);
        if ($userId > 0) {
            UserDeviceTracker::verifyAndTouchCurrentDevice($userId, true);
        }
    } catch (\Throwable $e) {
    }
});

Events::on('logout', static function (mixed $user): void {
    if (class_exists(\Modules\ModuleMng\Libraries\ModuleManager::class)
        && ! \Modules\ModuleMng\Libraries\ModuleManager::isInstalled('profile')) {
        return;
    }

    try {
        $userId = is_object($user) && isset($user->id) ? (int) $user->id : 0;
        $devId  = (string) (session()->get('_ci4_device_id') ?? '');
        if ($userId > 0 && $devId !== '') {
            $map = UserDeviceTracker::getRawDeviceMap($userId);
            if (isset($map[$devId])) {
                unset($map[$devId]);
                UserDeviceTracker::saveRawDeviceMap($userId, $map);
            }
        }
    } catch (\Throwable $e) {
    }
});
