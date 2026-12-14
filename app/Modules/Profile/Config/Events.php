<?php

declare(strict_types=1);

namespace Modules\Profile\Config;

use CodeIgniter\Events\Events;
use Modules\Profile\Libraries\UserDeviceTracker;

/**
 * Profile Module Official CodeIgniter 4 Event Listeners (`app/Modules/Profile/Config/Events.php`).
 *
 * 1. `post_controller_constructor`: Captures `_ci4_device_id` in memory before Shield `Session::logout()` wipes `$_SESSION`.
 * 2. `login` (CodeIgniter Shield event): Records the browser/device signing in.
 * 3. `logout` (CodeIgniter Shield event): Removes the signing-out device from the active device list.
 *
 * Per-request remote revocation enforcement is executed before controllers by `DeviceSessionFilter`.
 */
Events::on('post_controller_constructor', [UserDeviceTracker::class, 'capturePreLogoutDevice']);

Events::on('login', static function (mixed $user): void {
    try {
        $userId = is_object($user) && isset($user->id) ? (int) $user->id : (int) (auth()->id() ?? 0);
        if ($userId > 0) {
            UserDeviceTracker::verifyAndTouchCurrentDevice($userId, true);
        }
    } catch (\Throwable $e) {
    }
});

Events::on('logout', static function (mixed $user): void {
    try {
        $userId = is_object($user) && isset($user->id) ? (int) $user->id : 0;
        if ($userId > 0) {
            UserDeviceTracker::removeCurrentDeviceOnLogout($userId);
        }
    } catch (\Throwable $e) {
    }
});
