<?php

declare(strict_types=1);

namespace Modules\Biblio\Models;

use CodeIgniter\Model;

/**
 * BiblioSingingDayModel Class (Book Signing Days Model)
 *
 * Manages book signing date ranges (`biblio_singing_days` table).
 * Used as a 1:N child record reference across book create, edit, and detail views.
 */
final class BiblioSingingDayModel extends Model
{
    /** @var string Database table name */
    protected $table = 'biblio_singing_days';

    /** @var string Primary key column name */
    protected $primaryKey = 'id';

    /** @var bool Whether auto-increment is enabled */
    protected $useAutoIncrement = true;

    /** @var string Row return type */
    protected $returnType = 'array';

    /** @var bool Whether soft-deletes are enabled */
    protected $useSoftDeletes = false;

    /** @var bool Mass-assignment protection flag */
    protected $protectFields = true;

    /** @var list<string> Mass-assignable columns (excludes PK `id` and timestamps) */
    protected $allowedFields = [
        'book_id',
        'start_date',
        'end_date',
    ];

    /** @var bool Automatic timestamp management flag */
    protected $useTimestamps = true;

    /** @var string Created timestamp column name */
    protected $createdField = 'created_at';

    /** @var string Updated timestamp column name */
    protected $updatedField = 'updated_at';

    /** @var string Timestamp storage format */
    protected $dateFormat = 'datetime';

    /**
     * Parses a date string into `Y-m-d` format. Returns `null` for invalid or unrecognized formats.
     *
     * @param string|null $dateStr Input date string (`Y-m-d` or `d.m.Y`)
     *
     * @return string|null
     */
    public static function parseToDbDate(?string $dateStr): ?string
    {
        if ($dateStr === null) {
            return null;
        }
        $dateStr = trim($dateStr);
        if ($dateStr === '' || str_starts_with($dateStr, '0000-00-00') || str_starts_with($dateStr, '-0001')) {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?)?$/', $dateStr, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
        }
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $dateStr, $m)) {
            if (! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                return null;
            }
            $d      = str_pad($m[1], 2, '0', STR_PAD_LEFT);
            $mMonth = str_pad($m[2], 2, '0', STR_PAD_LEFT);

            return "{$m[3]}-{$mMonth}-{$d}";
        }

        return null;
    }

    /**
     * Formats a database date string (`Y-m-d`) into `DD.MM.YYYY` display format.
     *
     * @param string|null $dateStr Input date string
     *
     * @return string
     */
    public static function formatToTrDate(?string $dateStr): string
    {
        if (empty($dateStr)) {
            return '';
        }
        $dateStr = trim($dateStr);
        $dbDate  = self::parseToDbDate($dateStr);
        if ($dbDate && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $dbDate, $m)) {
            return "{$m[3]}.{$m[2]}.{$m[1]}";
        }

        return $dateStr;
    }

    /**
     * Returns all signing day rows belonging to the given book ID.
     *
     * @param int $bookId Book ID
     *
     * @return list<array<string, mixed>>
     */
    public function getByBookId(int $bookId): array
    {
        return $bookId > 0
            ? $this->where('book_id', $bookId)
                ->orderBy('start_date', 'ASC')
                ->orderBy('id', 'ASC')
                ->findAll()
            : [];
    }

    /**
     * Formats signing day records into `DD.MM.YYYY - DD.MM.YYYY` range objects for API and Vue 3 responses.
     *
     * @param int                   $bookId        Book ID
     * @param array<int,mixed>|null $preloadedRows Optional pre-fetched signing day rows to avoid a duplicate query
     *
     * @return list<array{id: int, range: string}>
     */
    public function getFormattedByBookId(int $bookId, ?array $preloadedRows = null): array
    {
        $singingdays = $preloadedRows ?? $this->getByBookId($bookId);
        $formatted   = [];

        if (! empty($singingdays) && is_array($singingdays)) {
            foreach ($singingdays as $sd) {
                $sdId    = (int) (is_array($sd) ? ($sd['id'] ?? 0) : ($sd->id ?? 0));
                $sdStart = (string) (is_array($sd) ? ($sd['start_date'] ?? '') : ($sd->start_date ?? ''));
                $sdEnd   = (string) (is_array($sd) ? ($sd['end_date'] ?? '') : ($sd->end_date ?? ''));

                $trStart = self::formatToTrDate($sdStart);
                $trEnd   = self::formatToTrDate($sdEnd);

                $formatted[] = [
                    'id'    => $sdId,
                    'range' => trim($trStart . ' - ' . $trEnd, ' -'),
                ];
            }
        }

        return $formatted;
    }

    /**
     * Returns a comma-separated list of signing day ranges (`DD.MM.YYYY - DD.MM.YYYY`) for audit diff comparison.
     *
     * @param int $bookId Book ID
     *
     * @return string
     */
    public function snapshotBookSingingDays(int $bookId): string
    {
        if ($bookId <= 0) {
            return '';
        }

        $ranges = [];
        foreach ($this->getFormattedByBookId($bookId) as $item) {
            if (! empty($item['range'])) {
                $ranges[] = $item['range'];
            }
        }

        return implode(', ', $ranges);
    }

    /**
     * Validates signing day date ranges and converts them to database format (`Y-m-d`).
     * Accepted formats: `DD.MM.YYYY - DD.MM.YYYY` or `YYYY-MM-DD - YYYY-MM-DD`, with `start <= end`.
     *
     * @param mixed $singingdays Raw posted signing day range array (`singing_days[]`)
     *
     * @return array{ranges: list<array{0: string, 1: string}>, error: ?string}
     */
    public function parseSingingDays(mixed $singingdays): array
    {
        $ranges = [];
        if (empty($singingdays)) {
            return ['ranges' => $ranges, 'error' => null];
        }
        if (! is_array($singingdays) || count($singingdays) > 100) {
            return ['ranges' => [], 'error' => lang('Book.validation.singingdays.invalid')];
        }

        foreach ($singingdays as $singingDay) {
            if (! is_string($singingDay) || trim($singingDay) === '') {
                continue;
            }
            $parts = array_map('trim', explode(' - ', $singingDay));
            if (count($parts) !== 2) {
                return ['ranges' => [], 'error' => lang('Book.validation.singingdays.invalid')];
            }
            $start = self::parseToDbDate($parts[0]);
            $end   = self::parseToDbDate($parts[1]);
            if ($start === null || $end === null) {
                return ['ranges' => [], 'error' => lang('Book.validation.singingdays.invalid')];
            }
            if ($start > $end) {
                return ['ranges' => [], 'error' => lang('Book.validation.singingdays.order')];
            }
            $ranges[] = [$start, $end];
        }

        return ['ranges' => $ranges, 'error' => null];
    }

    /**
     * Synchronizes signing day date ranges for a book (clears existing rows first during updates).
     *
     * @param int                               $bookId        Book ID
     * @param list<array{0: string, 1: string}> $ranges        Output of `parseSingingDays()`
     * @param bool                              $clearExisting Whether to delete existing rows first
     * @return void
     */
    public function syncSingingDays(int $bookId, array $ranges, bool $clearExisting = false): void
    {
        if ($clearExisting) {
            $this->builder()->where('book_id', $bookId)->delete();
        }
        if ($ranges === []) {
            return;
        }

        $batch = [];
        foreach ($ranges as [$startDate, $endDate]) {
            $batch[] = [
                'book_id'    => $bookId,
                'start_date' => $startDate,
                'end_date'   => $endDate,
            ];
        }
        if ($this->insertBatch($batch) === false) {
            throw new \RuntimeException('Signing day insert failed.');
        }
    }
}
