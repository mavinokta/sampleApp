<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Handlers;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use CodeIgniter\Settings\Config\Settings;
use CodeIgniter\Settings\Handlers\BaseHandler;
use Config\Database;
use Modules\ModuleMng\Libraries\ModuleDiscoveryLibrary;
use Modules\SettingsMng\Libraries\SettingsPersistenceLibrary;
use RuntimeException;
use Throwable;

/**
 * Cache-backed Database Settings Handler (`DEBT-10`).
 *
 * Serves warm global (`context IS NULL`) and contextual (`user:{id}`) settings directly from
 * CI4 Cache (`settings_ctx_*`) with zero SQL queries and lazy DB connection initialization.
 */
final class CachedDatabaseHandler extends BaseHandler
{
    /** @var string Common cache key prefix matched by `SettingsStateLibrary::flushAllSystemCaches()` (`settings_*`) */
    public const CACHE_KEY_PREFIX = 'settings_ctx_';

    /** @var int Default cache TTL in seconds when `Config\Settings::$database['cacheTTL']` is omitted */
    public const DEFAULT_CACHE_TTL = 3600;

    /** @var int In-process invalidation generation incremented by `clearCache()` / `invalidateContext()` */
    private static int $cacheGeneration = 0;

    /** @var Settings Active Settings configuration object */
    private readonly Settings $config;

    /** @var string Database table name for settings persistence */
    private readonly string $table;

    /** @var string|null Optional database connection group name (`null` uses default group) */
    private readonly ?string $group;

    /** @var int Effective CI4 cache TTL in seconds (`0` disables persistent cache) */
    private readonly int $cacheTtl;

    /** @var BaseConnection|null Lazily initialized database connection */
    private ?BaseConnection $db = null;

    /** @var bool Whether writes are deferred until `post_system` */
    private bool $deferWrites = false;

    /** @var array<string, array{class: string, property: string, value: mixed, context: string|null, delete: bool}> Queued deferred writes */
    private array $pendingProperties = [];

    /** @var array<string, array<string, mixed>> Parsed in-memory store for global (`context IS NULL`) settings */
    private array $general = [];

    /** @var array<string, array<string, array<string, mixed>>> Parsed in-memory store for contextual settings */
    private array $contexts = [];

    /** @var bool Whether global settings have been hydrated in this instance */
    private bool $hydratedGeneral = false;

    /** @var array<string, true> Map of contextual keys hydrated in this instance */
    private array $hydratedContexts = [];

    /** @var int Last observed `self::$cacheGeneration` synchronized with this instance */
    private int $syncedGeneration = 0;

    /**
     * Initializes handler configuration lazily without opening a database connection.
     */
    public function __construct()
    {
        $this->config           = config('Settings');
        $this->table            = (string) ($this->config->database['table'] ?? 'settings');
        $rawGroup               = $this->config->database['group'] ?? null;
        $this->group            = is_string($rawGroup) && $rawGroup !== '' ? $rawGroup : null;
        $this->cacheTtl         = max(0, (int) ($this->config->database['cacheTTL'] ?? self::DEFAULT_CACHE_TTL));
        $this->syncedGeneration = self::$cacheGeneration;
        $this->deferWrites      = (bool) ($this->config->database['deferWrites'] ?? false);

        if ($this->deferWrites) {
            Events::on('post_system', $this->persistPendingProperties(...));
        }
    }

    /**
     * Builds a PSR-6 safe CI4 Cache key for a settings context (`null` or contextual string).
     *
     * @param string|null $context Context identifier (`null` for global settings)
     * @param string|null $table   Optional settings table override
     * @param string|null $group   Optional database group override
     *
     * @return string Cache key prefixed with `settings_ctx_`
     */
    public static function buildStaticCacheKey(?string $context = null, ?string $table = null, ?string $group = null): string
    {
        if ($table === null) {
            try {
                $cfg   = config('Settings');
                $table = (string) ($cfg->database['table'] ?? 'settings');
                if ($group === null) {
                    $rawGroup = $cfg->database['group'] ?? null;
                    $group    = is_string($rawGroup) && $rawGroup !== '' ? $rawGroup : null;
                }
            } catch (Throwable $e) {
                $table = 'settings';
            }
        }

        $suffix = ($group === null && $table === 'settings')
            ? ''
            : '_' . substr(hash('sha256', (string) $group . '|' . $table), 0, 12);

        if ($context === null) {
            return self::CACHE_KEY_PREFIX . 'general_v1' . $suffix;
        }

        return self::CACHE_KEY_PREFIX . 'v1_' . hash('sha256', $context) . $suffix;
    }

    /**
     * Invalidates a single settings context in CI4 Cache and advances the in-process generation.
     *
     * @param string|null $context Context identifier (`null` for global settings)
     * @param string|null $table   Optional settings table override
     * @param string|null $group   Optional database group override
     *
     * @return void
     */
    public static function invalidateContext(?string $context = null, ?string $table = null, ?string $group = null): void
    {
        self::$cacheGeneration++;

        try {
            cache()->delete(self::buildStaticCacheKey($context, $table, $group));
        } catch (Throwable $e) {
            // Non-fatal when cache backend is unavailable
        }
    }

    /**
     * Clears global and contextual `settings_ctx_*` cache entries and advances `$cacheGeneration`
     * without resetting `Services::$mocks['settings']`.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::$cacheGeneration++;

        try {
            $cache = cache();
            $cache->delete(self::buildStaticCacheKey(null));
            $cache->deleteMatching(self::CACHE_KEY_PREFIX . '*');
        } catch (Throwable $e) {
            // Pattern deletion is unsupported on Memcached/APCu; explicit general delete above already ran
        }
    }

    /**
     * Checks whether this handler has a stored value for `$class::$property` in `$context`.
     *
     * @param string      $class    Target config class or group name
     * @param string      $property Property key
     * @param string|null $context  Optional context identifier
     *
     * @return bool
     */
    public function has(string $class, string $property, ?string $context = null): bool
    {
        $this->hydrate($context);

        return $this->hasStored($class, $property, $context);
    }

    /**
     * Retrieves a stored value for `$class::$property` in `$context`.
     *
     * @param string      $class    Target config class or group name
     * @param string      $property Property key
     * @param string|null $context  Optional context identifier
     *
     * @return mixed
     */
    public function get(string $class, string $property, ?string $context = null)
    {
        $this->hydrate($context);

        return $this->getStored($class, $property, $context);
    }

    /**
     * Persists a single setting value and invalidates its persistent cache entry.
     *
     * @param string      $class    Target config class or group name
     * @param string      $property Property key
     * @param mixed       $value    Value to persist
     * @param string|null $context  Optional context identifier
     *
     * @return void
     */
    public function set(string $class, string $property, $value = null, ?string $context = null): void
    {
        if ($this->deferWrites) {
            $this->hydrate($context);
            $this->markPending($class, $property, $value, $context);
            $this->setStored($class, $property, $value, $context);

            return;
        }

        $exists = $this->has($class, $property, $context);
        SettingsPersistenceLibrary::persistSingle(
            $this->db(),
            $this->table,
            $class,
            $property,
            $this->prepareValue($value),
            gettype($value),
            $context,
            $exists
        );
        $this->setStored($class, $property, $value, $context);
        SettingsPersistenceLibrary::deleteCacheKey(self::buildStaticCacheKey($context, $this->table, $this->group));
    }

    /**
     * Persists multiple settings in one transaction and invalidates their persistent cache entry.
     *
     * @param list<array{class: string, property: string, value: mixed}> $settings Setting batch
     * @param string|null                                                $context  Optional context identifier
     *
     * @return void
     */
    public function setMany(array $settings, ?string $context = null): void
    {
        if ($settings === []) {
            return;
        }

        if ($this->deferWrites) {
            $this->hydrate($context);
            foreach ($settings as $setting) {
                $this->markPending($setting['class'], $setting['property'], $setting['value'], $context);
                $this->setStored($setting['class'], $setting['property'], $setting['value'], $context);
            }

            return;
        }

        $upserts = SettingsPersistenceLibrary::prepareUpsertRows(
            $settings,
            $context,
            fn (mixed $val): mixed => $this->prepareValue($val)
        );
        SettingsPersistenceLibrary::persistRows($this->db(), $this->table, $upserts, []);
        foreach ($settings as $setting) {
            $this->setStored($setting['class'], $setting['property'], $setting['value'], $context);
        }
        SettingsPersistenceLibrary::deleteCacheKey(self::buildStaticCacheKey($context, $this->table, $this->group));
    }

    /**
     * Deletes a single setting from persistent storage, local memory, and CI4 Cache.
     *
     * @param string      $class    Target config class or group name
     * @param string      $property Property key
     * @param string|null $context  Optional context identifier
     *
     * @return void
     */
    public function forget(string $class, string $property, ?string $context = null): void
    {
        $this->hydrate($context);

        if ($this->deferWrites) {
            $this->markPending($class, $property, null, $context, true);
            $this->forgetStored($class, $property, $context);

            return;
        }

        SettingsPersistenceLibrary::persistForget($this->db(), $this->table, $class, $property, $context);
        $this->forgetStored($class, $property, $context);
        SettingsPersistenceLibrary::deleteCacheKey(self::buildStaticCacheKey($context, $this->table, $this->group));
    }

    /**
     * Deletes multiple settings in one transaction and invalidates their persistent cache entry.
     *
     * @param list<array{class: string, property: string}> $settings Setting keys to forget
     * @param string|null                                  $context  Optional context identifier
     *
     * @return void
     */
    public function forgetMany(array $settings, ?string $context = null): void
    {
        if ($settings === []) {
            return;
        }

        $this->hydrate($context);

        if ($this->deferWrites) {
            foreach ($settings as $setting) {
                $this->markPending($setting['class'], $setting['property'], null, $context, true);
                $this->forgetStored($setting['class'], $setting['property'], $context);
            }

            return;
        }

        $deletes = SettingsPersistenceLibrary::prepareDeleteRows($settings, $context);
        SettingsPersistenceLibrary::persistRows($this->db(), $this->table, [], $deletes);
        foreach ($settings as $setting) {
            $this->forgetStored($setting['class'], $setting['property'], $context);
        }
        SettingsPersistenceLibrary::deleteCacheKey(self::buildStaticCacheKey($context, $this->table, $this->group));
    }

    /**
     * Truncates the settings table and clears both local memory and all cached contexts.
     *
     * @return void
     */
    public function flush(): void
    {
        $this->db()->table($this->table)->truncate();

        $this->general           = [];
        $this->contexts          = [];
        $this->hydratedGeneral   = false;
        $this->hydratedContexts  = [];
        $this->pendingProperties = [];

        self::clearCache();
        $this->syncedGeneration = self::$cacheGeneration;
    }

    /**
     * Persists deferred writes during `post_system` and invalidates affected context cache keys.
     *
     * @return void
     */
    public function persistPendingProperties(): void
    {
        if ($this->pendingProperties === []) {
            return;
        }

        $time            = Time::now()->format('Y-m-d H:i:s');
        $deletes         = [];
        $upserts         = [];
        $touchedContexts = [];
        $touchedGeneral  = false;

        foreach ($this->pendingProperties as $info) {
            if ($info['context'] === null) {
                $touchedGeneral = true;
            } else {
                $touchedContexts[$info['context']] = true;
            }

            if ($info['delete']) {
                $deletes[] = [
                    'class'   => $info['class'],
                    'key'     => $info['property'],
                    'context' => $info['context'],
                ];
            } else {
                $upserts[] = [
                    'class'      => $info['class'],
                    'key'        => $info['property'],
                    'value'      => $this->prepareValue($info['value']),
                    'type'       => gettype($info['value']),
                    'context'    => $info['context'],
                    'created_at' => $time,
                    'updated_at' => $time,
                ];
            }
        }

        try {
            SettingsPersistenceLibrary::persistRows($this->db(), $this->table, $upserts, $deletes);
            if ($touchedGeneral) {
                SettingsPersistenceLibrary::deleteCacheKey(self::buildStaticCacheKey(null, $this->table, $this->group));
            }
            foreach (array_keys($touchedContexts) as $ctx) {
                SettingsPersistenceLibrary::deleteCacheKey(self::buildStaticCacheKey((string) $ctx, $this->table, $this->group));
            }
        } catch (DatabaseException|RuntimeException $e) {
            log_message('error', 'Failed to persist pending properties: ' . $e->getMessage());
        } finally {
            $this->pendingProperties = [];
        }
    }

    /**
     * Hydrates global or contextual settings from CI4 Cache first, falling back to SQL on miss.
     *
     * @param string|null $context Context identifier (`null` for global settings)
     *
     * @return void
     *
     * @throws RuntimeException When the database cannot be read on a cold cache miss
     */
    private function hydrate(?string $context): void
    {
        $this->syncGeneration();

        if ($context === null ? $this->hydratedGeneral : isset($this->hydratedContexts[$context])) {
            return;
        }

        $useCache = ! $this->hasActiveTransaction() && $this->cacheTtl > 0;

        if ($useCache) {
            $cached = SettingsPersistenceLibrary::readCacheEnvelope(self::buildStaticCacheKey($context, $this->table, $this->group));
            if ($cached !== null) {
                if ($context === null) {
                    $this->general         = $cached;
                    $this->hydratedGeneral = true;
                } else {
                    $this->contexts[$context]         = $cached;
                    $this->hydratedContexts[$context] = true;
                }

                return;
            }

            if ($context !== null && ! $this->hydratedGeneral) {
                $cachedGeneral = SettingsPersistenceLibrary::readCacheEnvelope(self::buildStaticCacheKey(null, $this->table, $this->group));
                if ($cachedGeneral !== null) {
                    $this->general         = $cachedGeneral;
                    $this->hydratedGeneral = true;
                }
            }
        }

        $needGeneral = $context === null || ! $this->hydratedGeneral;

        if (! is_cli() && class_exists(ModuleDiscoveryLibrary::class) && ModuleDiscoveryLibrary::isDbUnavailableForRequest()) {
            throw new RuntimeException('Settings database is unavailable for the current request.');
        }

        try {
            $rows = SettingsPersistenceLibrary::fetchRows($this->db(), $this->table, $context, $needGeneral);
        } catch (Throwable $e) {
            if (! is_cli() && class_exists(ModuleDiscoveryLibrary::class)) {
                ModuleDiscoveryLibrary::markDbUnavailableForRequest();
            }

            throw new RuntimeException($e->getMessage(), 0, $e);
        }

        $generalMap   = [];
        $contextMap   = [];
        $isSerialized = fn (mixed $v): bool => $this->isSerialized($v);
        $fallback     = fn (mixed $v, string $t): mixed => $this->parseValue($v, $t);

        foreach ($rows as $row) {
            $parsed = SettingsPersistenceLibrary::safeParseValue($row->value, (string) $row->type, $isSerialized, $fallback);
            if ($row->context === null) {
                $generalMap[(string) $row->class][(string) $row->key] = $parsed;
            } else {
                $contextMap[(string) $row->class][(string) $row->key] = $parsed;
            }
        }

        $canSaveCache = ! $this->hasActiveTransaction() && $this->cacheTtl > 0;

        if ($needGeneral) {
            $this->general         = $generalMap;
            $this->hydratedGeneral = true;
            if ($canSaveCache) {
                SettingsPersistenceLibrary::writeCacheEnvelope(
                    self::buildStaticCacheKey(null, $this->table, $this->group),
                    $generalMap,
                    $this->cacheTtl
                );
            }
        }

        if ($context !== null) {
            $this->contexts[$context]         = $contextMap;
            $this->hydratedContexts[$context] = true;
            if ($canSaveCache) {
                SettingsPersistenceLibrary::writeCacheEnvelope(
                    self::buildStaticCacheKey($context, $this->table, $this->group),
                    $contextMap,
                    $this->cacheTtl
                );
            }
        }
    }

    /**
     * Resets in-memory state when a static cache invalidation occurred in this process.
     *
     * @return void
     */
    private function syncGeneration(): void
    {
        if ($this->syncedGeneration === self::$cacheGeneration) {
            return;
        }

        $this->general          = [];
        $this->contexts         = [];
        $this->hydratedGeneral  = false;
        $this->hydratedContexts = [];
        $this->syncedGeneration = self::$cacheGeneration;
    }

    /**
     * Checks whether the target database connection already has an open transaction
     * without opening a new connection on warm cache hits.
     *
     * @return bool
     */
    private function hasActiveTransaction(): bool
    {
        if ($this->db !== null) {
            return (int) ($this->db->transDepth ?? 0) > 0;
        }

        try {
            $connections = Database::getConnections();
            if ($connections === []) {
                return false;
            }

            $targetGroup = $this->group;
            if ($targetGroup === null) {
                $dbConfig    = config(Database::class);
                $targetGroup = (defined('ENVIRONMENT') && ENVIRONMENT === 'testing')
                    ? 'tests'
                    : (string) ($dbConfig->defaultGroup ?? 'default');
            }

            if (isset($connections[$targetGroup])) {
                return (int) ($connections[$targetGroup]->transDepth ?? 0) > 0;
            }
        } catch (Throwable $e) {
            return false;
        }

        return false;
    }

    /**
     * Lazily resolves and caches the database connection for this handler.
     *
     * @return BaseConnection
     */
    private function db(): BaseConnection
    {
        if ($this->db === null) {
            $this->db = db_connect($this->group);
        }

        return $this->db;
    }

    /**
     * Checks whether `$class::$property` exists in local hydrated memory.
     *
     * @param string      $class    Target config class or group name
     * @param string      $property Property key
     * @param string|null $context  Optional context identifier
     *
     * @return bool
     */
    private function hasStored(string $class, string $property, ?string $context): bool
    {
        if ($context === null) {
            return isset($this->general[$class]) && array_key_exists($property, $this->general[$class]);
        }

        return isset($this->contexts[$context][$class]) && array_key_exists($property, $this->contexts[$context][$class]);
    }

    /**
     * Reads a parsed value from local hydrated memory, cloning objects for caller isolation.
     *
     * @param string      $class    Target config class or group name
     * @param string      $property Property key
     * @param string|null $context  Optional context identifier
     *
     * @return mixed
     */
    private function getStored(string $class, string $property, ?string $context): mixed
    {
        if (! $this->hasStored($class, $property, $context)) {
            return null;
        }

        $value = $context === null
            ? $this->general[$class][$property]
            : $this->contexts[$context][$class][$property];

        return is_object($value) ? clone $value : $value;
    }

    /**
     * Stores a parsed value into local hydrated memory, cloning objects for caller isolation.
     *
     * @param string      $class    Target config class or group name
     * @param string      $property Property key
     * @param mixed       $value    Parsed value
     * @param string|null $context  Optional context identifier
     *
     * @return void
     */
    private function setStored(string $class, string $property, mixed $value, ?string $context): void
    {
        $stored = is_object($value) ? clone $value : $value;

        if ($context === null) {
            $this->general[$class][$property] = $stored;
        } else {
            $this->contexts[$context][$class][$property] = $stored;
        }
    }

    /**
     * Removes a single setting from local hydrated memory.
     *
     * @param string      $class    Target config class or group name
     * @param string      $property Property key
     * @param string|null $context  Optional context identifier
     *
     * @return void
     */
    private function forgetStored(string $class, string $property, ?string $context): void
    {
        if ($context === null) {
            unset($this->general[$class][$property]);
        } else {
            unset($this->contexts[$context][$class][$property]);
        }
    }

    /**
     * Records a deferred write mutation for `post_system` persistence.
     *
     * @param string      $class    Target config class or group name
     * @param string      $property Property key
     * @param mixed       $value    Value to persist
     * @param string|null $context  Optional context identifier
     * @param bool        $isDelete Whether this mutation deletes the row
     *
     * @return void
     */
    private function markPending(string $class, string $property, mixed $value, ?string $context, bool $isDelete = false): void
    {
        $key                           = SettingsPersistenceLibrary::buildCompositeKey($class, $property, $context);
        $this->pendingProperties[$key] = [
            'class'    => $class,
            'property' => $property,
            'value'    => $value,
            'context'  => $context,
            'delete'   => $isDelete,
        ];
    }
}
