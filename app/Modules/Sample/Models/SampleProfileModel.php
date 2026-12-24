<?php

declare(strict_types=1);

namespace Modules\Sample\Models;

use CodeIgniter\Model;
use Config\Services;
use Modules\Sample\Entities\SampleProfile;
use Modules\Sample\Libraries\SampleAuditLogger;
use Modules\Sample\Validation\SampleValidation;

/**
 * SampleProfileModel — Official CI4 `snake_case` (`sample_profiles` table)
 *
 * Self-contained `final class` model with zero traits.
 */
final class SampleProfileModel extends Model
{
    /** @var string Database table name */
    protected $table = 'sample_profiles';

    /** @var string Primary key column name */
    protected $primaryKey = 'id';

    /** @var bool Whether auto-increment is enabled */
    protected $useAutoIncrement = true;

    /** @var string Entity class returned by queries */
    protected $returnType = SampleProfile::class;

    /** @var bool Whether soft-deletes are enabled */
    protected $useSoftDeletes = false;

    /** @var bool Mass-assignment protection flag */
    protected $protectFields = true;

    /** @var list<string> Mass-assignable columns (excludes PK `id` and timestamps) */
    protected $allowedFields = ['user_id', 'signature', 'note'];

    /** @var bool Automatic timestamp management flag */
    protected $useTimestamps = true;

    /** @var string Timestamp storage format */
    protected $dateFormat = 'datetime';

    /** @var string Created timestamp column name */
    protected $createdField = 'created_at';

    /** @var string Updated timestamp column name */
    protected $updatedField = 'updated_at';

    /** @var list<string> Pre-update snapshot callbacks */
    protected $beforeUpdate = ['captureOldData'];

    /** @var list<string> Pre-delete snapshot callbacks */
    protected $beforeDelete = ['captureOldData'];

    /** @var list<string> Post-insert audit callbacks */
    protected $afterInsert = ['logInsert'];

    /** @var list<string> Post-update audit callbacks */
    protected $afterUpdate = ['logUpdate'];

    /** @var list<string> Post-delete audit callbacks */
    protected $afterDelete = ['logDelete'];

    /**
     * Finds a user's `SampleProfile` record by `user_id`.
     *
     * @param int $userId Target user ID
     *
     * @return SampleProfile|null
     */
    public function findByUserId(int $userId): ?SampleProfile
    {
        if ($userId <= 0 || ! $this->db->tableExists($this->table)) {
            return null;
        }

        /** @var SampleProfile|null $row */
        $row = $this->where('user_id', $userId)->first();

        return $row;
    }

    /**
     * Prepares data for the Sample (Hello World) inner profile/usermng tab (`sample_hello`).
     *
     * @param int    $userId Target user ID
     * @param string $scope  Execution scope (`'profile'` or `'usermng'`)
     *
     * @return array<string, mixed>
     */
    public function getProfileTabData(int $userId, string $scope = 'profile'): array
    {
        $defaultSignature = 'Hello World!';
        if (function_exists('setting')) {
            try {
                $cfgGreeting = trim((string) (setting('Sample.defaultGreeting') ?? ''));
                if ($cfgGreeting !== '') {
                    $defaultSignature = mb_substr($cfgGreeting, 0, 191);
                }
            } catch (\Throwable $e) {
            }
        }

        $values = [
            'id'         => 0,
            'user_id'    => $userId,
            'signature'  => $defaultSignature,
            'note'       => '',
            'updated_at' => '',
        ];

        if ($userId > 0) {
            try {
                $row = $this->findByUserId($userId);
                if ($row !== null) {
                    $arr    = $row->toArray();
                    $values = [
                        'id'         => (int) ($arr['id'] ?? 0),
                        'user_id'    => $userId,
                        'signature'  => (string) ($arr['signature'] ?? $defaultSignature),
                        'note'       => (string) ($arr['note'] ?? ''),
                        'updated_at' => (string) ($arr['updated_at'] ?? ''),
                    ];
                }
            } catch (\Throwable $e) {
            }
        }

        $sampleItem = null;
        try {
            $itemArr    = (new SampleModel())->getHelloRecord()->toArray();
            $sampleItem = [
                'id'          => (int) ($itemArr['id'] ?? 1),
                'name'        => (string) ($itemArr['name'] ?? 'Hello World!'),
                'description' => (string) ($itemArr['description'] ?? ''),
                'is_active'   => (int) ($itemArr['is_active'] ?? 1),
            ];
        } catch (\Throwable $e) {
            $sampleItem = null;
        }

        $user            = function_exists('auth') ? auth()->user() : null;
        $canAccessSample = $user !== null ? $user->can('sample.access') : false;

        return [
            'values'          => $values,
            'sampleItem'      => $sampleItem,
            'scope'           => $scope,
            'canAccessSample' => $canAccessSample,
        ];
    }

    /**
     * Validates and saves posted form data from the Sample inner profile/usermng tab.
     *
     * @param int                  $userId    Target user ID
     * @param array<string, mixed> $inputData Submitted form payload
     * @param string               $scope     Execution scope (`'profile'` or `'usermng'`)
     *
     * @return array{success: bool, code?: int, conflict?: bool, message: string, values?: array<string, mixed>, data?: array<string, mixed>}
     */
    public function saveProfileTabData(int $userId, array $inputData, string $scope = 'profile'): array
    {
        if ($userId <= 0) {
            return ['success' => false, 'code' => 422, 'message' => lang('SampleAddTabs.profile_tab.invalid_user_err')];
        }

        $normalized = SampleValidation::normalizeInput($inputData);
        $validation = Services::validation();
        $validation->reset();
        if (! $validation->setRules(SampleValidation::getProfileRules())->run([
            'signature' => $normalized['signature'] ?? '',
            'note'      => $normalized['note'] ?? '',
        ])) {
            $errors   = $validation->getErrors();
            $firstErr = reset($errors) ?: lang('SampleAddTabs.profile_tab.validation_err');

            return ['success' => false, 'code' => 422, 'message' => (string) $firstErr];
        }

        $sig     = (string) ($normalized['signature'] ?? '');
        $note    = (string) ($normalized['note'] ?? '');
        $saveRow = [
            'user_id'   => $userId,
            'signature' => $sig,
            'note'      => $note !== '' ? $note : null,
        ];
        $expectedUpdatedAt = is_string($normalized['expected_updated_at'] ?? null)
            ? $normalized['expected_updated_at']
            : '';

        $this->db->transBegin();
        try {
            $existing = $this->findByUserId($userId);

            if ($existing !== null && ! empty($existing->id)) {
                $currentUpdatedAt = trim((string) ($existing->updated_at ?? ''));
                if ($expectedUpdatedAt !== '' && $currentUpdatedAt !== '' && $expectedUpdatedAt !== $currentUpdatedAt) {
                    $this->db->transRollback();

                    return [
                        'success'  => false,
                        'code'     => 409,
                        'conflict' => true,
                        'message'  => lang('Sample.conflict_err'),
                        'values'   => [
                            'signature'  => (string) ($existing->signature ?? 'Hello World!'),
                            'note'       => (string) ($existing->note ?? ''),
                            'updated_at' => $currentUpdatedAt,
                        ],
                    ];
                }

                $this->update((int) $existing->id, [
                    'signature' => $saveRow['signature'],
                    'note'      => $saveRow['note'],
                ]);
            } else {
                $this->insert($saveRow);
            }

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Profile save transaction status is false.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', '[SampleProfileModel] Failed to save profile tab data: ' . $e->getMessage());

            return ['success' => false, 'code' => 500, 'message' => lang('SampleAddTabs.profile_tab.save_failed_err')];
        }

        $freshData = $this->getProfileTabData($userId, $scope);

        return [
            'success' => true,
            'code'    => 200,
            'message' => lang('SampleAddTabs.profile_tab.saved_msg'),
            'values'  => $freshData['values'],
            'data'    => $freshData,
        ];
    }

    /**
     * Model beforeUpdate / beforeDelete callback — captures previous field values for `old -> new` diff.
     *
     * @param array<string, mixed> $data CI4 model event data payload
     *
     * @return array<string, mixed>
     */
    protected function captureOldData(array $data): array
    {
        return SampleAuditLogger::captureOldDataFor($this, $data, $this->table, $this->primaryKey, false);
    }

    /**
     * Model afterInsert callback.
     *
     * @param array<string, mixed> $data CI4 model event data payload
     *
     * @return array<string, mixed>
     */
    protected function logInsert(array $data): array
    {
        return SampleAuditLogger::logInsertFor($this->table, $data);
    }

    /**
     * Model afterUpdate callback — writes `changes: { field: { old, new } }` diff.
     *
     * @param array<string, mixed> $data CI4 model event data payload
     *
     * @return array<string, mixed>
     */
    protected function logUpdate(array $data): array
    {
        return SampleAuditLogger::logUpdateFor($this->table, $data, array_values(array_filter([
            $this->createdField,
            $this->updatedField,
        ])));
    }

    /**
     * Model afterDelete callback.
     *
     * @param array<string, mixed> $data CI4 model event data payload
     *
     * @return array<string, mixed>
     */
    protected function logDelete(array $data): array
    {
        return SampleAuditLogger::logDeleteFor($this->table, $data);
    }

    /**
     * Returns the full activity / change history of a `sample_profiles` record.
     *
     * @param int $recordId Record ID (`id`)
     * @param int $limit    Maximum number of log entries (`1..100`)
     *
     * @return list<array<string, mixed>>
     */
    public function getActivityHistory(int $recordId, int $limit = 20): array
    {
        return SampleAuditLogger::getActivityHistoryFor($this->table, $recordId, $limit);
    }
}
