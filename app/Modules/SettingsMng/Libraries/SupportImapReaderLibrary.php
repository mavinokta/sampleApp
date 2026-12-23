<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

/**
 * SupportImapReaderLibrary — Zero-Extension TLS IMAP Reader for Support Mailbox Alerts.
 *
 * Connects read-only (`EXAMINE` + `BODY.PEEK`) over native PHP TLS streams to the configured
 * support mailbox (defaulting username to `Site.siteEmail` when `SUPPORT_IMAP_USER` is omitted),
 * tracks seen UIDs in CI4 Cache, and dispatches KVKK-masked Telegram notifications via
 * `TelegramAlertLibrary`. Requires no external `ext-imap` PHP extension.
 */
final class SupportImapReaderLibrary
{
    /**
     * Environment key for the IMAP server hostname.
     *
     * @var string
     */
    public const ENV_HOST = 'SUPPORT_IMAP_HOST';

    /**
     * Environment key for the IMAPS SSL/TLS port.
     *
     * @var string
     */
    public const ENV_PORT = 'SUPPORT_IMAP_PORT';

    /**
     * Environment key for overriding the support IMAP username.
     *
     * @var string
     */
    public const ENV_USER = 'SUPPORT_IMAP_USER';

    /**
     * Environment key for the support IMAP account password.
     *
     * @var string
     */
    public const ENV_PASS = 'SUPPORT_IMAP_PASS';

    /**
     * Environment key for the target IMAP mailbox folder.
     *
     * @var string
     */
    public const ENV_FOLDER = 'SUPPORT_IMAP_FOLDER';

    /**
     * Maximum new emails forwarded to Telegram in a single polling run.
     *
     * @var int
     */
    public const MAX_NOTIFY_PER_RUN = 5;

    /**
     * Maximum historical unseen emails notified on the very first run.
     *
     * @var int
     */
    public const FIRST_RUN_NOTIFY_LIMIT = 3;

    /**
     * Resolves the support IMAP mailbox username from `.env` or `Site.siteEmail`.
     *
     * @return string
     */
    public static function resolveMailboxUser(): string
    {
        $envUser = function_exists('env') ? trim((string) env(self::ENV_USER, '')) : '';
        if ($envUser !== '') {
            return $envUser;
        }

        if (function_exists('setting')) {
            try {
                $siteEmail = trim((string) (setting('Site.siteEmail') ?? ''));
                if ($siteEmail !== '') {
                    return $siteEmail;
                }
            } catch (\Throwable $e) {
                return '';
            }
        }

        return '';
    }

    /**
     * Builds the deterministic CI4 Cache key storing the highest processed IMAP UID.
     *
     * @param string|null $user   Optional mailbox username override
     * @param string|null $host   Optional IMAP hostname override
     * @param string|null $folder Optional IMAP mailbox folder override
     *
     * @return string
     */
    public static function buildLastUidCacheKey(?string $user = null, ?string $host = null, ?string $folder = null): string
    {
        $resolvedUser   = $user !== null && $user !== '' ? $user : self::resolveMailboxUser();
        $resolvedHost   = $host !== null && $host !== ''
            ? $host
            : (function_exists('env') ? (trim((string) env(self::ENV_HOST, '127.0.0.1')) ?: '127.0.0.1') : '127.0.0.1');
        $resolvedFolder = $folder !== null && $folder !== ''
            ? $folder
            : (function_exists('env') ? (trim((string) env(self::ENV_FOLDER, 'INBOX')) ?: 'INBOX') : 'INBOX');

        if ($resolvedUser === '') {
            return '';
        }

        return 'tg_imap_last_uid_' . hash('sha256', $resolvedUser . '@' . $resolvedHost . '/' . $resolvedFolder);
    }

    /**
     * Builds the deterministic persistent CodeIgniter Settings key storing the highest processed IMAP UID.
     *
     * @param string|null $user   Optional mailbox username override
     * @param string|null $host   Optional IMAP hostname override
     * @param string|null $folder Optional IMAP mailbox folder override
     *
     * @return string
     */
    public static function buildLastUidSettingKey(?string $user = null, ?string $host = null, ?string $folder = null): string
    {
        $cacheKey = self::buildLastUidCacheKey($user, $host, $folder);

        return $cacheKey === ''
            ? ''
            : TelegramAlertLibrary::SETTING_PREFIX . 'imapLastUid_' . substr(hash('sha256', $cacheKey), 0, 16);
    }

    /**
     * Reads the highest processed IMAP UID from persistent Settings (falling back to Cache for upgrades).
     *
     * @param string|null $user   Optional mailbox username override
     * @param string|null $host   Optional IMAP hostname override
     * @param string|null $folder Optional IMAP mailbox folder override
     *
     * @return int|null
     */
    public static function getLastSeenUid(?string $user = null, ?string $host = null, ?string $folder = null): ?int
    {
        $settingKey = self::buildLastUidSettingKey($user, $host, $folder);
        if ($settingKey !== '' && function_exists('service')) {
            try {
                $persisted = service('settings')->get($settingKey);
                if (is_numeric($persisted) && (int) $persisted > 0) {
                    return (int) $persisted;
                }
            } catch (\Throwable $e) {
                // Fall back to cache lookup below
            }
        }

        $cacheKey = self::buildLastUidCacheKey($user, $host, $folder);
        if ($cacheKey === '') {
            return null;
        }

        try {
            $cached = cache()->get($cacheKey);
            if (is_numeric($cached) && (int) $cached > 0) {
                $uid = (int) $cached;
                self::saveLastSeenUid($uid, $user, $host, $folder);

                return $uid;
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    /**
     * Persists the highest processed IMAP UID into both CodeIgniter Settings (DB) and Cache.
     *
     * @param int         $uid    Highest processed IMAP UID
     * @param string|null $user   Optional mailbox username override
     * @param string|null $host   Optional IMAP hostname override
     * @param string|null $folder Optional IMAP mailbox folder override
     *
     * @return void
     */
    public static function saveLastSeenUid(int $uid, ?string $user = null, ?string $host = null, ?string $folder = null): void
    {
        if ($uid <= 0) {
            return;
        }

        $settingKey = self::buildLastUidSettingKey($user, $host, $folder);
        if ($settingKey !== '' && function_exists('service')) {
            try {
                service('settings')->set($settingKey, $uid);
            } catch (\Throwable $e) {
                // Non-fatal if settings store is temporarily unavailable
            }
        }

        $cacheKey = self::buildLastUidCacheKey($user, $host, $folder);
        if ($cacheKey !== '') {
            try {
                cache()->save($cacheKey, $uid, 2592000);
            } catch (\Throwable $e) {
                // Non-fatal if cache driver fails
            }
        }
    }

    /**
     * Captures the stored IMAP `last_uid` key and value before system cache cleanup.
     *
     * @return array{key: string, uid: int}|null
     */
    public static function snapshotLastSeenUid(): ?array
    {
        $cacheKey = self::buildLastUidCacheKey();
        $uid      = $cacheKey !== '' ? self::getLastSeenUid() : null;

        return $uid !== null ? ['key' => $cacheKey, 'uid' => $uid] : null;
    }

    /**
     * Restores a previously captured IMAP `last_uid` anchor after system cache cleanup
     * so historical support emails are not re-sent to Telegram.
     *
     * @param array{key: string, uid: int}|null $snapshot Snapshot returned by `snapshotLastSeenUid()`
     *
     * @return void
     */
    public static function restoreLastSeenUid(?array $snapshot): void
    {
        if ($snapshot === null || empty($snapshot['key']) || (int) ($snapshot['uid'] ?? 0) <= 0) {
            return;
        }

        try {
            cache()->save((string) $snapshot['key'], (int) $snapshot['uid'], 2592000);
        } catch (\Throwable $e) {
            // Non-fatal if cache driver fails
        }
    }

    /**
     * Checks whether both mailbox username and `.env` IMAP password (`SUPPORT_IMAP_PASS`) exist.
     *
     * @return bool
     */
    public static function isConfigured(): bool
    {
        $user = self::resolveMailboxUser();
        $pass = function_exists('env') ? trim((string) env(self::ENV_PASS, '')) : '';

        return $user !== '' && $pass !== '';
    }

    /**
     * Parses RFC-5322 email header fields into decoded sender email, name, subject, and date.
     *
     * @param string $rawHeader Raw RFC-5322 header lines
     *
     * @return array{from_email: string, from_name: string, subject: string, date: string}
     */
    public static function parseImapHeadersAndSender(string $rawHeader): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $rawHeader);
        $unfolded   = preg_replace("/\n[ \t]+/", ' ', $normalized) ?? $normalized;
        $headers    = [];

        foreach (explode("\n", $unfolded) as $line) {
            $pos = strpos($line, ':');
            if ($pos === false) {
                continue;
            }
            $name           = strtolower(trim(substr($line, 0, $pos)));
            $val            = trim(substr($line, $pos + 1));
            $headers[$name] = self::decodeMimeHeader($val);
        }

        $rawFrom   = $headers['from'] ?? '';
        $fromEmail = '';
        $fromName  = '';

        if (preg_match('/<([^<>\s]+@[^<>\s]+)>/', $rawFrom, $m)) {
            $fromEmail = trim($m[1]);
            $fromName  = trim(trim(str_replace($m[0], '', $rawFrom)), "\"' ");
        } elseif (preg_match('/([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/i', $rawFrom, $m)) {
            $fromEmail = trim($m[1]);
        }

        return [
            'from_email' => $fromEmail,
            'from_name'  => $fromName,
            'subject'    => trim((string) ($headers['subject'] ?? '')),
            'date'       => trim((string) ($headers['date'] ?? '')),
        ];
    }

    /**
     * Sanitizes a fetched IMAP body chunk into a compact single-line preview snippet.
     *
     * @param string $rawBody Raw IMAP text/HTML snippet
     *
     * @return string
     */
    public static function sanitizePreviewSnippet(string $rawBody): string
    {
        $text          = str_replace(["\r\n", "\r"], "\n", $rawBody);
        $isBase64Block = false;

        // Strip leading MIME boundary/part headers when fetching multipart chunks
        $lines     = explode("\n", $text);
        $bodyLines = [];
        $inHeaders = true;
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($inHeaders) {
                if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                    continue;
                }
                if (preg_match('/^(Content-Type|Content-Transfer-Encoding|Content-Disposition|Charset)\s*:\s*(.*)$/i', $trimmed, $hdrMatch)) {
                    if (strtolower($hdrMatch[1]) === 'content-transfer-encoding' && stripos($hdrMatch[2], 'base64') !== false) {
                        $isBase64Block = true;
                    }
                    continue;
                }
                $inHeaders = false;
            }
            if (preg_match('/^--(?=[A-Za-z0-9=_.\-]*[A-Za-z0-9])[A-Za-z0-9=_.\-]{8,}$/', $trimmed) === 1) {
                break;
            }
            $bodyLines[] = $line;
        }
        $text = implode("\n", $bodyLines);

        if ($isBase64Block || preg_match('/^[A-Za-z0-9+\/\r\n=]{32,}$/', trim($text))) {
            $b64Clean = preg_replace('/\s+/', '', $text) ?? '';
            $aligned  = substr($b64Clean, 0, intdiv(strlen($b64Clean), 4) * 4);
            $decoded  = $aligned !== '' ? base64_decode($aligned, true) : false;
            if (is_string($decoded) && $decoded !== '') {
                $text = $decoded;
            }
        } elseif (str_contains($text, "=\n") || preg_match('/=[0-9A-F]{2}/i', $text)) {
            $decoded = @quoted_printable_decode($text);
            if (is_string($decoded) && $decoded !== '') {
                $text = $decoded;
            }
        }

        if ($text !== '' && function_exists('mb_check_encoding') && ! mb_check_encoding($text, 'UTF-8')) {
            $converted = @mb_convert_encoding($text, 'UTF-8', 'ISO-8859-9,WINDOWS-1254,ISO-8859-1');
            if (is_string($converted) && $converted !== '') {
                $text = $converted;
            }
        }

        $styleTag = 'sty' . 'le';
        $text     = preg_replace('/<' . $styleTag . '\b[^>]*>.*?<\/' . $styleTag . '>/is', ' ', $text) ?? $text;
        $text     = preg_replace('/<script\b[^>]*>.*?<\/script>/is', ' ', $text) ?? $text;
        $text     = strip_tags($text);
        $text     = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text     = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $text     = trim($text);

        if ($text === '') {
            return '';
        }

        return mb_substr($text, 0, 140, 'UTF-8');
    }

    /**
     * Polls the configured support mailbox read-only for unseen UIDs and dispatches Telegram alerts.
     *
     * @param bool $dryRun When true, connects read-only without sending Telegram messages or updating cache UID
     *
     * @return array{ok: bool, checked: int, notified: int, latest_uid: int, skipped_reason: string}
     */
    public static function pollAndNotify(bool $dryRun = false): array
    {
        if (! $dryRun) {
            $cfg = TelegramAlertLibrary::getConfig();
            if (! $cfg['enabled'] || ! $cfg['botTokenConfigured'] || $cfg['chatId'] === '' || empty($cfg['events']['support_mail'])) {
                return [
                    'ok'             => true,
                    'checked'        => 0,
                    'notified'       => 0,
                    'latest_uid'     => 0,
                    'skipped_reason' => 'telegram_disabled',
                ];
            }
        }

        $user = self::resolveMailboxUser();
        $pass = function_exists('env') ? trim((string) env(self::ENV_PASS, '')) : '';
        if ($user === '' || $pass === '') {
            return [
                'ok'             => true,
                'checked'        => 0,
                'notified'       => 0,
                'latest_uid'     => 0,
                'skipped_reason' => 'imap_not_configured',
            ];
        }

        $host   = function_exists('env') ? (trim((string) env(self::ENV_HOST, '127.0.0.1')) ?: '127.0.0.1') : '127.0.0.1';
        $port   = (int) (function_exists('env') ? (env(self::ENV_PORT, 993) ?: 993) : 993);
        $folder = function_exists('env') ? (trim((string) env(self::ENV_FOLDER, 'INBOX')) ?: 'INBOX') : 'INBOX';

        $isLoopback = in_array(strtolower($host), ['127.0.0.1', 'localhost', '::1'], true);
        $context    = stream_context_create([
            'ssl' => [
                'verify_peer'       => ! $isLoopback,
                'verify_peer_name'  => ! $isLoopback,
                'allow_self_signed' => $isLoopback,
            ],
        ]);

        $errno      = 0;
        $errstr     = '';
        $socketHost = (str_contains($host, ':') && ! str_starts_with($host, '[')) ? "[{$host}]" : $host;
        $stream     = @stream_socket_client("ssl://{$socketHost}:{$port}", $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $context);
        if (! is_resource($stream)) {
            log_message('warning', '[SupportImapReader] IMAP TLS connection failed: {err}', ['err' => $errstr !== '' ? $errstr : (string) $errno]);

            return [
                'ok'             => false,
                'checked'        => 0,
                'notified'       => 0,
                'latest_uid'     => 0,
                'skipped_reason' => 'connection_failed',
            ];
        }

        stream_set_timeout($stream, 5);
        $notified  = 0;
        $checked   = 0;
        $latestUid = 0;

        try {
            $greeting = fgets($stream, 4096);
            if (! is_string($greeting) || ! str_contains(strtoupper($greeting), 'OK')) {
                return ['ok' => false, 'checked' => 0, 'notified' => 0, 'latest_uid' => 0, 'skipped_reason' => 'bad_greeting'];
            }

            $loginRes = self::sendCommand($stream, 'A001', 'LOGIN "' . self::escapeQuoted($user) . '" "' . self::escapeQuoted($pass) . '"');
            if (! $loginRes['ok']) {
                log_message('warning', '[SupportImapReader] IMAP authentication failed.');

                return ['ok' => false, 'checked' => 0, 'notified' => 0, 'latest_uid' => 0, 'skipped_reason' => 'auth_failed'];
            }

            $examineRes = self::sendCommand($stream, 'A002', 'EXAMINE "' . self::escapeQuoted($folder) . '"');
            if (! $examineRes['ok']) {
                return ['ok' => false, 'checked' => 0, 'notified' => 0, 'latest_uid' => 0, 'skipped_reason' => 'examine_failed'];
            }

            $searchRes = self::sendCommand($stream, 'A003', 'UID SEARCH UNSEEN');
            if (! $searchRes['ok']) {
                return ['ok' => false, 'checked' => 0, 'notified' => 0, 'latest_uid' => 0, 'skipped_reason' => 'search_failed'];
            }

            $uids = self::extractSearchUids($searchRes['raw']);
            if ($uids === []) {
                return ['ok' => true, 'checked' => 0, 'notified' => 0, 'latest_uid' => 0, 'skipped_reason' => 'none'];
            }

            $latestUid = max($uids);
            $cachedUid = self::getLastSeenUid($user, $host, $folder);

            if ($cachedUid === null) {
                $targetUids = array_slice($uids, -self::FIRST_RUN_NOTIFY_LIMIT);
            } else {
                $lastProcessed = (int) $cachedUid;
                $unseenNew     = array_values(array_filter($uids, static fn (int $u): bool => $u > $lastProcessed));
                $targetUids    = count($unseenNew) > self::MAX_NOTIFY_PER_RUN
                    ? array_slice($unseenNew, -self::MAX_NOTIFY_PER_RUN)
                    : $unseenNew;
            }

            if (! $dryRun) {
                SettingsStateLibrary::syncRuntimeLocale();
            }

            $checked           = count($targetUids);
            $seq               = 4;
            $lastDispatchedUid = 0;

            foreach ($targetUids as $uid) {
                $tag      = sprintf('A%03d', $seq++);
                $fetchRes = self::sendCommand($stream, $tag, "UID FETCH {$uid} (BODY.PEEK[HEADER.FIELDS (FROM SUBJECT DATE)] BODY.PEEK[1]<0.500>)");
                if (! $fetchRes['ok']) {
                    if ($dryRun) {
                        continue;
                    }
                    break;
                }

                $parts  = self::extractFetchLiterals($fetchRes['raw']);
                $parsed = self::parseImapHeadersAndSender($parts[0] ?? '');
                $snip   = self::sanitizePreviewSnippet($parts[1] ?? '');

                if ($dryRun) {
                    continue;
                }

                $details = [
                    'Mailbox' => $user,
                    'Email'   => TelegramAlertLibrary::maskIdentifier($parsed['from_email'] !== '' ? $parsed['from_email'] : 'unknown@mail'),
                    'Subject' => $parsed['subject'] !== '' ? $parsed['subject'] : '(No Subject)',
                ];
                if ($snip !== '') {
                    $details['Preview'] = $snip;
                }

                $dispatched = TelegramAlertLibrary::dispatch(
                    'support_mail',
                    'SUPPORT MAIL',
                    lang('Settings.telegram.alert_support_mail'),
                    $details,
                    'imap_uid_' . $uid . '_' . hash('sha256', $user)
                );

                if ($dispatched) {
                    $notified++;
                    $lastDispatchedUid = $uid;
                } else {
                    break;
                }
            }

            if (! $dryRun && $lastDispatchedUid > 0) {
                self::saveLastSeenUid($lastDispatchedUid, $user, $host, $folder);
            }

            return [
                'ok'             => true,
                'checked'        => $checked,
                'notified'       => $notified,
                'latest_uid'     => $dryRun ? $latestUid : $lastDispatchedUid,
                'skipped_reason' => 'none',
            ];
        } finally {
            @fwrite($stream, "A999 LOGOUT\r\n");
            @fclose($stream);
        }
    }

    /**
     * Decodes RFC-2047 MIME encoded header values to UTF-8 safely without throwing on malformed input.
     *
     * @param string $value Raw MIME header value
     *
     * @return string
     */
    private static function decodeMimeHeader(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        if (function_exists('mb_decode_mimeheader')) {
            $decoded = @mb_decode_mimeheader($trimmed);
            if (is_string($decoded) && $decoded !== '') {
                return trim($decoded);
            }
        }

        return $trimmed;
    }

    /**
     * Escapes quotes and backslashes for IMAP double-quoted string arguments.
     *
     * @param string $value Raw string value
     *
     * @return string
     */
    private static function escapeQuoted(string $value): string
    {
        $clean = str_replace(["\r", "\n"], '', $value);

        return str_replace(['\\', '"'], ['\\\\', '\\"'], $clean);
    }

    /**
     * Sends a single tagged IMAP command and reads responses (including literal `{size}` chunks)
     * until the matching tagged completion status line is received.
     *
     * @param resource $stream Active TLS IMAP socket stream
     * @param string   $tag    Unique IMAP command tag (e.g. `A001`)
     * @param string   $cmd    IMAP command excluding tag and CRLF
     *
     * @return array{ok: bool, raw: string}
     */
    private static function sendCommand($stream, string $tag, string $cmd): array
    {
        if (@fwrite($stream, "{$tag} {$cmd}\r\n") === false) {
            return ['ok' => false, 'raw' => ''];
        }

        $buffer   = '';
        $maxBytes = 262144;
        $ok       = false;

        while (! feof($stream) && strlen($buffer) < $maxBytes) {
            $line = fgets($stream, 16384);
            if ($line === false) {
                break;
            }
            $buffer .= $line;

            if (preg_match('/\{(\d+)\}\r?\n$/', $line, $litMatch)) {
                $literalLen = min((int) $litMatch[1], 65536);
                $remaining  = $literalLen;
                while ($remaining > 0 && ! feof($stream)) {
                    $chunk = fread($stream, $remaining);
                    if ($chunk === false || $chunk === '') {
                        break;
                    }
                    $buffer .= $chunk;
                    $remaining -= strlen($chunk);
                }
                continue;
            }

            if (preg_match('/^' . preg_quote($tag, '/') . '\s+(OK|NO|BAD)\b/i', ltrim($line), $statusMatch)) {
                $ok = strtoupper($statusMatch[1]) === 'OK';
                break;
            }
        }

        return ['ok' => $ok, 'raw' => $buffer];
    }

    /**
     * Parses integer UIDs from an IMAP `UID SEARCH` response payload.
     *
     * @param string $rawResponse Raw IMAP search response buffer
     *
     * @return list<int> Sorted ascending list of integer UIDs
     */
    private static function extractSearchUids(string $rawResponse): array
    {
        $uids = [];
        foreach (preg_split('/\r?\n/', $rawResponse) ?: [] as $line) {
            if (preg_match('/^\*\s+SEARCH\s*(.*)$/i', trim($line), $m)) {
                foreach (preg_split('/\s+/', trim($m[1])) ?: [] as $token) {
                    if ($token !== '' && ctype_digit($token) && (int) $token > 0) {
                        $uids[] = (int) $token;
                    }
                }
            }
        }

        $uids = array_values(array_unique($uids));
        sort($uids, SORT_NUMERIC);

        return $uids;
    }

    /**
     * Extracts literal `{length}` blocks sequentially from a `UID FETCH` response buffer.
     *
     * @param string $rawResponse Raw IMAP fetch response buffer
     *
     * @return list<string>
     */
    private static function extractFetchLiterals(string $rawResponse): array
    {
        $parts  = [];
        $offset = 0;
        $total  = strlen($rawResponse);

        while ($offset < $total) {
            if (! preg_match('/\{(\d+)\}\r?\n/', $rawResponse, $m, PREG_OFFSET_CAPTURE, $offset)) {
                break;
            }

            $len      = (int) $m[1][0];
            $litStart = $m[0][1] + strlen($m[0][0]);
            $parts[]  = substr($rawResponse, $litStart, $len);
            $offset   = $litStart + $len;
        }

        return $parts;
    }
}
