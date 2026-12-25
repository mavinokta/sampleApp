<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Libraries;

use CodeIgniter\Events\Events;
use CodeIgniter\Settings\Config\Settings as SettingsConfig;
use CodeIgniter\Settings\Settings;
use Config\Database;
use Config\Services;
use Modules\SettingsMng\Handlers\CachedDatabaseHandler;
use Throwable;

/**
 * SettingsCacheSelfTestLibrary — Behavioral Regression Suite for `CachedDatabaseHandler` (`DEBT-10`).
 *
 * Extracted from `SettingsSelfTestHelperLibrary` to keep every SettingsMng file under the
 * `< 700`-line ceiling while verifying zero-SQL cache hits, PSR-6 safe contextual keys,
 * `CWE-502` scalar string safety, write invalidation, transaction rollback isolation,
 * and `system.cache_cleared` mock safety.
 */
final class SettingsCacheSelfTestLibrary
{
    /**
     * Runs all `DEBT-10` runtime assertions against `CachedDatabaseHandler` and appends any failures.
     *
     * @param list<string> $failures Mutable failure collector
     *
     * @return void
     */
    public static function verifyCachedSettingsHandler(array &$failures): void
    {
        $cfg = config('Settings');
        if (
            ($cfg->database['class'] ?? null) !== CachedDatabaseHandler::class
            || (int) ($cfg->database['cacheTTL'] ?? 0) !== CachedDatabaseHandler::DEFAULT_CACHE_TTL
        ) {
            $failures[] = 'Registrar::Settings() must register CachedDatabaseHandler with default cacheTTL';

            return;
        }

        $ctxName    = 'user:999999991';
        $generalKey = CachedDatabaseHandler::buildStaticCacheKey(null);
        $ctxKey     = CachedDatabaseHandler::buildStaticCacheKey($ctxName);
        if (
            ! str_starts_with($generalKey, CachedDatabaseHandler::CACHE_KEY_PREFIX)
            || ! str_starts_with($ctxKey, CachedDatabaseHandler::CACHE_KEY_PREFIX)
            || str_contains($ctxKey, ':')
        ) {
            $failures[] = 'CachedDatabaseHandler cache keys must start with settings_ctx_ and exclude PSR-6 reserved chars';

            return;
        }

        $probePrefix = 'SelfTestCacheProbe';
        $probeKeys   = [
            $probePrefix . '.strPayload',
            $probePrefix . '.boolFalse',
            $probePrefix . '.intZero',
            $probePrefix . '.nullVal',
            $probePrefix . '.arrVal',
            $probePrefix . '.batchA',
            $probePrefix . '.batchB',
            $probePrefix . '.txProbe',
        ];
        $gadgetStr   = 'O:8:"stdClass":0:{}';
        $origSettings = service('settings');

        try {
            $db = Database::connect();
            CachedDatabaseHandler::clearCache();
            Services::resetSingle('settings');

            // 1. Write scalar, null, array, serialized-looking string, and contextual values
            $writer = new Settings(config('Settings'));
            $writer->set($probePrefix . '.strPayload', $gadgetStr);
            $writer->set($probePrefix . '.boolFalse', false);
            $writer->set($probePrefix . '.intZero', 0);
            $writer->set($probePrefix . '.nullVal', null);
            $writer->set($probePrefix . '.arrVal', ['k' => 'v', 'n' => 7]);
            $writer->setMany([
                $probePrefix . '.batchA' => 'alpha',
                $probePrefix . '.batchB' => 'beta',
            ]);
            $writer->set($probePrefix . '.ctxOnly', 'ctx_ok', $ctxName);

            // Cache must have been invalidated by writes
            if (cache()->get($generalKey) !== null || cache()->get($ctxKey) !== null) {
                $failures[] = 'CachedDatabaseHandler writes must invalidate persistent cache entries';
            }

            // 2. Cold read warms both general and contextual cache envelopes
            $coldReader = new Settings(config('Settings'));
            $coldOk     = $coldReader->get($probePrefix . '.strPayload') === $gadgetStr
                && is_string($coldReader->get($probePrefix . '.strPayload'))
                && $coldReader->get($probePrefix . '.boolFalse') === false
                && $coldReader->get($probePrefix . '.intZero') === 0
                && $coldReader->get($probePrefix . '.nullVal') === null
                && $coldReader->get($probePrefix . '.arrVal') === ['k' => 'v', 'n' => 7]
                && $coldReader->get($probePrefix . '.batchA') === 'alpha'
                && $coldReader->get($probePrefix . '.batchB') === 'beta'
                && $coldReader->get($probePrefix . '.ctxOnly', $ctxName) === 'ctx_ok';

            if (! $coldOk || ! is_array(cache()->get($generalKey)) || ! is_array(cache()->get($ctxKey))) {
                $failures[] = 'CachedDatabaseHandler cold read failed type fidelity (CWE-502/null/bool/array) or cache warming';
            }

            // 3. Warm read on a brand-new Settings instance must execute 0 SQL queries
            $sqlCount = 0;
            $counter  = static function () use (&$sqlCount): void {
                $sqlCount++;
            };
            Events::on('DBQuery', $counter);
            try {
                $warmReader = new Settings(config('Settings'));
                $warmOk     = $warmReader->get($probePrefix . '.strPayload') === $gadgetStr
                    && $warmReader->get($probePrefix . '.boolFalse') === false
                    && $warmReader->get($probePrefix . '.arrVal') === ['k' => 'v', 'n' => 7]
                    && $warmReader->get($probePrefix . '.ctxOnly', $ctxName) === 'ctx_ok';
            } finally {
                Events::removeListener('DBQuery', $counter);
            }
            if (! $warmOk || $sqlCount !== 0) {
                $failures[] = 'CachedDatabaseHandler warm read executed ' . $sqlCount . ' SQL query/queries (expected 0)';
            }

            // 4. Uncommitted DB transaction + rollback must never poison persistent cache
            CachedDatabaseHandler::clearCache();
            $db->transBegin();
            try {
                $txWriter = new Settings(config('Settings'));
                $txWriter->set($probePrefix . '.txProbe', 'uncommitted_val');
                $txReader = new Settings(config('Settings'));
                if ($db->transStatus() === false || $txReader->get($probePrefix . '.txProbe') !== 'uncommitted_val') {
                    $failures[] = 'CachedDatabaseHandler inside active transaction did not read uncommitted write';
                }
            } finally {
                $db->transRollback();
            }

            $postRollbackReader = new Settings(config('Settings'));
            if (cache()->get($generalKey) !== null && ($postRollbackReader->get($probePrefix . '.txProbe') === 'uncommitted_val')) {
                $failures[] = 'CachedDatabaseHandler poisoned persistent cache with rolled-back transaction data';
            }
            if ($postRollbackReader->get($probePrefix . '.txProbe') !== null) {
                $failures[] = 'CachedDatabaseHandler returned rolled-back setting value after transRollback';
            }

            // 5. forget() / forgetMany() invalidate cache and remove rows
            $forgetter = new Settings(config('Settings'));
            $forgetter->forget($probePrefix . '.ctxOnly', $ctxName);
            $forgetter->forgetMany($probeKeys);
            $afterForget = new Settings(config('Settings'));
            if (
                $afterForget->get($probePrefix . '.strPayload') !== null
                || $afterForget->get($probePrefix . '.batchA') !== null
                || $afterForget->get($probePrefix . '.ctxOnly', $ctxName) !== null
            ) {
                $failures[] = 'CachedDatabaseHandler forget/forgetMany did not clear persisted or cached rows';
            }

            // 6. system.cache_cleared advances generation without wiping injected Settings mocks
            $memCfg           = new SettingsConfig();
            $memCfg->handlers = ['array'];
            $mockSettings     = new Settings($memCfg);
            $mockSettings->set('Site.siteTitle', 'MockPreserved');
            Services::injectMock('settings', $mockSettings);
            try {
                Events::trigger('system.cache_cleared');
                if (service('settings')->get('Site.siteTitle') !== 'MockPreserved') {
                    $failures[] = 'system.cache_cleared listener must not reset injected Services::$mocks[settings]';
                }
            } finally {
                Services::injectMock('settings', $origSettings);
            }
        } catch (Throwable $e) {
            $failures[] = 'CachedDatabaseHandler selftest exception: ' . $e->getMessage();
        } finally {
            try {
                $cleanup = new Settings(config('Settings'));
                $cleanup->forget($probePrefix . '.ctxOnly', $ctxName);
                $cleanup->forgetMany($probeKeys);
            } catch (Throwable $e) {
                // Best-effort cleanup
            }
            CachedDatabaseHandler::clearCache();
            Services::injectMock('settings', $origSettings);
        }
    }
}
