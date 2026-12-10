<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * AuditLogIntegrityLibrary — KVKK Sensitive-Field Redaction & Tamper-Evident Audit Log HMAC Chain.
 *
 * Redacts personal/secret attributes before serialization into `activity_logs.details` and links
 * successive entries via an `HMAC-SHA256` hash chain anchored to the application encryption key.
 */
final class AuditLogIntegrityLibrary
{
    /** @var string Mask value written into audit payloads for redacted fields */
    private const REDACTED_VALUE = '[REDACTED]';

    /** @var string Sentinel predecessor digest marking the start of an HMAC chain */
    private const GENESIS_PREV = 'GENESIS';

    /** @var list<string> Token metadata keys exempted from secret masking */
    private const SAFE_TOKEN_META_KEYS = [
        'token_id',
        'token_name',
        'token_count',
        'token_type',
    ];

    /**
     * Recursively masks sensitive keys (`password`, `secret`, `token`, `totp`, `iban`, etc.) in audit details.
     *
     * @param array<string, mixed>|null $details Raw audit payload array
     *
     * @return array<string, mixed>|null Redacted audit payload array
     */
    public static function redactDetails(?array $details): ?array
    {
        if ($details === null) {
            return null;
        }

        return self::redactArray($details);
    }

    /**
     * Derives the domain-separated 32-byte binary HMAC key from `Config\Encryption`.
     *
     * @return string 32-byte binary key
     */
    public static function resolveHmacKey(): string
    {
        $rawKey = '';
        try {
            $encCfg = config('Encryption');
            $rawKey = (string) ($encCfg->key ?? '');
        } catch (\Throwable $e) {
            $rawKey = '';
        }

        if ($rawKey === '') {
            $rawKey = (string) env('encryption.key', '');
        }

        if ($rawKey === '') {
            $rawKey = 'ci4shield-audit-fallback:' . APPPATH;
        }

        return hash_hmac('sha256', 'ci4shield:activity_logs:hmac:v1', $rawKey, true);
    }

    /**
     * Computes a deterministic `HMAC-SHA256` signature for an `activity_logs` entry.
     *
     * @param string               $prevHmac                  Predecessor entry HMAC (`GENESIS` for chain start)
     * @param int|null             $userId                    Acting Shield user ID
     * @param string               $module                    Target module or table identifier
     * @param string               $action                    Audit action name
     * @param int                  $recordId                  Affected record ID
     * @param string               $ipAddress                 Client IP address
     * @param array<string, mixed> $cleanDetailsNoIntegrity   Redacted `details` payload excluding `_integrity`
     *
     * @return string 64-character lowercase hexadecimal HMAC digest
     */
    public static function computeEntryHmac(
        string $prevHmac,
        ?int $userId,
        string $module,
        string $action,
        int $recordId,
        string $ipAddress,
        array $cleanDetailsNoIntegrity
    ): string {
        unset($cleanDetailsNoIntegrity['_integrity']);
        $sortedDetails = self::normalizeForSigning($cleanDetailsNoIntegrity);
        $detailsJson   = json_encode($sortedDetails, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($detailsJson === false) {
            $detailsJson = '{}';
        }

        $canonical = implode('|', [
            'v1',
            $prevHmac !== '' ? $prevHmac : self::GENESIS_PREV,
            (string) ($userId ?? 0),
            $module,
            $action,
            (string) $recordId,
            $ipAddress !== '' ? $ipAddress : '127.0.0.1',
            $detailsJson,
        ]);

        return hash_hmac('sha256', $canonical, self::resolveHmacKey());
    }

    /**
     * Redacts sensitive fields, appends the chained `_integrity` envelope, and JSON-encodes `activity_logs.details`.
     *
     * @param BaseConnection|null       $db        Optional DB connection
     * @param int|null                  $userId    Acting Shield user ID
     * @param string                    $module    Module or table key
     * @param string                    $action    Action key
     * @param int                       $recordId  Affected record ID
     * @param string                    $ipAddress Client IP address
     * @param array<string, mixed>|null $details   Raw audit details
     *
     * @return string JSON string containing redacted details and `_integrity` HMAC envelope
     */
    public static function encodeProtectedDetails(
        ?BaseConnection $db,
        ?int $userId,
        string $module,
        string $action,
        int $recordId,
        string $ipAddress,
        ?array $details
    ): string {
        $clean = self::redactDetails($details) ?? [];
        unset($clean['_integrity']);

        $safeIp   = $ipAddress !== '' ? $ipAddress : '127.0.0.1';
        $prevHmac = self::resolveLatestChainHmac($db);
        $hmac     = self::computeEntryHmac($prevHmac, $userId, $module, $action, $recordId, $safeIp, $clean);

        $clean['_integrity'] = [
            'v'    => 1,
            'alg'  => 'HMAC-SHA256',
            'prev' => $prevHmac,
            'hmac' => $hmac,
        ];

        $encoded = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $encoded !== false ? $encoded : '{}';
    }

    /**
     * Verifies the HMAC signature (and optional predecessor link) of a single `activity_logs` row.
     *
     * @param array<string, mixed> $row              Raw or decoded `activity_logs` row
     * @param string|null          $expectedPrevHmac Optional expected predecessor HMAC
     *
     * @return string `'verified'`, `'tampered'`, or `'unsigned'`
     */
    public static function verifyRow(array $row, ?string $expectedPrevHmac = null): string
    {
        $details = self::extractDetailsArray($row);
        $meta    = $details['_integrity'] ?? null;
        if (! is_array($meta)) {
            return 'unsigned';
        }

        $actualHmac = (string) ($meta['hmac'] ?? '');
        $prevHmac   = (string) ($meta['prev'] ?? '');
        if (! self::isValidHexHmac($actualHmac)) {
            return 'tampered';
        }
        if ($prevHmac !== self::GENESIS_PREV && ! self::isValidHexHmac($prevHmac)) {
            return 'tampered';
        }
        if ($expectedPrevHmac !== null && ! hash_equals($expectedPrevHmac, $prevHmac)) {
            return 'tampered';
        }

        $clean = $details;
        unset($clean['_integrity']);

        $userId = isset($row['user_id']) && $row['user_id'] !== null && $row['user_id'] !== ''
            ? (int) $row['user_id']
            : null;
        $computed = self::computeEntryHmac(
            $prevHmac,
            $userId,
            (string) ($row['module'] ?? ''),
            (string) ($row['action'] ?? ''),
            (int) ($row['record_id'] ?? 0),
            (string) ($row['ip_address'] ?? '127.0.0.1'),
            $clean
        );

        return hash_equals($computed, $actualHmac) ? 'verified' : 'tampered';
    }

    /**
     * Audits integrity across the most recent `$limit` rows of `activity_logs`.
     *
     * @param int                 $limit Maximum rows to verify (10..1000)
     * @param BaseConnection|null $db    Optional DB connection
     *
     * @return array{
     *   valid: bool,
     *   checkedCount: int,
     *   signedCount: int,
     *   legacyUnsignedCount: int,
     *   tamperedCount: int,
     *   brokenLinkCount: int,
     *   unsignedGapCount: int,
     *   firstBrokenId: int|null,
     *   verifiedAt: string
     * }
     */
    public static function verifyChain(int $limit = 200, ?BaseConnection $db = null): array
    {
        $safeLimit = max(10, min(1000, $limit));
        $conn      = self::resolveConnection($db);
        if ($conn === null || ! $conn->tableExists('activity_logs')) {
            return [
                'valid'               => true,
                'checkedCount'        => 0,
                'signedCount'         => 0,
                'legacyUnsignedCount' => 0,
                'tamperedCount'       => 0,
                'brokenLinkCount'     => 0,
                'unsignedGapCount'    => 0,
                'firstBrokenId'       => null,
                'verifiedAt'          => date('Y-m-d H:i:s'),
            ];
        }

        $rows = $conn->table('activity_logs')
            ->select('id, user_id, module, action, record_id, details, ip_address, created_at')
            ->orderBy('id', 'DESC')
            ->limit($safeLimit + 1)
            ->get()
            ->getResultArray();

        $rows = array_reverse($rows);

        $expectedPrev = null;
        if (count($rows) > $safeLimit) {
            $predecessor = array_shift($rows);
            if (is_array($predecessor)) {
                $predDetails = self::extractDetailsArray($predecessor);
                $predMeta    = $predDetails['_integrity'] ?? null;
                if (is_array($predMeta) && self::verifyRow($predecessor) === 'verified') {
                    $expectedPrev = (string) $predMeta['hmac'];
                }
            }
        }

        $anchorHmac          = self::readChainAnchorHmac();
        $signedCount         = 0;
        $legacyUnsignedCount = 0;
        $tamperedCount       = 0;
        $brokenLinkCount     = 0;
        $unsignedGapCount    = 0;
        $firstBrokenId       = null;
        $chainStarted        = $expectedPrev !== null;

        foreach ($rows as $row) {
            $rowId   = (int) ($row['id'] ?? 0);
            $details = self::extractDetailsArray($row);
            $meta    = $details['_integrity'] ?? null;

            if (! is_array($meta)) {
                if ($chainStarted) {
                    $unsignedGapCount++;
                    if ($firstBrokenId === null) {
                        $firstBrokenId = $rowId;
                    }
                } else {
                    $legacyUnsignedCount++;
                }
                continue;
            }

            $signedCount++;
            $chainStarted = true;
            $prevHmac     = (string) ($meta['prev'] ?? '');
            $actualHmac   = (string) ($meta['hmac'] ?? '');

            $rowCheck = self::verifyRow($row);
            if ($rowCheck !== 'verified') {
                $tamperedCount++;
                if ($firstBrokenId === null) {
                    $firstBrokenId = $rowId;
                }
            } elseif ($expectedPrev !== null) {
                if (! hash_equals($expectedPrev, $prevHmac)) {
                    $brokenLinkCount++;
                    if ($firstBrokenId === null) {
                        $firstBrokenId = $rowId;
                    }
                }
            } else {
                $validStart = $prevHmac === self::GENESIS_PREV
                    || ($anchorHmac !== '' && hash_equals($anchorHmac, $prevHmac));
                if (! $validStart) {
                    $brokenLinkCount++;
                    if ($firstBrokenId === null) {
                        $firstBrokenId = $rowId;
                    }
                }
            }

            if (self::isValidHexHmac($actualHmac)) {
                $expectedPrev = $actualHmac;
            }
        }

        return [
            'valid'               => ($tamperedCount === 0 && $brokenLinkCount === 0 && $unsignedGapCount === 0),
            'checkedCount'        => count($rows),
            'signedCount'         => $signedCount,
            'legacyUnsignedCount' => $legacyUnsignedCount,
            'tamperedCount'       => $tamperedCount,
            'brokenLinkCount'     => $brokenLinkCount,
            'unsignedGapCount'    => $unsignedGapCount,
            'firstBrokenId'       => $firstBrokenId,
            'verifiedAt'          => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Purges `activity_logs` records older than `$days` (clamped >= 30) while preserving
     * the last purged entry's HMAC signature as the chain anchor for surviving entries.
     *
     * @param int                 $days Retention window in days
     * @param BaseConnection|null $db   Optional DB connection
     *
     * @return int Number of deleted rows
     */
    public static function purgeExpiredLogs(int $days = 90, ?BaseConnection $db = null): int
    {
        $conn = self::resolveConnection($db);
        if ($conn === null || ! $conn->tableExists('activity_logs')) {
            return 0;
        }

        $safeDays = max(30, $days);
        $cutoff   = date('Y-m-d H:i:s', time() - ($safeDays * 86400));

        $lastPurged = $conn->table('activity_logs')
            ->select('id, details')
            ->where('created_at <', $cutoff)
            ->like('details', '"_integrity"', 'both')
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        if (is_array($lastPurged)) {
            $details = self::extractDetailsArray($lastPurged);
            $hmac    = (string) ($details['_integrity']['hmac'] ?? '');
            if (self::isValidHexHmac($hmac)) {
                self::saveChainAnchorHmac($hmac);
            }
        }

        $conn->table('activity_logs')
            ->where('created_at <', $cutoff)
            ->delete();

        return (int) $conn->affectedRows();
    }

    /**
     * Recursively redacts sensitive keys inside an associative or indexed array.
     *
     * @param array<int|string, mixed> $data Input data array
     *
     * @return array<int|string, mixed> Redacted data array
     */
    private static function redactArray(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $keyStr = is_string($key) ? $key : (string) $key;
            if (is_string($key) && self::isSensitiveKey($keyStr)) {
                if (is_array($value) && (array_key_exists('old', $value) || array_key_exists('new', $value))) {
                    $out[$key] = [
                        'old' => self::REDACTED_VALUE,
                        'new' => self::REDACTED_VALUE,
                    ];
                } else {
                    $out[$key] = self::REDACTED_VALUE;
                }
                continue;
            }

            $out[$key] = is_array($value) ? self::redactArray($value) : $value;
        }

        return $out;
    }

    /**
     * Checks whether a field name holds credentials, tokens, secrets, or sensitive PII.
     *
     * @param string $key Field or array key name
     *
     * @return bool
     */
    private static function isSensitiveKey(string $key): bool
    {
        $lower = strtolower(trim($key));
        if ($lower === '' || in_array($lower, self::SAFE_TOKEN_META_KEYS, true)) {
            return false;
        }

        $exactKeys = [
            'password',
            'passwd',
            'pwd',
            'secret',
            'secret2',
            'raw_token',
            'rawsecretkey',
            'authorization',
            'cookie',
            'encryption_key',
            'api_key',
            'apikey',
            'private_key',
            'credit_card',
            'cvv',
            'iban',
            'tckimlik',
            'tc_kimlik',
            'tc_kimlik_no',
        ];
        if (in_array($lower, $exactKeys, true)) {
            return true;
        }

        $fragments = [
            'password',
            'passwd',
            'secret',
            'raw_token',
            'recovery_code',
            'totp',
            'two_factor',
            'smtp_pass',
            'encryption_key',
            'private_key',
            'credit_card',
            'tc_kimlik',
        ];
        foreach ($fragments as $frag) {
            if (str_contains($lower, $frag)) {
                return true;
            }
        }

        return str_contains($lower, 'token');
    }

    /**
     * Recursively normalizes associative array key ordering for canonical JSON HMAC hashing.
     *
     * @param mixed $value Arbitrary value inside details payload
     *
     * @return mixed Deterministically ordered value
     */
    private static function normalizeForSigning(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $normalized = [];
        foreach ($value as $k => $v) {
            $normalized[$k] = self::normalizeForSigning($v);
        }

        if (! array_is_list($normalized)) {
            ksort($normalized);
        }

        return $normalized;
    }

    /**
     * Queries the latest signed entry in `activity_logs` to retrieve its HMAC as chain predecessor.
     *
     * @param BaseConnection|null $db Optional DB connection
     *
     * @return string Latest HMAC or `GENESIS`
     */
    private static function resolveLatestChainHmac(?BaseConnection $db): string
    {
        $conn = self::resolveConnection($db);
        if ($conn === null || ! $conn->tableExists('activity_logs')) {
            return self::GENESIS_PREV;
        }

        try {
            $row = $conn->table('activity_logs')
                ->select('id, details')
                ->like('details', '"_integrity"', 'both')
                ->orderBy('id', 'DESC')
                ->limit(1)
                ->get()
                ->getRowArray();

            if (is_array($row)) {
                $details = self::extractDetailsArray($row);
                $hmac    = (string) ($details['_integrity']['hmac'] ?? '');
                if (self::isValidHexHmac($hmac)) {
                    return $hmac;
                }
            }
        } catch (\Throwable $e) {
            return self::GENESIS_PREV;
        }

        return self::GENESIS_PREV;
    }

    /**
     * Extracts decoded `details` array from a raw DB or model audit row.
     *
     * @param array<string, mixed> $row Activity log row
     *
     * @return array<string, mixed>
     */
    private static function extractDetailsArray(array $row): array
    {
        if (isset($row['raw_details']) && is_string($row['raw_details']) && $row['raw_details'] !== '') {
            $decoded = json_decode($row['raw_details'], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $raw = $row['details'] ?? null;
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    /**
     * Validates that a string is a 64-character hexadecimal SHA-256 HMAC digest.
     *
     * @param string $value Candidate HMAC string
     *
     * @return bool
     */
    private static function isValidHexHmac(string $value): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/', $value) === 1;
    }

    /**
     * Resolves an active database connection safely.
     *
     * @param BaseConnection|null $db Optional DB connection
     *
     * @return BaseConnection|null
     */
    private static function resolveConnection(?BaseConnection $db): ?BaseConnection
    {
        try {
            return $db ?? Database::connect();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Reads the persisted chain anchor HMAC stored during retention purges.
     *
     * @return string Anchor HMAC digest or empty string
     */
    private static function readChainAnchorHmac(): string
    {
        try {
            helper('setting');

            return trim((string) (setting('Security.auditChainAnchorHmac') ?? ''));
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Persists the latest purged signed entry HMAC as chain anchor in CodeIgniter Settings.
     *
     * @param string $hmac 64-character hex HMAC digest
     *
     * @return void
     */
    private static function saveChainAnchorHmac(string $hmac): void
    {
        try {
            service('settings')->set('Security.auditChainAnchorHmac', $hmac);
        } catch (\Throwable $e) {
            log_message('error', '[AuditLogIntegrityLibrary] Failed to persist chain anchor: {msg}', ['msg' => $e->getMessage()]);
        }
    }
}
