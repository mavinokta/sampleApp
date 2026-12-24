<?php

declare(strict_types=1);

namespace Modules\Sample\Models;

use CodeIgniter\Model;
use Modules\Sample\Entities\SampleItem;
use Modules\Sample\Libraries\SampleAuditLogger;

/**
 * SampleModel — Official CI4 `snake_case` (`sample_items` table)
 *
 * Self-contained `final class` model with zero traits, delegating audit
 * logging to `Modules\Sample\Libraries\SampleAuditLogger`.
 */
final class SampleModel extends Model
{
    /** @var string Database table name */
    protected $table = 'sample_items';

    /** @var string Primary key column name */
    protected $primaryKey = 'id';

    /** @var bool Whether auto-increment is enabled */
    protected $useAutoIncrement = true;

    /** @var string Entity class returned by queries */
    protected $returnType = SampleItem::class;

    /** @var bool Whether soft-deletes are enabled */
    protected $useSoftDeletes = true;

    /** @var bool Mass-assignment protection flag */
    protected $protectFields = true;

    /** @var list<string> Mass-assignable columns (excludes PK `id` and timestamps) */
    protected $allowedFields = ['name', 'description', 'is_active'];

    /** @var bool Automatic timestamp management flag */
    protected $useTimestamps = true;

    /** @var string Timestamp storage format */
    protected $dateFormat = 'datetime';

    /** @var string Created timestamp column name */
    protected $createdField = 'created_at';

    /** @var string Updated timestamp column name */
    protected $updatedField = 'updated_at';

    /** @var string Soft-delete timestamp column name */
    protected $deletedField = 'deleted_at';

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
     * Returns the primary Sample welcome record, restoring it if soft-deleted or
     * inserting a default row when the table is empty.
     *
     * @return SampleItem
     */
    public function getHelloRecord(): SampleItem
    {
        $defaultGreeting = 'Hello World!';
        if (function_exists('setting')) {
            try {
                $cfgGreeting = trim((string) (setting('Sample.defaultGreeting') ?? ''));
                if ($cfgGreeting !== '') {
                    $defaultGreeting = mb_substr($cfgGreeting, 0, 191);
                }
            } catch (\Throwable $e) {
            }
        }

        if (! $this->db->tableExists($this->table)) {
            return new SampleItem([
                'id'          => 1,
                'name'        => $defaultGreeting,
                'description' => lang('Sample.view.default_hello_desc'),
                'is_active'   => 1,
            ]);
        }

        $record = $this->orderBy('id', 'ASC')->first();
        if ($record) {
            return $record;
        }

        $deletedRecord = $this->withDeleted()->orderBy('id', 'ASC')->first();
        if ($deletedRecord) {
            $deletedId = (int) $deletedRecord->id;
            $this->builder()
                ->where('id', $deletedId)
                ->update([
                    'deleted_at' => null,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            return $this->find($deletedId) ?: $deletedRecord;
        }

        $recordData = [
            'name'        => $defaultGreeting,
            'description' => lang('Sample.view.default_hello_desc'),
            'is_active'   => 1,
        ];
        $this->insert($recordData);
        $insertedId = (int) $this->getInsertID();

        return ($insertedId > 0 ? $this->find($insertedId) : null)
            ?: $this->first()
            ?: new SampleItem($recordData);
    }

    /**
     * Prepares live summary KPIs and recent item records for the Sample Dashboard tab (`/dashboard?tab=sample_dashboard`).
     *
     * @return array{totalItems: int, activeItems: int, trashedItems: int, profileCount: int, canAccessSample: bool, recentItems: list<array{id: int, name: string, description: string, updated_at: string, is_active: int}>}
     */
    public function getDashboardTabData(): array
    {
        $totalItems      = 0;
        $activeItems     = 0;
        $trashedItems    = 0;
        $profileCount    = 0;
        $recentItems     = [];
        $user            = function_exists('auth') ? auth()->user() : null;
        $canAccessSample = $user !== null && $user->can('sample.access');
        $canViewSample   = $user !== null && ($user->can('sample.view') || $user->can('sample.action'));

        try {
            $totalItems   = (int) $this->countAllResults();
            $activeItems  = (int) $this->where('is_active', 1)->countAllResults();
            $trashedItems = (int) $this->onlyDeleted()->countAllResults();

            $rows = $this->orderBy('id', 'DESC')->findAll(5);
            foreach ($rows as $entity) {
                $arr           = is_object($entity) && method_exists($entity, 'toArray') ? $entity->toArray() : (array) $entity;
                $recentItems[] = [
                    'id'          => (int) ($arr['id'] ?? 0),
                    'name'        => (string) ($arr['name'] ?? ''),
                    'description' => $canViewSample ? (string) ($arr['description'] ?? '') : '',
                    'updated_at'  => (string) ($arr['updated_at'] ?? ''),
                    'is_active'   => (int) ($arr['is_active'] ?? 1),
                ];
            }
        } catch (\Throwable $e) {
        }

        try {
            $profileCount = (int) (new SampleProfileModel())->countAllResults();
        } catch (\Throwable $e) {
        }

        return [
            'totalItems'      => $totalItems,
            'activeItems'     => $activeItems,
            'trashedItems'    => $trashedItems,
            'profileCount'    => $profileCount,
            'canAccessSample' => $canAccessSample,
            'recentItems'     => $recentItems,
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
        return SampleAuditLogger::captureOldDataFor($this, $data, $this->table, $this->primaryKey, true);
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
            $this->deletedField,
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
     * Returns the full activity / change history of a `sample_items` record.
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
