<?php

declare(strict_types=1);

namespace Modules\ModuleMng\Models;

use CodeIgniter\Database\ConnectionInterface;
use CodeIgniter\Model;
use Modules\ModuleMng\Libraries\AuditLogIntegrityLibrary;

/**
 * SystemActivityLogModel (Core Audit Trail Model for System Modules — Zero Traits)
 *
 * Encapsulates core reads and writes against the shared `activity_logs` table so
 * mandatory core modules (`ModuleMng`, `ThemeMng`, `SettingsMng`, `RoleMng`) remain
 * 100% independent from the optional `AuditMng` module.
 */
final class SystemActivityLogModel extends Model
{
    /** @var string */
    protected $table = 'activity_logs';

    /** @var string */
    protected $primaryKey = 'id';

    /** @var bool */
    protected $useAutoIncrement = true;

    /** @var string */
    protected $returnType = 'array';

    /** @var bool */
    protected $useSoftDeletes = false;

    /** @var bool */
    protected $protectFields = true;

    /** @var list<string> */
    protected $allowedFields = [
        'user_id',
        'module',
        'action',
        'record_id',
        'details',
        'ip_address',
    ];

    /** @var bool */
    protected $useTimestamps = true;

    /** @var string */
    protected $dateFormat = 'datetime';

    /** @var string */
    protected $createdField = 'created_at';

    /** @var string */
    protected $updatedField = '';

    /**
     * Records a system module activity entry into `activity_logs` (`modulemng`, `settings`, `rolemng`, `shield_users`, etc.).
     *
     * @param string                    $module         Module key
     * @param string                    $action         Action type (`create`, `update`, `delete`, `status_change`, `sync`)
     * @param int                       $recordId       Target record ID (defaults to `0`)
     * @param array<string, mixed>|null $details        JSON-serializable change details
     * @param int|null                  $explicitUserId Optional explicit actor ID for pre-login flows (`register` events)
     * @param ConnectionInterface|null  $db             Optional database connection override
     *
     * @return bool
     */
    public static function recordModuleActivity(
        string $module,
        string $action,
        int $recordId = 0,
        ?array $details = null,
        ?int $explicitUserId = null,
        ?ConnectionInterface $db = null
    ): bool {
        try {
            $instance = new self($db);
            if (! $instance->db->tableExists($instance->table)) {
                return false;
            }

            $userId = ($explicitUserId !== null && $explicitUserId > 0)
                ? $explicitUserId
                : ((function_exists('auth') && auth()->loggedIn()) ? auth()->id() : null);
            $ipAddr = '127.0.0.1';
            try {
                $ipAddr = (string) (service('request')->getIPAddress() ?: '127.0.0.1');
            } catch (\Throwable $e) {
            }

            $detailsJson = AuditLogIntegrityLibrary::encodeProtectedDetails(
                $instance->db,
                $userId !== null ? (int) $userId : null,
                $module,
                $action,
                $recordId,
                $ipAddr,
                $details
            );

            $row = [
                'user_id'    => $userId,
                'module'     => $module,
                'action'     => $action,
                'record_id'  => $recordId,
                'details'    => $detailsJson,
                'ip_address' => $ipAddr,
            ];

            return (bool) $instance->insert($row);
        } catch (\Throwable $e) {
            log_message('error', '[SystemActivityLogModel] Failed to write audit log: ' . $e->getMessage());

            return false;
        }
    }

    /**
     * Fetches the latest `activity_logs` entries for a specific system module.
     *
     * @param string                   $module           Module key (`settings`, `rolemng`, etc.)
     * @param int                      $limit            Maximum number of rows to return (1..100)
     * @param string                   $fallbackUsername Fallback username label when `username` is null
     * @param ConnectionInterface|null $db               Optional database connection override
     *
     * @return list<array<string, mixed>>
     */
    public static function getModuleActivityHistory(
        string $module,
        int $limit = 20,
        string $fallbackUsername = '',
        ?ConnectionInterface $db = null
    ): array {
        try {
            $instance = new self($db);
            if (! $instance->db->tableExists($instance->table)) {
                return [];
            }

            $safeLimit = max(1, min(100, $limit));
            $builder   = $instance->builder()
                ->select($instance->table . '.*')
                ->where($instance->table . '.module', $module)
                ->orderBy($instance->table . '.created_at', 'DESC')
                ->orderBy($instance->table . '.id', 'DESC')
                ->limit($safeLimit);

            $usersTable = config('Auth')->tables['users'] ?? 'shield_users';
            if ($instance->db->tableExists($usersTable)) {
                $builder->select("{$usersTable}.username")
                    ->join($usersTable, "{$usersTable}.id = {$instance->table}.user_id", 'left');
            }

            $defaultUser = $fallbackUsername !== '' ? $fallbackUsername : lang('App.system_user');
            $rows        = $builder->get()->getResultArray();
            foreach ($rows as &$row) {
                $rawJson            = (string) ($row['details'] ?? '');
                $row['raw_details'] = $rawJson;
                $row['details']     = $rawJson !== '' ? (json_decode($rawJson, true) ?? []) : [];
                $row['username']    = $row['username'] ?? $defaultUser;
            }
            unset($row);

            return $rows;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Fetches the most recent system activity logs formatted for the Dashboard overview widget.
     *
     * @param int    $limit            Maximum number of entries to return
     * @param string $fallbackUsername Fallback username label when `username` is null
     *
     * @return list<array<string, mixed>>
     */
    public function getRecentDashboardLogs(int $limit = 5, string $fallbackUsername = ''): array
    {
        try {
            if (! $this->db->tableExists($this->table)) {
                return [];
            }

            $safeLimit = max(1, min(50, $limit));
            $builder   = $this->builder()
                ->select($this->table . '.*')
                ->orderBy($this->table . '.created_at', 'DESC')
                ->orderBy($this->table . '.id', 'DESC')
                ->limit($safeLimit);

            $usersTable = config('Auth')->tables['users'] ?? 'shield_users';
            if ($this->db->tableExists($usersTable)) {
                $builder->select("{$usersTable}.username")
                    ->join($usersTable, "{$usersTable}.id = {$this->table}.user_id", 'left');
            }

            $defaultUser = $fallbackUsername !== '' ? $fallbackUsername : lang('App.system_user');
            $rows        = $builder->get()->getResultArray();
            $recentLogs  = [];

            foreach ($rows as $r) {
                $details  = ! empty($r['details']) ? (json_decode((string) $r['details'], true) ?? []) : [];
                $newRow   = is_array($details['new'] ?? null) ? $details['new'] : [];
                $firstNew = '';
                foreach ($newRow as $k => $v) {
                    $kStr = (string) $k;
                    if (is_string($v) && ($kStr === 'name' || $kStr === 'title' || str_ends_with($kStr, '_name') || str_ends_with($kStr, '_title') || str_ends_with($kStr, 'Name') || str_ends_with($kStr, 'Title'))) {
                        $firstNew = $v;
                        break;
                    }
                }
                $title        = $details['name'] ?? ($details['title'] ?? ($details['message'] ?? $firstNew));
                $recentLogs[] = [
                    'id'           => (int) ($r['id'] ?? 0),
                    'action'       => (string) ($r['action'] ?? 'update'),
                    'module'       => (string) ($r['module'] ?? ''),
                    'record_id'    => (int) ($r['record_id'] ?? 0),
                    'record_title' => (string) $title,
                    'user_name'    => (string) ($r['username'] ?? $defaultUser),
                    'created_at'   => (string) ($r['created_at'] ?? ''),
                ];
            }

            return $recentLogs;
        } catch (\Throwable $e) {
            return [];
        }
    }
}
