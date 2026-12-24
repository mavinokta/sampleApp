<?php

declare(strict_types=1);

namespace Modules\SettingsMng\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

/**
 * SettingsPruneLegacyContextCommand (`php spark settings:prune-legacy-context`).
 *
 * Migrates and removes legacy `context IS NULL` per-user rows (`Profile.userDevices_{id}`
 * and `LegalMng.userMarketingConsent_{id}`) from the `settings` table so anonymous requests
 * never hydrate per-user PII into global `DatabaseHandler` memory (`ADR-10` / `DEBT-10`).
 */
final class SettingsPruneLegacyContextCommand extends BaseCommand
{
    /**
     * Spark command group.
     *
     * @var string
     */
    protected $group = 'SettingsMng';

    /**
     * Spark command signature.
     *
     * @var string
     */
    protected $name = 'settings:prune-legacy-context';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Migrates/prunes legacy NULL-context per-user rows (userDevices_*, userMarketingConsent_*) from settings.';

    /**
     * Spark command usage syntax.
     *
     * @var string
     */
    protected $usage = 'settings:prune-legacy-context [--dry-run]';

    /**
     * Supported command options.
     *
     * @var array<string, string>
     */
    protected $options = [
        '--dry-run' => 'Report legacy NULL-context per-user settings rows without modifying the database.',
    ];

    /**
     * Scans `settings` for legacy `context IS NULL` per-user keys, migrates missing contextual
     * values to `user:{id}` via official `service('settings')`, and forgets the legacy rows.
     *
     * @param array<int|string, string|null> $params CLI parameters
     *
     * @return int `EXIT_SUCCESS` on completion, `EXIT_ERROR` on failure
     */
    public function run(array $params): int
    {
        $dryRun = array_key_exists('dry-run', $params) || CLI::getOption('dry-run') !== null;

        try {
            $db            = Database::connect();
            $settingsTable = (string) (config('Settings')->database['table'] ?? 'settings');
            if (! $db->tableExists($settingsTable)) {
                CLI::write('[SettingsPrune] settings table not found; nothing to prune.', 'yellow');

                return EXIT_SUCCESS;
            }

            $rows = $db->table($settingsTable)
                ->select('id, class, key, value, type')
                ->where('context IS NULL', null, false)
                ->groupStart()
                    ->groupStart()
                        ->where('class', 'Profile')
                        ->like('key', 'userDevices_', 'after')
                    ->groupEnd()
                    ->orGroupStart()
                        ->where('class', 'LegalMng')
                        ->like('key', 'userMarketingConsent_', 'after')
                    ->groupEnd()
                ->groupEnd()
                ->get()
                ->getResultArray();

            if ($rows === []) {
                CLI::write('[SettingsPrune] 0 legacy NULL-context per-user rows found.', 'green');

                return EXIT_SUCCESS;
            }

            $settings = service('settings');
            $migrated = 0;
            $pruned   = 0;

            foreach ($rows as $row) {
                $class = (string) ($row['class'] ?? '');
                $key   = (string) ($row['key'] ?? '');
                if (! preg_match('/\A(userDevices|userMarketingConsent)_(\d+)\z/', $key, $match)) {
                    continue;
                }

                $baseKey   = $match[1];
                $userId    = (int) $match[2];
                $context   = 'user:' . $userId;
                $targetKey = $class . '.' . $baseKey;
                $legacyKey = $class . '.' . $key;

                if ($dryRun) {
                    CLI::write(sprintf('[DRY-RUN] id=%d %s (context=NULL) -> %s (context=%s)', (int) ($row['id'] ?? 0), $legacyKey, $targetKey, $context), 'yellow');
                    $pruned++;
                    continue;
                }

                $existingContextVal = $settings->get($targetKey, $context);
                if ($existingContextVal === null && $userId > 0) {
                    $rawVal = (string) ($row['value'] ?? '');
                    if ($baseKey === 'userMarketingConsent') {
                        $typedVal = ($rawVal === '1' || strtolower($rawVal) === 'true');
                        $settings->set($targetKey, $typedVal, $context);
                        $migrated++;
                    } elseif ($rawVal !== '') {
                        $settings->set($targetKey, $rawVal, $context);
                        $migrated++;
                    }
                }

                $settings->forget($legacyKey);
                $pruned++;
            }

            CLI::write(
                sprintf('[SettingsPrune] scanned=%d migrated=%d pruned=%d%s', count($rows), $migrated, $pruned, $dryRun ? ' (dry-run)' : ''),
                'green'
            );

            return EXIT_SUCCESS;
        } catch (\Throwable $e) {
            CLI::error('[SettingsPrune] Failed: ' . $e->getMessage());

            return EXIT_ERROR;
        }
    }
}
