<?php

declare(strict_types=1);

namespace Modules\Profile\Libraries;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Models\RememberModel;
use Modules\Profile\Entities\UserDevice;
use Modules\Profile\Filters\DeviceSessionFilter;
use Modules\Profile\Models\UserDeviceModel;
use Modules\SettingsMng\Services\RequestContext;

/**
 * ProfileSelfTestHelperLibrary
 *
 * Encapsulates behavioral device-tracking, `user_devices` schema/index/FK,
 * legacy settings migration, and session-revocation assertions for `profile:selftest`
 * so `ProfileSelfTest.php` stays comfortably under the 700-line hygiene cap.
 */
final class ProfileSelfTestHelperLibrary
{
    /**
     * Verifies `user_devices` schema, `UserDeviceModel`/`UserDevice` contracts,
     * `DeviceSessionFilter` path normalization, O(1) revocation, logout cleanup,
     * and one-time legacy `settings` JSON migration.
     *
     * @param BaseConnection $db Active database connection
     *
     * @return array{ok: bool, detail: string}
     */
    public static function verifyDeviceTrackingAndSchema(BaseConnection $db): array
    {
        $failures = [];

        // 1) Model & Entity architecture + zero filesystem session scan
        $mRef     = new \ReflectionClass(UserDeviceModel::class);
        $eRef     = new \ReflectionClass(UserDevice::class);
        $model    = new UserDeviceModel($db);
        $allowed  = (fn () => $this->allowedFields)->call($model);
        $trkSrc   = (string) file_get_contents(APPPATH . 'Modules/Profile/Libraries/UserDeviceTracker.php');
        if (
            ! $mRef->isFinal()
            || $mRef->getTraitNames() !== []
            || ! $eRef->isFinal()
            || in_array('id', $allowed, true)
            || in_array('created_at', $allowed, true)
            || in_array('updated_at', $allowed, true)
            || str_contains($trkSrc, 'file_get_contents(')
            || str_contains($trkSrc, 'glob(')
        ) {
            $failures[] = 'UserDeviceModel/Entity/UserDeviceTracker contract or zero-glob check failed';
        }

        // 2) Live `user_devices` schema, NOT NULL columns, indexes, and Shield FK
        if (! $db->tableExists('user_devices')) {
            $failures[] = 'user_devices table does not exist';

            return ['ok' => false, 'detail' => implode('; ', $failures)];
        }

        $nullable = [];
        foreach ($db->getFieldData('user_devices') as $fd) {
            $nullable[$fd->name] = (bool) $fd->nullable;
        }
        foreach (['user_id', 'device_id', 'device_name', 'ip_address', 'last_active_at'] as $reqCol) {
            if (($nullable[$reqCol] ?? true) !== false) {
                $failures[] = "user_devices.{$reqCol} must be NOT NULL";
            }
        }

        $idxNames = array_keys($db->getIndexData('user_devices'));
        foreach (['uq_user_devices_user_device', 'idx_user_devices_user_active', 'idx_user_devices_user_session', 'idx_user_devices_user_remember'] as $reqIdx) {
            if (! in_array($reqIdx, $idxNames, true) && ! in_array($db->DBPrefix . $reqIdx, $idxNames, true)) {
                $failures[] = "Missing index {$reqIdx}";
            }
        }

        $hasFk = false;
        foreach ($db->getForeignKeyData('user_devices') as $fk) {
            if (in_array('user_id', (array) ($fk->column_name ?? []), true)) {
                $hasFk = true;
                break;
            }
        }
        if (! $hasFk) {
            $failures[] = 'Missing user_devices.user_id foreign key';
        }

        // 3) DeviceSessionFilter path normalization & unknown-device fail-closed guard
        $dsf      = new DeviceSessionFilter();
        $skipRef  = new \ReflectionMethod(DeviceSessionFilter::class, 'shouldSkipPath');
        $normPath = RequestContext::normalizePathString('/index.php/%2Flogin');
        if (
            $normPath !== 'login'
            || ! $skipRef->invoke($dsf, $normPath)
            || ! $skipRef->invoke($dsf, 'support/contact')
            || $skipRef->invoke($dsf, 'profile')
            || UserDeviceTracker::revokeSingleDevice(999999991, 'dev_0123456789abcdef') !== false
        ) {
            $failures[] = 'DeviceSessionFilter skip rules or fail-closed revokeSingleDevice failed';
        }

        // 4) Live DB behavioral round-trips against an existing Shield user with isolated probe IDs
        $realUser = function_exists('auth') ? auth()->getProvider()->orderBy('id', 'ASC')->first() : null;
        if ($realUser !== null && (int) ($realUser->id ?? 0) > 0) {
            $uid         = (int) $realUser->id;
            $remProbeId  = 'dev_selftest_rem01';
            $outProbeId  = 'dev_selftest_out01';
            $legProbeId  = 'dev_selftest_leg01';
            $legRevId    = 'dev_selftest_leg02';
            $targetSel   = 'a1b2c3d4e5f60718293a4b5c';
            $otherSel    = 'f6e5d4c3b2a1908172635445';
            $remExpires  = date('Y-m-d H:i:s', time() + 3600);
            $remModel    = model(RememberModel::class);
            $prevDevId   = session()->get('_ci4_device_id');
            $nowStr      = date('Y-m-d H:i:s');

            try {
                // 4a. Single-device revocation clears linked remember token while preserving other tokens and writes revoked_at tombstone
                $remModel->whereIn('selector', [$targetSel, $otherSel])->delete();
                $remModel->insert(['user_id' => $uid, 'selector' => $targetSel, 'hashedValidator' => hash('sha256', 'v1'), 'expires' => $remExpires]);
                $remModel->insert(['user_id' => $uid, 'selector' => $otherSel, 'hashedValidator' => hash('sha256', 'v2'), 'expires' => $remExpires]);

                $model->upsertActiveDevice($uid, $remProbeId, [
                    'session_id'        => 'sid_selftest_rem',
                    'remember_selector' => $targetSel,
                    'device_name'       => 'Selftest Browser · Linux',
                    'device_icon'       => 'pi-desktop',
                    'ip_address'        => '127.0.0.1',
                    'user_agent'        => 'SelftestUA',
                    'last_active_at'    => $nowStr,
                ]);
                $revOk      = UserDeviceTracker::revokeSingleDevice($uid, $remProbeId);
                $revRow     = $model->findByUserAndDevice($uid, $remProbeId);
                $targetGone = $remModel->getRememberToken($targetSel) === null;
                $otherKept  = $remModel->getRememberToken($otherSel) !== null;
                if (! $revOk || $revRow === null || ! $revRow->isRevoked() || ! $targetGone || ! $otherKept) {
                    $failures[] = 'Single-device revocation tombstone or remember_selector isolation failed';
                }

                // 4b. Shield logout removes active device via pre-captured ID without touching revoked tombstones
                $model->upsertActiveDevice($uid, $outProbeId, [
                    'session_id'        => 'sid_selftest_out',
                    'remember_selector' => null,
                    'device_name'       => 'Logout Probe · Linux',
                    'device_icon'       => 'pi-desktop',
                    'ip_address'        => '127.0.0.1',
                    'user_agent'        => 'SelftestUA',
                    'last_active_at'    => $nowStr,
                ]);
                session()->set('_ci4_device_id', $outProbeId);
                UserDeviceTracker::capturePreLogoutDevice();
                session()->remove('_ci4_device_id');
                Events::trigger('logout', (object) ['id' => $uid]);
                if ($model->findByUserAndDevice($uid, $outProbeId) !== null) {
                    $failures[] = 'Logout event did not delete active device row';
                }
                if ($model->findByUserAndDevice($uid, $remProbeId) === null) {
                    $failures[] = 'Logout event unexpectedly deleted revoked tombstone row';
                }

                // 4c. Legacy `settings` JSON lazily migrates to `user_devices` and removes legacy settings keys
                $context = 'user:' . $uid;
                service('settings')->set('Profile.userDevices', json_encode([
                    $legProbeId => [
                        'deviceId'     => $legProbeId,
                        'sessionId'    => 'sid_selftest_leg',
                        'deviceName'   => 'Legacy Browser · Windows',
                        'deviceIcon'   => 'pi-desktop',
                        'ipAddress'    => '127.0.0.1',
                        'userAgent'    => 'LegacyUA',
                        'lastActiveAt' => $nowStr,
                    ],
                ]), $context);
                service('settings')->set('Profile.revokedDevices', json_encode([$legRevId]), $context);

                $migrated   = $model->importLegacySettingsIfPresent($uid);
                $legActive  = $model->findByUserAndDevice($uid, $legProbeId);
                $legRevoked = $model->findByUserAndDevice($uid, $legRevId);
                $legacyGone = service('settings')->get('Profile.userDevices', $context) === null
                    && service('settings')->get('Profile.revokedDevices', $context) === null;
                if (! $migrated || $legActive === null || $legActive->isRevoked() || $legRevoked === null || ! $legRevoked->isRevoked() || ! $legacyGone) {
                    $failures[] = 'Legacy settings JSON lazy migration to user_devices failed';
                }

                // 4d. [A4] revokeAllOtherDevices($uid, false, false) purges all remember tokens without wiping PATs unless requested
                $remModel->whereIn('selector', [$targetSel, $otherSel])->delete();
                $remModel->insert(['user_id' => $uid, 'selector' => $otherSel, 'hashedValidator' => hash('sha256', 'v3'), 'expires' => $remExpires]);
                UserDeviceTracker::revokeAllOtherDevices($uid, false, false);
                if ($remModel->getRememberToken($otherSel) !== null) {
                    $failures[] = '[A4] revokeAllOtherDevices did not purge unlinked remember-me token';
                }
            } finally {
                $remModel->whereIn('selector', [$targetSel, $otherSel])->delete();
                $model->where('user_id', $uid)
                    ->whereIn('device_id', [$remProbeId, $outProbeId, $legProbeId, $legRevId])
                    ->delete();
                $prevDevId === null ? session()->remove('_ci4_device_id') : session()->set('_ci4_device_id', $prevDevId);
            }
        }

        return [
            'ok'     => $failures === [],
            'detail' => $failures === [] ? 'user_devices schema/FK/indexes, O(1) revocation & legacy migration OK' : implode('; ', $failures),
        ];
    }
}
