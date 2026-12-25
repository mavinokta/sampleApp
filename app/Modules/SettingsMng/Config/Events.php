<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Config;

use CodeIgniter\Events\Events;
use CodeIgniter\Tasks\Scheduler;
use Modules\LegalMng\Libraries\LegalPolicyAndTemplateLibrary;
use Modules\MenuMng\Models\MenuModel;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\Profile\Libraries\UserDeviceTracker;
use Modules\SettingsMng\Filters\IpGuardFilter;
use Modules\SettingsMng\Handlers\CachedDatabaseHandler;
use Modules\SettingsMng\Libraries\HostProfileLibrary;
use Modules\SettingsMng\Libraries\IpStrikeBoxLibrary;
use Modules\SettingsMng\Libraries\SecurityPolicyLibrary;
use Modules\SettingsMng\Libraries\SettingsStateLibrary;
use Modules\SettingsMng\Libraries\SupportImapReaderLibrary;
use Modules\SettingsMng\Libraries\TelegramAlertLibrary;
use Modules\SettingsMng\Services\RequestContext;
use Modules\ThemeMng\Libraries\PublicLayoutContextLibrary;

/**
 * SettingsMng Core Official CodeIgniter 4 Event Listeners (`app/Modules/SettingsMng/Config/Events.php`).
 *
 * Resets per-request static state at `pre_system` / `post_system` boundaries (Worker Mode safe),
 * dispatches core Shield authentication and security filter alerts (`register`, `login`,
 * `failedLogin`, `security.ip_banned`, `security.throttle_exceeded`, `security.host_blocked`)
 * to Telegram, and registers the scheduled `settings:check-support-mail` IMAP polling task.
 */
Events::on('pre_system', static function (): void {
    RequestContext::reset();
    IpStrikeBoxLibrary::resetRequestFlag();
    IpGuardFilter::resetRequestContext();
    HostProfileLibrary::clearCache();
    SecurityPolicyLibrary::resetRequestState();
    ModuleManager::resetRequestState();
    if (class_exists(MenuModel::class)) {
        MenuModel::resetRequestState();
    }
    if (class_exists(PublicLayoutContextLibrary::class)) {
        PublicLayoutContextLibrary::clearCache();
    }
    if (class_exists(UserDeviceTracker::class)) {
        UserDeviceTracker::resetRuntimeState();
    }
    if (class_exists(LegalPolicyAndTemplateLibrary::class)) {
        LegalPolicyAndTemplateLibrary::resetRuntimeState();
    }
}, Events::PRIORITY_HIGH);

Events::on('post_system', static function (): void {
    IpGuardFilter::resetRequestContext();
    RequestContext::reset();
    if (class_exists(UserDeviceTracker::class)) {
        UserDeviceTracker::resetRuntimeState();
    }
    if (class_exists(LegalPolicyAndTemplateLibrary::class)) {
        LegalPolicyAndTemplateLibrary::resetRuntimeState();
    }
});

Events::on('system.cache_cleared', [CachedDatabaseHandler::class, 'clearCache']);
Events::on('register', static function (mixed $user): void {
    if (is_cli() || ! is_object($user)) {
        return;
    }

    $req = service('request');
    $ip  = method_exists($req, 'getIPAddress') ? (string) $req->getIPAddress() : '';
    SettingsStateLibrary::syncRuntimeLocale($req);

    TelegramAlertLibrary::dispatch(
        'user_register',
        'NEW USER',
        lang('Settings.telegram.alert_user_register'),
        [
            'Username' => TelegramAlertLibrary::maskIdentifier((string) ($user->username ?? '')),
            'Email'    => TelegramAlertLibrary::maskIdentifier((string) ($user->email ?? '')),
            'IP'       => $ip,
            'Channel'  => 'Web Register',
        ],
        'reg_' . (string) ($user->id ?? $ip)
    );
});

Events::on('login', static function (mixed $user): void {
    if (is_cli() || ! is_object($user)) {
        return;
    }

    $req     = service('request');
    $ip      = method_exists($req, 'getIPAddress') ? (string) $req->getIPAddress() : '';
    $isAdmin = method_exists($user, 'inGroup') && $user->inGroup('superadmin', 'admin');
    SettingsStateLibrary::syncRuntimeLocale($req);

    TelegramAlertLibrary::dispatch(
        'user_login',
        $isAdmin ? 'ADMIN LOGIN' : 'USER LOGIN',
        $isAdmin ? lang('Settings.telegram.alert_admin_login') : lang('Settings.telegram.alert_user_login'),
        [
            'Username' => TelegramAlertLibrary::maskIdentifier((string) ($user->username ?? '')),
            'Role'     => $isAdmin ? 'Admin / Superadmin' : 'User',
            'IP'       => $ip,
        ],
        'login_' . (string) ($user->id ?? '0') . '_' . $ip,
        $isAdmin
    );
});

Events::on('failedLogin', static function (mixed $credentials): void {
    if (is_cli()) {
        return;
    }

    $req        = service('request');
    $ip         = method_exists($req, 'getIPAddress') ? (string) $req->getIPAddress() : '';
    $creds      = is_array($credentials) ? $credentials : [];
    $identifier = (string) ($creds['email'] ?? ($creds['username'] ?? '-'));
    SettingsStateLibrary::syncRuntimeLocale($req);

    TelegramAlertLibrary::recordFailedLoginAndAlert($ip, $identifier, 'Web Login');
});

Events::on('security.ip_banned', static function (mixed $payload): void {
    if (is_cli() || ! is_array($payload)) {
        return;
    }

    SettingsStateLibrary::syncRuntimeLocale(service('request'));

    TelegramAlertLibrary::dispatch(
        'ip_ban',
        'IP AUTO-BAN',
        lang('Settings.telegram.alert_ip_ban'),
        [
            'IP'      => (string) ($payload['ip'] ?? '-'),
            'Reason'  => (string) ($payload['reason'] ?? '-'),
            'Strikes' => (string) ($payload['strikes'] ?? '0'),
            'Path'    => (string) ($payload['path'] ?? '-'),
            'TTL'     => ((string) ($payload['ttl'] ?? '900')) . 's',
        ],
        'ban_' . (string) ($payload['ip'] ?? '') . '_' . (string) ($payload['reason'] ?? '')
    );
});

Events::on('security.throttle_exceeded', static function (mixed $payload): void {
    if (is_cli() || ! is_array($payload)) {
        return;
    }

    SettingsStateLibrary::syncRuntimeLocale(service('request'));

    TelegramAlertLibrary::dispatch(
        'throttle_429',
        'RATE LIMIT 429',
        lang('Settings.telegram.alert_throttle'),
        [
            'IP'         => (string) ($payload['ip'] ?? '-'),
            'Scope'      => (string) ($payload['scope'] ?? 'global'),
            'Path'       => '/' . ltrim((string) ($payload['path'] ?? ''), '/'),
            'RetryAfter' => ((string) ($payload['retry_after'] ?? '60')) . 's',
        ],
        '429_' . (string) ($payload['ip'] ?? '') . '_' . (string) ($payload['scope'] ?? 'global')
    );
});

Events::on('security.host_blocked', static function (mixed $payload): void {
    if (is_cli() || ! is_array($payload)) {
        return;
    }

    SettingsStateLibrary::syncRuntimeLocale(service('request'));

    TelegramAlertLibrary::dispatch(
        'host_block',
        'HOST / ROUTE BLOCK',
        lang('Settings.telegram.alert_host_block'),
        [
            'IP'     => (string) ($payload['ip'] ?? '-'),
            'Reason' => (string) ($payload['reason'] ?? '-'),
            'Host'   => (string) ($payload['host'] ?? '-'),
            'Path'   => (string) ($payload['path'] ?? '-'),
        ],
        'host_' . (string) ($payload['ip'] ?? '') . '_' . (string) ($payload['host'] ?? '')
    );
});

Events::on('tasks.schedule', static function (Scheduler $schedule): void {
    if (! SupportImapReaderLibrary::isConfigured()) {
        return;
    }

    $interval = TelegramAlertLibrary::getImapIntervalMinutes();
    $task     = $schedule->command('settings:check-support-mail')
        ->named('support-mail-telegram-bridge')
        ->singleInstance(300);

    if ($interval === 15) {
        $task->cron('*/15 * * * *');
    } elseif ($interval === 30) {
        $task->cron('*/30 * * * *');
    } elseif ($interval === 60) {
        $task->hourly();
    } else {
        $task->everyHour(2);
    }
});
