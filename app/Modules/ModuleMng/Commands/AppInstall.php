<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Modules\MenuMng\Models\MenuModel;
use Modules\ModuleMng\Libraries\ModuleManager;
use Modules\UserMng\Models\UserModel;

/**
 * Official CodeIgniter 4 Initial Application & Core Module Installer (`php spark app:install`).
 *
 * Performs a complete, idempotent setup on a fresh or existing database:
 * 1. Verifies that all 8 mandatory core modules exist on disk (`ModuleManager::verifyCoreModulesOrFail()`).
 * 2. Executes all framework, Shield, Settings, and module migrations (`Services::migrations()->setNamespace(null)->latest()`).
 * 3. Synchronizes SQL schemas, seeders, sidebar menus, and RBAC matrices for all core (and optional) modules.
 * 4. Seeds the default sidebar navigation tree if empty via `MenuMngInitSeeder`.
 * 5. Creates or verifies the initial `superadmin` user account and `profiles` record.
 */
final class AppInstall extends BaseCommand
{
    /**
     * Spark command group.
     *
     * @var string
     */
    protected $group = 'Modules';

    /**
     * Spark command name.
     *
     * @var string
     */
    protected $name = 'app:install';

    /**
     * Spark command description.
     *
     * @var string
     */
    protected $description = 'Runs initial core & module database setup, menu seeding, and superadmin account creation.';

    /**
     * Spark command usage syntax.
     *
     * @var string
     */
    protected $usage = 'app:install [--core-only] [--skip-admin] [--email email] [--username username] [--password password]';

    /**
     * Command-line options description for `php spark help app:install`.
     *
     * @var array<string, string>
     */
    protected $options = [
        '--core-only'  => 'Install and synchronize only the 8 mandatory core modules.',
        '--skip-admin' => 'Skip the superadmin account check/creation step.',
        '--email'      => 'Email address for the initial superadmin account.',
        '--username'   => 'Username for the initial superadmin account.',
        '--password'   => 'Password for the initial superadmin account.',
    ];

    /**
     * Executes the installation workflow.
     *
     * @param array<int|string, string|null> $params CLI arguments and options
     *
     * @return int `EXIT_SUCCESS` on success, `EXIT_ERROR` on failure
     */
    public function run(array $params): int
    {
        $coreOnly  = array_key_exists('core-only', $params) || CLI::getOption('core-only') !== null;
        $skipAdmin = array_key_exists('skip-admin', $params) || CLI::getOption('skip-admin') !== null;

        CLI::write('================================================================================', 'cyan');
        CLI::write('  CI4SHIELD — INITIAL PLATFORM & CORE MODULE INSTALLER (php spark app:install)', 'cyan');
        CLI::write('================================================================================', 'cyan');

        // 0. Non-blocking preflight warnings for missing .env or empty encryption.key
        if (! is_file(ROOTPATH . '.env')) {
            CLI::write('[WARN] .env file not found in project root — create .env before running in production.', 'yellow');
        }
        $envKey = trim((string) env('encryption.key', ''));
        $cfgKey = trim((string) config(\Config\Encryption::class)->key);
        if ($envKey === '' && $cfgKey === '') {
            CLI::write('[WARN] encryption.key is empty — run `php spark key:generate` to configure encryption.', 'yellow');
        }

        // 1. Verify Mandatory Core Modules on Disk
        try {
            ModuleManager::verifyCoreModulesOrFail();
            CLI::write('[PASS] 1. Mandatory core modules verified (' . implode(', ', ModuleManager::REQUIRED_CORE_MODULES) . ')', 'green');
        } catch (\Throwable $e) {
            CLI::error('[FAIL] Core module integrity check failed: ' . $e->getMessage());

            return EXIT_ERROR;
        }

        // 2. Run Official CodeIgniter Settings, Shield & 8 Mandatory Core Module Migrations
        $coreNamespaces = [
            'CodeIgniter\\Settings',
            'CodeIgniter\\Shield',
            'Modules\\ModuleMng',
            'Modules\\ThemeMng',
            'Modules\\SettingsMng',
            'Modules\\UserMng',
            'Modules\\RoleMng',
            'Modules\\MenuMng',
            'Modules\\Profile',
            'Modules\\LegalMng',
        ];
        try {
            $migrations = \Config\Services::migrations();
            foreach ($coreNamespaces as $ns) {
                $migrations->setNamespace($ns);
                $migrations->latest();
            }
            CLI::write('[PASS] 2. Database migrations (Shield, Settings & 8 Core Modules) executed', 'green');
        } catch (\Throwable $e) {
            CLI::error('[FAIL] 2. Database migrations failed: ' . $e->getMessage());

            return EXIT_ERROR;
        }

        // 3. Synchronize Core Modules (ModuleMng first so `systemmodules` table exists)
        $coreKeys = array_map('strtolower', ModuleManager::REQUIRED_CORE_MODULES);
        foreach ($coreKeys as $coreKey) {
            $res = ModuleManager::installModule($coreKey);
            if (! empty($res['success'])) {
                CLI::write("  ✔ Core module synchronized: {$coreKey}", 'green');
            } else {
                CLI::error("[FAIL] Core module synchronization failed ({$coreKey}): " . ($res['message'] ?? 'Unknown error'));

                return EXIT_ERROR;
            }
        }

        // 4. Synchronize Optional Modules on Disk (unless --core-only is passed)
        if (! $coreOnly) {
            $discovered = ModuleManager::getAllDiscoveredModules();
            foreach ($discovered as $modKey => $modMeta) {
                if (in_array($modKey, $coreKeys, true)) {
                    continue;
                }
                if (! empty($modMeta['installed'])) {
                    $syncRes = ModuleManager::syncModuleSetup($modKey, 'all');
                    if (! empty($syncRes['success'])) {
                        CLI::write("  ✔ Optional module synchronized: {$modKey}", 'green');
                    }
                }
            }
        }

        // 5. Clear Sidebar Menu Cache after Module Synchronization
        if (class_exists(MenuModel::class)) {
            MenuModel::clearCache();
            CLI::write('[PASS] 3. Sidebar navigation menu verified & synchronized', 'green');
        }

        // 6. Verify or Create Initial Superadmin Account
        if (! $skipAdmin) {
            $adminOk = $this->ensureSuperadminAccount($params);
            if (! $adminOk) {
                return EXIT_ERROR;
            }
        } else {
            CLI::write('[SKIP] 4. Superadmin account check skipped (--skip-admin)', 'yellow');
        }

        CLI::newLine();
        CLI::write('✔ INSTALLATION COMPLETED SUCCESSFULLY!', 'green');

        return EXIT_SUCCESS;
    }

    /**
     * Checks whether a `superadmin` user exists, or creates one from CLI options / interactive prompts.
     *
     * @param array<int|string, string|null> $params CLI parameters
     *
     * @return bool True when a superadmin account exists or was created
     */
    private function ensureSuperadminAccount(array $params): bool
    {
        $db          = \Config\Database::connect();
        $groupsTable = config('Auth')->tables['groups_users'] ?? 'shield_auth_groups_users';
        $usersTable  = config('Auth')->tables['users'] ?? 'shield_users';

        $explicitEmail = trim($this->resolveOptionValue($params, 'email'));

        if ($explicitEmail === '' && $db->tableExists($groupsTable) && $db->tableExists($usersTable)) {
            $existingSuper = $db->table($groupsTable . ' gu')
                ->select('gu.*')
                ->join($usersTable . ' u', 'u.id = gu.user_id', 'inner')
                ->where('gu.group', 'superadmin')
                ->where('u.deleted_at IS NULL', null, false)
                ->get()
                ->getRowArray();

            if ($existingSuper) {
                CLI::write('[PASS] 4. Existing superadmin account verified (user_id=' . ($existingSuper['user_id'] ?? '?') . ')', 'green');

                return true;
            }
        }

        $email    = $explicitEmail !== '' ? $explicitEmail : trim((string) CLI::prompt('Superadmin Email', 'admin@example.com'));
        $username = trim($this->resolveOptionValue($params, 'username'));
        if ($username === '') {
            $username = trim((string) CLI::prompt('Superadmin Username', 'superadmin'));
        }
        $password = $this->resolveOptionValue($params, 'password');
        if ($password === '') {
            $password = (string) CLI::prompt('Superadmin Password (min 8 chars)');
        }

        if ($email === '' || $username === '' || strlen($password) < 8) {
            CLI::error('[FAIL] Valid email, username, and a password of at least 8 characters are required.');

            return false;
        }

        $userModel = new UserModel();
        $user      = $userModel->create(
            [
                'username' => $username,
                'email'    => $email,
                'password' => $password,
                'active'   => 1,
            ],
            [
                'first_name' => 'System',
                'last_name'  => 'Admin',
                'full_name'  => 'System Admin',
                'country'    => 'TR',
            ]
        );

        if (! $user) {
            CLI::error('[FAIL] Could not create superadmin account: ' . json_encode($userModel->errors()));

            return false;
        }

        $user->activate();
        $user->addGroup('superadmin');

        CLI::write("[PASS] 4. Superadmin account created ({$email} / ID #{$user->id})", 'green');

        return true;
    }

    /**
     * Resolves a CLI option supporting both `--name value` and `--name=value` syntax.
     *
     * @param array<int|string, string|null> $params CLI parameters
     * @param string                         $name   Option name without leading dashes
     *
     * @return string Option value or empty string when omitted
     */
    private function resolveOptionValue(array $params, string $name): string
    {
        if (isset($params[$name]) && is_string($params[$name]) && $params[$name] !== '') {
            return $params[$name];
        }

        $cliVal = CLI::getOption($name);
        if (is_string($cliVal) && $cliVal !== '') {
            return $cliVal;
        }

        $prefix = $name . '=';
        foreach (array_keys($params) as $key) {
            if (is_string($key) && str_starts_with($key, $prefix)) {
                return substr($key, strlen($prefix));
            }
        }

        foreach (array_keys(CLI::getOptions()) as $optKey) {
            if (is_string($optKey) && str_starts_with($optKey, $prefix)) {
                return substr($optKey, strlen($prefix));
            }
        }

        return '';
    }
}
