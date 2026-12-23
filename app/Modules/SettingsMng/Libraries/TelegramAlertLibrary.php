<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

use ArrayObject;
use CodeIgniter\Events\Events;

/**
 * TelegramAlertLibrary — Configurable Telegram Bot Alert Dispatcher & Anti-Flood Engine.
 *
 * Reads the sensitive Bot API Token strictly from `.env` (`TELEGRAM_BOT_TOKEN`)
 * and persists administrative toggle controls via CodeIgniter Settings (`TelegramAlert.*`).
 * Supports modular third-party event groups via the official `telegram.event_groups`
 * CI4 Event, enforces cache-backed per-event cooldowns, masks identifiers for KVKK/GDPR
 * compliance, and uses strict 2-second HTTP timeouts.
 */
final class TelegramAlertLibrary
{
    /**
     * Environment variable holding the Telegram Bot API token (`bot_id:secret`).
     *
     * @var string
     */
    public const BOT_TOKEN_ENV = 'TELEGRAM_BOT_TOKEN';

    /**
     * Settings namespace prefix for Telegram alert toggles.
     *
     * @var string
     */
    public const SETTING_PREFIX = 'TelegramAlert.';

    /**
     * Core boolean alert switches under `TelegramAlert.event_*`.
     *
     * @var list<string>
     */
    public const CORE_BOOLEAN_EVENT_KEYS = [
        'ip_ban',
        'failed_login',
        'throttle_429',
        'host_block',
        'user_register',
        'support_mail',
    ];

    /**
     * Valid login notification modes (`off`, `admin_only`, `all`).
     *
     * @var list<string>
     */
    public const LOGIN_MODES = [
        'off',
        'admin_only',
        'all',
    ];

    /**
     * Allowed IMAP support mailbox polling intervals in minutes.
     *
     * @var list<int>
     */
    public const IMAP_INTERVALS = [15, 30, 60, 120];

    /**
     * Checks whether a non-empty Telegram Bot API token is configured in `.env`.
     *
     * @param string|null $overrideToken Optional override for CLI self-tests
     *
     * @return bool
     */
    public static function isBotTokenConfigured(?string $overrideToken = null): bool
    {
        return self::resolveBotToken($overrideToken) !== '';
    }

    /**
     * Returns the configured IMAP support mailbox polling interval in minutes (`15`, `30`, `60`, or `120`).
     *
     * @return int
     */
    public static function getImapIntervalMinutes(): int
    {
        $raw = (int) self::readSetting('imapIntervalMinutes', 120);

        return in_array($raw, self::IMAP_INTERVALS, true) ? $raw : 120;
    }

    /**
     * Collects sanitized optional-module Telegram alert groups via `telegram.event_groups`.
     *
     * @return list<array<string, mixed>>
     */
    public static function getExtraEventGroups(): array
    {
        $payload = new ArrayObject(['groups' => []]);
        if (class_exists(Events::class)) {
            Events::trigger('telegram.event_groups', $payload);
        }

        $rawGroups = is_array($payload['groups'] ?? null) ? $payload['groups'] : [];
        $sanitized = [];

        foreach ($rawGroups as $group) {
            if (! is_array($group)) {
                continue;
            }
            $id    = preg_replace('/[^a-z0-9_-]/i', '', (string) ($group['id'] ?? '')) ?? '';
            $title = trim((string) ($group['title'] ?? ''));
            if ($id === '' || $title === '') {
                continue;
            }

            $cleanEvents = [];
            foreach ((array) ($group['events'] ?? []) as $ev) {
                if (! is_array($ev)) {
                    continue;
                }
                $evKey   = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($ev['key'] ?? ''))) ?? '';
                $evLabel = trim((string) ($ev['label'] ?? ''));
                if ($evKey !== '' && $evLabel !== '') {
                    $cleanEvents[] = [
                        'key'   => $evKey,
                        'label' => $evLabel,
                    ];
                }
            }

            if ($cleanEvents === []) {
                continue;
            }

            $sanitized[] = [
                'id'           => $id,
                'title'        => $title,
                'subtitle'     => trim((string) ($group['subtitle'] ?? '')),
                'icon'         => trim((string) ($group['icon'] ?? 'pi pi-bell')) ?: 'pi pi-bell',
                'iconBoxClass' => trim((string) ($group['iconBoxClass'] ?? 'section-icon-box')) ?: 'section-icon-box',
                'events'       => $cleanEvents,
            ];
        }

        return $sanitized;
    }

    /**
     * Returns all core and modular boolean event keys currently active in the installation.
     *
     * @return list<string>
     */
    public static function getAllBooleanEventKeys(): array
    {
        $keys = self::CORE_BOOLEAN_EVENT_KEYS;
        foreach (self::getExtraEventGroups() as $group) {
            foreach ((array) ($group['events'] ?? []) as $ev) {
                $evKey = (string) ($ev['key'] ?? '');
                if ($evKey !== '' && ! in_array($evKey, $keys, true)) {
                    $keys[] = $evKey;
                }
            }
        }

        return $keys;
    }

    /**
     * Loads the complete Telegram alert configuration from Settings and `.env` status.
     *
     * @return array<string, mixed>
     */
    public static function getConfig(): array
    {
        $events = [];
        foreach (self::getAllBooleanEventKeys() as $key) {
            $raw          = self::readSetting('event_' . $key, true);
            $events[$key] = self::toBool($raw, true);
        }

        $loginMode = strtolower(trim((string) self::readSetting('loginMode', 'admin_only')));
        if (! in_array($loginMode, self::LOGIN_MODES, true)) {
            $loginMode = 'admin_only';
        }

        $cooldown  = (int) self::readSetting('cooldownMinutes', 5);
        $threshold = (int) self::readSetting('failedLoginThreshold', 3);

        return [
            'enabled'              => self::toBool(self::readSetting('enabled', false), false),
            'botTokenConfigured'   => self::isBotTokenConfigured(),
            'imapConfigured'       => SupportImapReaderLibrary::isConfigured(),
            'imapMailbox'          => SupportImapReaderLibrary::resolveMailboxUser(),
            'imapIntervalMinutes'  => self::getImapIntervalMinutes(),
            'chatId'               => trim((string) self::readSetting('chatId', '')),
            'cooldownMinutes'      => max(1, min(1440, $cooldown > 0 ? $cooldown : 5)),
            'failedLoginThreshold' => max(1, min(50, $threshold > 0 ? $threshold : 3)),
            'loginMode'            => $loginMode,
            'events'               => $events,
        ];
    }

    /**
     * Validates and persists updated Telegram alert controls into CodeIgniter Settings.
     *
     * @param array<string, mixed> $input Sanitized form/JSON payload
     *
     * @return array<string, mixed> Updated configuration state
     */
    public static function saveConfig(array $input): array
    {
        $enabled = self::toBool($input['enabled'] ?? false, false);
        $chatId  = trim((string) ($input['chat_id'] ?? ($input['chatId'] ?? '')));
        if (str_contains($chatId, '***')) {
            $chatId = trim((string) self::readSetting('chatId', ''));
        }

        $cooldown  = max(1, min(1440, (int) ($input['cooldown_minutes'] ?? ($input['cooldownMinutes'] ?? 5))));
        $threshold = max(1, min(50, (int) ($input['failed_login_threshold'] ?? ($input['failedLoginThreshold'] ?? 3))));
        $loginMode = strtolower(trim((string) ($input['login_mode'] ?? ($input['loginMode'] ?? 'admin_only'))));
        if (! in_array($loginMode, self::LOGIN_MODES, true)) {
            $loginMode = 'admin_only';
        }

        $imapInterval = (int) ($input['imap_interval_minutes'] ?? ($input['imapIntervalMinutes'] ?? 120));
        if (! in_array($imapInterval, self::IMAP_INTERVALS, true)) {
            $imapInterval = 120;
        }

        $eventsIn = is_array($input['events'] ?? null) ? $input['events'] : [];

        try {
            $settingsSvc = service('settings');
            $settingsSvc->set(self::SETTING_PREFIX . 'enabled', $enabled ? 1 : 0);
            $settingsSvc->set(self::SETTING_PREFIX . 'chatId', $chatId);
            $settingsSvc->set(self::SETTING_PREFIX . 'cooldownMinutes', $cooldown);
            $settingsSvc->set(self::SETTING_PREFIX . 'failedLoginThreshold', $threshold);
            $settingsSvc->set(self::SETTING_PREFIX . 'loginMode', $loginMode);
            $settingsSvc->set(self::SETTING_PREFIX . 'imapIntervalMinutes', $imapInterval);

            foreach (self::getAllBooleanEventKeys() as $key) {
                if (array_key_exists($key, $eventsIn)) {
                    $val = self::toBool($eventsIn[$key], true);
                    $settingsSvc->set(self::SETTING_PREFIX . 'event_' . $key, $val ? 1 : 0);
                }
            }
        } catch (\Throwable $e) {
            log_message('warning', '[TelegramAlertLibrary] Failed saving settings cleanly.');
        }

        return self::getConfig();
    }

    /**
     * Tracks failed login attempts per IP over the cooldown window and triggers a Telegram
     * alert once the configured threshold (`failedLoginThreshold`) is reached.
     *
     * @param string $ip         Client IP address
     * @param string $identifier Attempted email/username
     * @param string $source     Authentication channel label
     *
     * @return bool
     */
    public static function recordFailedLoginAndAlert(string $ip, string $identifier, string $source): bool
    {
        $cfg = self::getConfig();
        if (! $cfg['enabled'] || ! $cfg['botTokenConfigured'] || $cfg['chatId'] === '' || empty($cfg['events']['failed_login'])) {
            return false;
        }

        $cleanIp   = trim($ip) !== '' ? trim($ip) : '0.0.0.0';
        $threshold = (int) $cfg['failedLoginThreshold'];
        $ttl       = ((int) $cfg['cooldownMinutes']) * 60;
        $cacheKey  = 'tg_fail_login_' . md5($cleanIp);
        $count     = 1;

        try {
            $cache   = cache();
            $current = $cache->get($cacheKey);
            $count   = is_numeric($current) ? ((int) $current + 1) : 1;
            $cache->save($cacheKey, $count, max(60, $ttl));
        } catch (\Throwable $e) {
            $count = $threshold;
        }

        if ($count < $threshold) {
            return false;
        }

        SettingsStateLibrary::syncRuntimeLocale();

        return self::dispatch(
            'failed_login',
            'BRUTE-FORCE / FAILED LOGIN',
            lang('Settings.telegram.alert_failed_login'),
            [
                'IP'         => $cleanIp,
                'Attempts'   => (string) $count,
                'Identifier' => self::maskIdentifier($identifier),
                'Channel'    => $source,
            ],
            $cleanIp
        );
    }

    /**
     * Dispatches a structured Telegram alert when master switch, category toggle,
     * token/chat configuration, and cooldown checks all pass.
     *
     * @param string               $eventKey Logical event key (`ip_ban`, `throttle_429`, `user_login`, etc.)
     * @param string               $badge    Short uppercase category badge
     * @param string               $title    Human-readable alert heading
     * @param array<string, mixed> $details  Key-value detail lines
     * @param string               $dedupKey Optional deduplication scope for cooldown limiting
     * @param bool|null            $isAdmin  Optional admin flag when `$eventKey === 'user_login'`
     *
     * @return bool True when Telegram Bot API accepted the message
     */
    public static function dispatch(
        string $eventKey,
        string $badge,
        string $title,
        array $details = [],
        string $dedupKey = '',
        ?bool $isAdmin = null
    ): bool {
        $cfg = self::getConfig();
        if (! $cfg['enabled'] || ! $cfg['botTokenConfigured'] || $cfg['chatId'] === '') {
            return false;
        }

        if ($eventKey === 'user_login') {
            if ($cfg['loginMode'] === 'off') {
                return false;
            }
            if ($cfg['loginMode'] === 'admin_only' && $isAdmin !== true) {
                return false;
            }
        } elseif (! empty($cfg['events']) && isset($cfg['events'][$eventKey]) && ! $cfg['events'][$eventKey]) {
            return false;
        }

        $cooldownSeconds = ((int) $cfg['cooldownMinutes']) * 60;
        $cooldownKey     = 'tg_cd_' . hash('sha256', $eventKey . '|' . $dedupKey);
        $cooldownClaimed = false;

        if ($cooldownSeconds > 0) {
            try {
                if (cache()->get($cooldownKey) !== null) {
                    return false;
                }
                // Claim cooldown before the outbound HTTP request so concurrent bursts cannot slip through
                $cooldownClaimed = cache()->save($cooldownKey, time(), $cooldownSeconds);
            } catch (\Throwable $e) {
                // Continue safely if cache lookup is unavailable
            }
        }

        $token = self::resolveBotToken();
        $html  = self::formatHtmlMessage($badge, $title, $details);
        $sent  = self::postTelegramMessage($token, (string) $cfg['chatId'], $html);

        if (! $sent && $cooldownClaimed) {
            try {
                cache()->delete($cooldownKey);
            } catch (\Throwable $e) {
                // Ignore cache cleanup errors after failed dispatch
            }
        }

        return $sent;
    }

    /**
     * Sends an immediate live test notification bypassing cooldown and master enablement
     * so administrators can verify bot connectivity from `/settings?tab=telegram`.
     *
     * @param string|null $overrideChatId Optional unsaved Chat ID from form input
     *
     * @return array{ok: bool, message: string}
     */
    public static function sendTestMessage(?string $overrideChatId = null): array
    {
        $token = self::resolveBotToken();
        if ($token === '') {
            return [
                'ok'      => false,
                'message' => lang('Settings.telegram.test_missing_token'),
            ];
        }

        $cfg    = self::getConfig();
        $chatId = trim((string) ($overrideChatId ?? '')) ?: (string) $cfg['chatId'];
        if ($chatId === '') {
            return [
                'ok'      => false,
                'message' => lang('Settings.telegram.test_missing_chat_id'),
            ];
        }

        $html = self::formatHtmlMessage(
            'TEST ALERT',
            lang('Settings.telegram.test_msg_title'),
            [
                'Host' => self::resolveHostname(),
                'Mode' => 'Site Settings Telegram Alerts',
            ]
        );

        if (! self::postTelegramMessage($token, $chatId, $html)) {
            return [
                'ok'      => false,
                'message' => lang('Settings.telegram.test_send_failed'),
            ];
        }

        return [
            'ok'      => true,
            'message' => lang('Settings.telegram.test_send_ok'),
        ];
    }

    /**
     * Formats an HTML-escaped Telegram message with host and UTC timestamp context.
     *
     * @param string               $badge   Short uppercase event badge
     * @param string               $title   Alert title
     * @param array<string, mixed> $details Key-value metadata rows
     *
     * @return string Telegram HTML formatted message
     */
    public static function formatHtmlMessage(string $badge, string $title, array $details): string
    {
        $esc   = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $host  = self::resolveHostname();
        $lines = [
            '<b>[' . $esc(strtoupper($badge)) . '] ' . $esc($title) . '</b>',
            '<code>' . $esc($host) . ' · ' . $esc(gmdate('Y-m-d H:i:s')) . ' UTC</code>',
        ];

        foreach ($details as $label => $value) {
            $valStr = trim((string) $value);
            if ($valStr === '') {
                continue;
            }

            $keyLower = strtolower((string) $label);
            if (str_contains($keyLower, 'password')
                || str_contains($keyLower, 'secret')
                || str_contains($keyLower, 'token')
                || str_ends_with($keyLower, '_key')
            ) {
                $valStr = '[REDACTED]';
            } elseif (str_contains($keyLower, 'email')
                || str_contains($keyLower, 'username')
                || str_contains($keyLower, 'identifier')
                || str_contains($keyLower, 'user')
                || str_contains($keyLower, 'phone')
            ) {
                $valStr = self::maskIdentifier($valStr);
            }

            $lines[] = '• <b>' . $esc((string) $label) . ':</b> <code>' . $esc(mb_substr($valStr, 0, 180, 'UTF-8')) . '</code>';
        }

        return implode("\n", $lines);
    }

    /**
     * Partially masks email, username, or phone identifiers so they stay human-recognizable
     * while complying with KVKK/GDPR data minimization rules before external Telegram dispatch.
     *
     * @param string $identifier Raw email, username, or phone identifier
     *
     * @return string
     */
    public static function maskIdentifier(string $identifier): string
    {
        $clean = trim($identifier);
        if ($clean === '' || $clean === '-') {
            return '-';
        }
        if (str_contains($clean, '***')) {
            return $clean;
        }
        if (str_contains($clean, '@')) {
            [$local, $domain] = explode('@', $clean, 2);
            $localLen         = mb_strlen($local, 'UTF-8');
            $maskedLocal      = $localLen >= 4
                ? mb_substr($local, 0, 2, 'UTF-8') . '***' . mb_substr($local, -1, 1, 'UTF-8')
                : mb_substr($local, 0, 1, 'UTF-8') . '***';

            return $maskedLocal . '@' . $domain;
        }

        $len = mb_strlen($clean, 'UTF-8');

        return $len >= 4
            ? mb_substr($clean, 0, 2, 'UTF-8') . '***' . mb_substr($clean, -1, 1, 'UTF-8')
            : mb_substr($clean, 0, 1, 'UTF-8') . '***';
    }

    /**
     * Performs the HTTPS POST request to Telegram's `sendMessage` endpoint with strict 2s timeout.
     *
     * @param string $botToken Telegram Bot API token
     * @param string $chatId   Destination Chat ID
     * @param string $html     HTML message payload
     *
     * @return bool True when Telegram returned HTTP 200 with `ok = true`
     */
    private static function postTelegramMessage(string $botToken, string $chatId, string $html): bool
    {
        if (trim($botToken) === '' || trim($chatId) === '' || ! function_exists('service')) {
            return false;
        }

        try {
            $client   = service('curlrequest', [
                'timeout'         => 2,
                'connect_timeout' => 2,
                'http_errors'     => false,
            ]);
            $endpoint = 'https://api.telegram.org/bot' . rawurlencode($botToken) . '/sendMessage';
            $res      = $client->post($endpoint, [
                'form_params' => [
                    'chat_id'                  => $chatId,
                    'text'                     => $html,
                    'parse_mode'               => 'HTML',
                    'disable_web_page_preview' => 'true',
                ],
            ]);

            if ($res->getStatusCode() !== 200) {
                log_message('warning', '[TelegramAlertLibrary] Telegram API returned HTTP {code}', [
                    'code' => $res->getStatusCode(),
                ]);

                return false;
            }

            $decoded = json_decode((string) $res->getBody(), true);

            return is_array($decoded) && ! empty($decoded['ok']);
        } catch (\Throwable $e) {
            log_message('warning', '[TelegramAlertLibrary] Telegram dispatch failed cleanly.');

            return false;
        }
    }

    /**
     * Resolves the Telegram Bot Token from environment variables without leaking secrets.
     *
     * @param string|null $overrideToken Optional override for tests
     *
     * @return string
     */
    private static function resolveBotToken(?string $overrideToken = null): string
    {
        $raw = $overrideToken ?? (function_exists('env') ? env(self::BOT_TOKEN_ENV, '') : '');

        return trim((string) $raw);
    }

    /**
     * Reads a setting safely via CodeIgniter Settings with default fallback.
     *
     * @param string $key     Setting suffix under `TelegramAlert.`
     * @param mixed  $default Default value
     *
     * @return mixed
     */
    private static function readSetting(string $key, mixed $default): mixed
    {
        if (! function_exists('setting')) {
            return $default;
        }

        try {
            $val = setting(self::SETTING_PREFIX . $key);

            return $val !== null ? $val : $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }

    /**
     * Normalizes mixed boolean settings/request inputs.
     *
     * @param mixed $val     Raw mixed value
     * @param bool  $default Fallback when null
     *
     * @return bool
     */
    private static function toBool(mixed $val, bool $default): bool
    {
        if ($val === null) {
            return $default;
        }
        if (is_bool($val)) {
            return $val;
        }
        if (is_int($val) || is_float($val)) {
            return (int) $val !== 0;
        }

        $parsed = filter_var((string) $val, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $parsed ?? $default;
    }

    /**
     * Resolves the current site host for Telegram message headers without raw superglobals.
     *
     * @return string
     */
    private static function resolveHostname(): string
    {
        if (function_exists('service')) {
            try {
                $req  = service('request');
                $host = method_exists($req, 'getUri') ? trim((string) $req->getUri()->getHost()) : '';
                if ($host !== '') {
                    return $host;
                }
            } catch (\Throwable $e) {
                // Fall back to baseURL host below
            }
        }

        $baseHost = (string) parse_url((string) base_url(), PHP_URL_HOST);

        return $baseHost !== '' ? $baseHost : 'ci4shield';
    }
}
