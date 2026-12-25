<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use RuntimeException;

/**
 * SettingsPersistenceLibrary — Transactional SQL Persistence Helper for `CachedDatabaseHandler`.
 *
 * Encapsulates single-row and batched upsert/delete SQL queries against the official `settings`
 * table so `CachedDatabaseHandler` stays focused on cache orchestration and well below the
 * `< 700`-line module file cap.
 */
final class SettingsPersistenceLibrary
{
    /**
     * Cache payload schema version for forward-compatible deserialization.
     *
     * @var int
     */
    private const CACHE_ENVELOPE_VERSION = 1;

    /**
     * Reads a versioned context snapshot from CI4 Cache.
     *
     * @param string $cacheKey PSR-6 safe cache key
     *
     * @return array<string, array<string, mixed>>|null Parsed map on hit, `null` on miss
     */
    public static function readCacheEnvelope(string $cacheKey): ?array
    {
        try {
            $cached = cache()->get($cacheKey);
            if (
                is_array($cached)
                && ($cached['v'] ?? null) === self::CACHE_ENVELOPE_VERSION
                && is_array($cached['rows'] ?? null)
            ) {
                return $cached['rows'];
            }
        } catch (\Throwable $e) {
            // Fall through to DB read when cache backend fails
        }

        return null;
    }

    /**
     * Saves a versioned context snapshot into CI4 Cache.
     *
     * @param string                              $cacheKey PSR-6 safe cache key
     * @param array<string, array<string, mixed>> $rows     Parsed settings map
     * @param int                                 $ttl      Cache TTL in seconds
     *
     * @return void
     */
    public static function writeCacheEnvelope(string $cacheKey, array $rows, int $ttl): void
    {
        try {
            cache()->save(
                $cacheKey,
                [
                    'v'    => self::CACHE_ENVELOPE_VERSION,
                    'rows' => $rows,
                ],
                $ttl
            );
        } catch (\Throwable $e) {
            // Non-fatal if cache driver is read-only or unavailable
        }
    }

    /**
     * Deletes a single cache key safely without throwing when the backend is unavailable.
     *
     * @param string $cacheKey PSR-6 safe cache key
     *
     * @return void
     */
    public static function deleteCacheKey(string $cacheKey): void
    {
        try {
            cache()->delete($cacheKey);
        } catch (\Throwable $e) {
            // Non-fatal if cache backend fails
        }
    }

    /**
     * Fetches raw rows from the `settings` table for a single context or a context + general pair.
     *
     * @param BaseConnection $db          Active database connection
     * @param string         $table       Settings table name
     * @param string|null    $context     Target context (`null` for general only)
     * @param bool           $needGeneral Whether `context IS NULL` rows must also be included
     *
     * @return list<object>
     *
     * @throws RuntimeException For database read failures
     */
    public static function fetchRows(BaseConnection $db, string $table, ?string $context, bool $needGeneral): array
    {
        $builder = $db->table($table)->select('class, key, value, type, context');

        if ($context === null) {
            $builder->where('context', null);
        } elseif ($needGeneral) {
            $builder->where('context', $context)->orWhere('context', null);
        } else {
            $builder->where('context', $context);
        }

        $result = $builder->get();
        if (is_bool($result)) {
            throw new RuntimeException($db->error()['message'] ?? 'Error reading from database.');
        }

        return $result->getResultObject();
    }

    /**
     * Parses a stored database setting value safely according to its recorded PHP type.
     * Never invokes `unserialize()` on scalar string rows (`CWE-502` protection) and
     * restricts `array` deserialization to `['allowed_classes' => false]`.
     *
     * @param mixed                       $value        Raw database column value
     * @param string                      $type         Recorded PHP `gettype()` string
     * @param callable(mixed): bool       $isSerialized Handler `isSerialized()` checker
     * @param callable(mixed, string): mixed $fallback  Handler `parseValue()` fallback
     *
     * @return mixed
     */
    public static function safeParseValue(mixed $value, string $type, callable $isSerialized, callable $fallback): mixed
    {
        if ($type === 'NULL') {
            return null;
        }
        if ($type === 'boolean') {
            if (is_bool($value)) {
                return $value;
            }

            return is_string($value) ? ($value === '1' || strtolower($value) === 'true') : (bool) $value;
        }
        if ($type === 'integer') {
            return (int) $value;
        }
        if ($type === 'double') {
            return (float) $value;
        }
        if ($type === 'string') {
            return (string) $value;
        }
        if ($type === 'array') {
            if (is_array($value)) {
                return $value;
            }
            if (is_string($value) && $isSerialized($value)) {
                $decoded = @unserialize($value, ['allowed_classes' => false]);

                return is_array($decoded) ? $decoded : [];
            }

            return (array) $value;
        }
        if ($type === 'object') {
            if (is_object($value)) {
                return $value;
            }
            if (is_string($value) && $isSerialized($value)) {
                $decoded = @unserialize($value);

                return is_object($decoded) ? $decoded : (object) $decoded;
            }

            return (object) $value;
        }

        return $fallback($value, $type);
    }

    /**
     * Persists a single setting row (update if `$exists` is true, insert otherwise).
     *
     * @param BaseConnection $db       Active database connection
     * @param string         $table    Settings table name
     * @param string         $class    Config class or group name
     * @param string         $property Property key
     * @param mixed          $prepared Serialized/normalized value for storage
     * @param string         $type     PHP `gettype()` string
     * @param string|null    $context  Optional context identifier
     * @param bool           $exists   Whether the row already exists in storage
     *
     * @return void
     *
     * @throws RuntimeException For database write failures
     */
    public static function persistSingle(
        BaseConnection $db,
        string $table,
        string $class,
        string $property,
        mixed $prepared,
        string $type,
        ?string $context,
        bool $exists
    ): void {
        $time = Time::now()->format('Y-m-d H:i:s');

        if ($exists) {
            $result = $db->table($table)
                ->where('class', $class)
                ->where('key', $property)
                ->where('context', $context)
                ->update([
                    'value'      => $prepared,
                    'type'       => $type,
                    'context'    => $context,
                    'updated_at' => $time,
                ]);
        } else {
            $result = $db->table($table)
                ->insert([
                    'class'      => $class,
                    'key'        => $property,
                    'value'      => $prepared,
                    'type'       => $type,
                    'context'    => $context,
                    'created_at' => $time,
                    'updated_at' => $time,
                ]);
        }

        if ($result !== true) {
            throw new RuntimeException($db->error()['message'] ?? 'Error writing to the database.');
        }
    }

    /**
     * Deletes a single setting row from the database table.
     *
     * @param BaseConnection $db       Active database connection
     * @param string         $table    Settings table name
     * @param string         $class    Config class or group name
     * @param string         $property Property key
     * @param string|null    $context  Optional context identifier
     *
     * @return void
     *
     * @throws RuntimeException For database write failures
     */
    public static function persistForget(
        BaseConnection $db,
        string $table,
        string $class,
        string $property,
        ?string $context
    ): void {
        $result = $db->table($table)
            ->where('class', $class)
            ->where('key', $property)
            ->where('context', $context)
            ->delete();

        if (! $result) {
            throw new RuntimeException($db->error()['message'] ?? 'Error writing to the database.');
        }
    }

    /**
     * Prepares database rows for batch upsert operations.
     *
     * @param list<array{class: string, property: string, value: mixed}> $settings     Setting batch
     * @param string|null                                                $context      Optional context identifier
     * @param callable(mixed): mixed                                     $valueEncoder Value serializer callback
     *
     * @return list<array{class: string, key: string, value: mixed, type: string, context: string|null, created_at: string, updated_at: string}>
     */
    public static function prepareUpsertRows(array $settings, ?string $context, callable $valueEncoder): array
    {
        $time = Time::now()->format('Y-m-d H:i:s');
        $rows = [];

        foreach ($settings as $setting) {
            $rows[] = [
                'class'      => $setting['class'],
                'key'        => $setting['property'],
                'value'      => $valueEncoder($setting['value']),
                'type'       => gettype($setting['value']),
                'context'    => $context,
                'created_at' => $time,
                'updated_at' => $time,
            ];
        }

        return $rows;
    }

    /**
     * Prepares database rows for batch delete operations.
     *
     * @param list<array{class: string, property: string}> $settings Setting keys to delete
     * @param string|null                                  $context  Optional context identifier
     *
     * @return list<array{class: string, key: string, context: string|null}>
     */
    public static function prepareDeleteRows(array $settings, ?string $context): array
    {
        $rows = [];

        foreach ($settings as $setting) {
            $rows[] = [
                'class'   => $setting['class'],
                'key'     => $setting['property'],
                'context' => $context,
            ];
        }

        return $rows;
    }

    /**
     * Persists prepared upserts and deletes inside a single database transaction.
     *
     * @param BaseConnection                                                                                                                     $db      Active database connection
     * @param string                                                                                                                             $table   Settings table name
     * @param list<array{class: string, key: string, value: mixed, type: string, context: string|null, created_at: string, updated_at: string}> $upserts Rows to upsert
     * @param list<array{class: string, key: string, context: string|null}>                                                                     $deletes Rows to delete
     *
     * @return void
     *
     * @throws RuntimeException When the transaction fails
     */
    public static function persistRows(BaseConnection $db, string $table, array $upserts, array $deletes): void
    {
        if ($upserts === [] && $deletes === []) {
            return;
        }

        $db->transStart();

        if ($upserts !== []) {
            $selectBuilder = $db->table($table);
            self::applyOrWhereConditions($selectBuilder, $upserts);
            $existing = $selectBuilder->get()->getResultArray();

            $existingMap = [];
            foreach ($existing as $row) {
                $compositeKey               = self::buildCompositeKey((string) $row['class'], (string) $row['key'], $row['context']);
                $existingMap[$compositeKey] = $row['id'];
            }

            $inserts = [];
            $updates = [];

            foreach ($upserts as $row) {
                $compositeKey = self::buildCompositeKey($row['class'], $row['key'], $row['context']);
                if (isset($existingMap[$compositeKey])) {
                    $updates[] = [
                        'id'         => $existingMap[$compositeKey],
                        'value'      => $row['value'],
                        'type'       => $row['type'],
                        'updated_at' => $row['updated_at'],
                    ];
                } else {
                    $inserts[] = $row;
                }
            }

            if ($inserts !== []) {
                $db->table($table)->insertBatch($inserts);
            }
            if ($updates !== []) {
                $db->table($table)->updateBatch($updates, 'id');
            }
        }

        if ($deletes !== []) {
            $deleteBuilder = $db->table($table);
            self::applyOrWhereConditions($deleteBuilder, $deletes);
            $deleteBuilder->delete();
        }

        $db->transComplete();

        if ($db->transStatus() === false) {
            throw new RuntimeException('Failed to persist settings to database.');
        }
    }

    /**
     * Builds a deterministic composite lookup key for `(class, key, context)`.
     *
     * @param string      $class   Config class or group name
     * @param string      $key     Property key
     * @param string|null $context Optional context identifier
     *
     * @return string
     */
    public static function buildCompositeKey(string $class, string $key, ?string $context): string
    {
        return $class . '::' . $key . ($context === null ? '' : '::' . $context);
    }

    /**
     * Appends grouped `OR WHERE` conditions for batch lookup or deletion on a fresh builder.
     *
     * @param BaseBuilder                                               $builder Fresh Query Builder instance
     * @param list<array{class: string, key: string, context: ?string}> $rows    Rows to match
     *
     * @return void
     */
    private static function applyOrWhereConditions(BaseBuilder $builder, array $rows): void
    {
        foreach ($rows as $row) {
            $builder->orGroupStart();
            $builder
                ->where('class', $row['class'])
                ->where('key', $row['key'])
                ->where('context', $row['context']);
            $builder->groupEnd();
        }
    }
}
