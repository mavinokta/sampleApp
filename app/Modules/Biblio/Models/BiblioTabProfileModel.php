<?php

declare(strict_types=1);

namespace Modules\Biblio\Models;

use CodeIgniter\Model;
use Modules\Biblio\Entities\BiblioTabProfile;
use Modules\Biblio\Validation\BiblioTabProfileValidation;

/**
 * BiblioTabProfileModel — Library reader membership profile (`biblio_user_profiles`) model.
 *
 * Used by `BiblioTabProfileController` and the Biblio module to read and persist
 * digital library membership cards, favorite category/author preferences, and annual reading goals.
 */
final class BiblioTabProfileModel extends Model
{
    /** @var string Database table name */
    protected $table = 'biblio_user_profiles';

    /** @var string Primary key column name */
    protected $primaryKey = 'id';

    /** @var bool Whether auto-increment is enabled */
    protected $useAutoIncrement = true;

    /** @var string Entity class returned by queries */
    protected $returnType = BiblioTabProfile::class;

    /** @var bool Whether soft-deletes are enabled */
    protected $useSoftDeletes = false;

    /** @var bool Mass-assignment protection flag */
    protected $protectFields = true;

    /** @var bool Automatic timestamp management flag */
    protected $useTimestamps = true;

    /** @var string Timestamp storage format */
    protected $dateFormat = 'datetime';

    /** @var string Created timestamp column name */
    protected $createdField = 'created_at';

    /** @var string Updated timestamp column name */
    protected $updatedField = 'updated_at';

    /** @var list<string> Mass-assignable columns (excludes PK and timestamps) */
    protected $allowedFields = [
        'user_id',
        'member_card_no',
        'favorite_category_id',
        'favorite_author_id',
        'reading_goal_annual',
        'curator_notes',
    ];

    /** @var list<string> Pre-update audit snapshot callbacks */
    protected $beforeUpdate = ['captureOldData'];

    /** @var list<string> Post-insert audit callbacks */
    protected $afterInsert = ['logInsert'];

    /** @var list<string> Post-update audit callbacks */
    protected $afterUpdate = ['logUpdate'];

    /**
     * Model callback (`beforeUpdate`): snapshots current row state before update.
     *
     * @param array<string, mixed> $data CI4 model event data payload
     *
     * @return array<string, mixed>
     */
    protected function captureOldData(array $data): array
    {
        return ActivityLogModel::captureOldDataFor($this, $data, $this->table, $this->primaryKey, false);
    }

    /**
     * Model callback (`afterInsert`): logs a `create` audit entry.
     *
     * @param array<string, mixed> $data CI4 model event data payload
     *
     * @return array<string, mixed>
     */
    protected function logInsert(array $data): array
    {
        return ActivityLogModel::logInsertFor($this->table, $data);
    }

    /**
     * Model callback (`afterUpdate`): logs an `update` audit entry when fields changed.
     *
     * @param array<string, mixed> $data CI4 model event data payload
     *
     * @return array<string, mixed>
     */
    protected function logUpdate(array $data): array
    {
        return ActivityLogModel::logUpdateFor($this->table, $data);
    }

    /**
     * Retrieves the library membership profile for a given user ID as an associative array.
     *
     * @param int $userId User ID
     *
     * @return array<string, mixed>|null
     */
    public function findByUserId(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $row = $this->where('user_id', $userId)->first();
        if ($row instanceof BiblioTabProfile) {
            return $row->toArray();
        }

        return is_array($row) ? $row : null;
    }

    /**
     * Inserts or updates the library membership profile for a given user ID.
     *
     * @param int                  $userId  Target user ID
     * @param array<string, mixed> $saveRow Validated profile attributes
     * @return void
     */
    private function saveByUserId(int $userId, array $saveRow): void
    {
        $existing = $this->findByUserId($userId);

        if ($existing !== null && ! empty($existing['id'])) {
            if ($this->update((int) $existing['id'], $saveRow) === false) {
                throw new \RuntimeException('Profile update failed.');
            }
        } else {
            $saveRow['user_id'] = $userId;
            if ($this->insert($saveRow) === false) {
                throw new \RuntimeException('Profile insert failed.');
            }
        }
    }

    /**
     * Prepares the full profile tab payload (`values`, `categories`, `authors`, `recentLogs`, `stats`, `scope`)
     * for a user on `/profile` and `/usermng/edit/(:num)`.
     *
     * @param int    $userId Target user ID
     * @param string $scope  Execution scope (`'profile'` | `'usermng'`)
     *
     * @return array<string, mixed>
     */
    public function getProfileTabData(int $userId, string $scope = 'profile'): array
    {
        $values = [
            'member_card_no'       => $userId > 0 ? sprintf('BIB-%s-%04d', date('Y'), $userId) : '',
            'favorite_category_id' => '',
            'favorite_author_id'   => '',
            'reading_goal_annual'  => '12',
            'curator_notes'        => '',
            'updated_at'           => '',
        ];

        if ($userId > 0) {
            try {
                $row = $this->findByUserId($userId);
                if (is_array($row)) {
                    foreach (array_keys($values) as $k) {
                        if ($k === 'member_card_no') {
                            if (! empty($row[$k])) {
                                $values[$k] = (string) $row[$k];
                            }
                        } elseif (array_key_exists($k, $row)) {
                            $values[$k] = $row[$k] !== null ? (string) $row[$k] : '';
                        }
                    }
                }
            } catch (\Throwable) {
            }
        }

        $categories = [];
        try {
            foreach (array_slice((new BiblioCategoryModel())->getDropdownOptions(), 0, 250) as $r) {
                $categories[] = ['id' => (string) $r['id'], 'name' => $r['name']];
            }
        } catch (\Throwable) {
        }

        $authors = [];
        try {
            foreach (array_slice((new BiblioAuthorModel())->getDropdownOptions(), 0, 250) as $r) {
                $authors[] = ['id' => (string) $r['id'], 'name' => $r['name']];
            }
        } catch (\Throwable) {
        }

        $recentLogs      = [];
        $userActionCount = 0;
        if ($userId > 0) {
            try {
                $logSummary      = (new ActivityLogModel())->getUserRecentLogsSummary($userId, BiblioBookModel::BIBLIO_LOG_MODULES, 5);
                $recentLogs      = $logSummary['recentLogs'];
                $userActionCount = $logSummary['userActionCount'];
            } catch (\Throwable) {
            }
        }

        $totalBooks = 0;
        try {
            $totalBooks = (int) (new BiblioBookModel())->countAllResults();
        } catch (\Throwable) {
        }

        $user = function_exists('auth') ? auth()->user() : null;

        return [
            'values'         => $values,
            'categories'     => $categories,
            'authors'        => $authors,
            'recentLogs'     => $recentLogs,
            'stats'          => ['totalBooks' => $totalBooks, 'userActionCount' => $userActionCount],
            'canViewLogs'    => (bool) ($user?->can('admin.access') ?? false),
            'canAccessBooks' => (bool) ($user?->can('book.access') ?? false),
            'scope'          => $scope,
        ];
    }

    /**
     * Validates and persists posted form data from the Biblio Library inner tab.
     *
     * @param int                  $userId    Target user ID
     * @param array<string, mixed> $inputData Posted form fields
     * @param string               $scope     Execution scope (`'profile'` | `'usermng'`)
     *
     * @return array{success: bool, code?: int, conflict?: bool, message: string, values?: array<string, string>, data?: array<string, mixed>}
     */
    public function saveProfileTabData(int $userId, array $inputData, string $scope = 'profile'): array
    {
        if ($userId <= 0) {
            return ['success' => false, 'code' => 422, 'message' => lang('BiblioAddTabs.profile_tab.invalid_user_err')];
        }

        $allowed  = ['member_card_no', 'favorite_category_id', 'favorite_author_id', 'reading_goal_annual', 'curator_notes'];
        $rawInput = [];
        foreach ($allowed as $col) {
            $rawInput[$col] = isset($inputData[$col]) && is_scalar($inputData[$col])
                ? trim(strip_tags((string) $inputData[$col]))
                : '';
        }

        if ($rawInput['member_card_no'] === '') {
            $rawInput['member_card_no'] = sprintf('BIB-%s-%04d', date('Y'), $userId);
        }

        $validation = service('validation');
        $validation->reset();
        if (! $validation->setRules(BiblioTabProfileValidation::rules())->run($rawInput)) {
            $errors   = $validation->getErrors();
            $firstErr = (string) (reset($errors) ?: lang('BiblioAddTabs.profile_tab.save_error_prefix'));

            return ['success' => false, 'code' => 422, 'message' => $firstErr];
        }

        $saveRow = [
            'member_card_no'       => $rawInput['member_card_no'],
            'favorite_category_id' => $rawInput['favorite_category_id'] === '' ? null : (int) $rawInput['favorite_category_id'],
            'favorite_author_id'   => $rawInput['favorite_author_id'] === '' ? null : (int) $rawInput['favorite_author_id'],
            'reading_goal_annual'  => $rawInput['reading_goal_annual'] === '' ? null : (int) $rawInput['reading_goal_annual'],
            'curator_notes'        => $rawInput['curator_notes'] === '' ? null : $rawInput['curator_notes'],
        ];
        $expectedUpdatedAt = trim((string) ($inputData['expected_updated_at'] ?? ''));

        $this->db->transBegin();
        try {
            $existing = $this->findByUserId($userId);
            if ($existing !== null) {
                $currentUpdatedAt = trim((string) ($existing['updated_at'] ?? ''));
                if ($expectedUpdatedAt !== '' && $currentUpdatedAt !== '' && $expectedUpdatedAt !== $currentUpdatedAt) {
                    $this->db->transRollback();
                    $freshConflict = $this->getProfileTabData($userId, $scope);

                    return [
                        'success'  => false,
                        'code'     => 409,
                        'conflict' => true,
                        'message'  => lang('BiblioAddTabs.profile_tab.conflict_err'),
                        'values'   => $freshConflict['values'],
                    ];
                }
            }

            $this->saveByUserId($userId, $saveRow);

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Biblio profile tab save transaction failed.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            if ($this->db->transStatus() !== false) {
                $this->db->transRollback();
            }
            log_message('error', '[BiblioTabProfileModel::saveProfileTabData] ' . $e->getMessage());

            return ['success' => false, 'code' => 500, 'message' => rtrim(lang('BiblioAddTabs.profile_tab.save_error_prefix'), ': ')];
        }

        $freshData = $this->getProfileTabData($userId, $scope);

        return [
            'success' => true,
            'code'    => 200,
            'message' => lang('BiblioAddTabs.profile_tab.saved_msg'),
            'values'  => $freshData['values'],
            'data'    => $freshData,
        ];
    }
}
