<?php

declare(strict_types=1);

namespace Modules\Biblio\Entities;

use CodeIgniter\Entity\Entity;
use Modules\Biblio\Models\ActivityLogModel;

/**
 * ActivityLog Entity Class (`activity_logs` table).
 *
 * Represents a single audit trail row returned by `ActivityLogModel` and defines
 * automatic type casting (`$casts`) and presentation accessors per Official CI4
 * Entity standards (`models/entities.html#business-logic`).
 *
 * @property int                    $id
 * @property int|null               $user_id
 * @property string                 $module
 * @property string                 $action
 * @property int                    $record_id
 * @property string|null            $details
 * @property string|null            $ip_address
 * @property string                 $created_at
 * @property string|null            $username
 * @property string|null            $email
 * @property-read string                   $displayUsername
 * @property-read string                   $actionBadgeClass
 * @property-read string                   $actionLabel
 * @property-read string                   $moduleBadgeClass
 * @property-read string                   $moduleLabel
 * @property-read array<string, mixed>|null $parsedDetails
 * @property-read array<string, mixed>     $modalPayload
 */
final class ActivityLog extends Entity
{
    /**
     * Disables automatic `CodeIgniter\I18n\Time` mutation on timestamp attributes so `toArray()` returns plain strings.
     *
     * @var list<string>
     */
    protected $dates = [];

    /**
     * Attribute type casting map for activity log properties.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'id'        => 'integer',
        'user_id'   => '?integer',
        'record_id' => 'integer',
    ];

    /**
     * Returns the display username for the log row, falling back to the localized system label.
     *
     * @return string
     */
    public function getDisplayUsername(): string
    {
        $raw  = $this->attributes['username'] ?? '';
        $name = is_scalar($raw) ? trim((string) $raw) : '';

        return $name !== '' ? $name : (string) lang('BiblioSystem.logs.system');
    }

    /**
     * Returns the Tailwind CSS badge class corresponding to `action`.
     *
     * @return string
     */
    public function getActionBadgeClass(): string
    {
        $raw  = $this->attributes['action'] ?? '';
        $meta = ActivityLogModel::resolveActionBadgeMeta(is_scalar($raw) ? (string) $raw : '');

        return $meta['badgeClass'];
    }

    /**
     * Returns the localized display label corresponding to `action`.
     *
     * @return string
     */
    public function getActionLabel(): string
    {
        $raw  = $this->attributes['action'] ?? '';
        $meta = ActivityLogModel::resolveActionBadgeMeta(is_scalar($raw) ? (string) $raw : '');

        return $meta['actionLabel'];
    }

    /**
     * Returns the Tailwind CSS badge class corresponding to `module`.
     *
     * @return string
     */
    public function getModuleBadgeClass(): string
    {
        $raw  = $this->attributes['module'] ?? '';
        $meta = ActivityLogModel::resolveModuleBadgeMeta(is_scalar($raw) ? (string) $raw : '');

        return $meta['badgeClass'];
    }

    /**
     * Returns the localized display label corresponding to `module`.
     *
     * @return string
     */
    public function getModuleLabel(): string
    {
        $raw  = $this->attributes['module'] ?? '';
        $meta = ActivityLogModel::resolveModuleBadgeMeta(is_scalar($raw) ? (string) $raw : '');

        return $meta['moduleLabel'];
    }

    /**
     * Decodes and returns `details` as an associative array with internal `_integrity`
     * metadata stripped (`CWE-200`), or `null` when empty/non-JSON.
     *
     * @return array<string, mixed>|null
     */
    public function getParsedDetails(): ?array
    {
        $raw = $this->attributes['details'] ?? null;
        if (is_array($raw)) {
            unset($raw['_integrity']);

            return $raw;
        }
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return null;
        }

        unset($decoded['_integrity']);

        return $decoded;
    }

    /**
     * Returns the structured modal payload used by the Activity Logs detail modal
     * with internal `_integrity` HMAC metadata stripped from both `details` and `raw`.
     *
     * @return array{id: int, username: string, module: string, action: string, recordId: int, ipAddress: string, createdAt: string, details: array<string, mixed>|null, raw: string}
     */
    public function getModalPayload(): array
    {
        $str     = static fn (mixed $v, string $fallback = ''): string => is_scalar($v) ? (string) $v : $fallback;
        $ip      = trim($str($this->attributes['ip_address'] ?? ''));
        $parsed  = $this->getParsedDetails();
        $rawAttr = $this->attributes['details'] ?? '';
        $safeRaw = $parsed !== null
            ? (string) json_encode($parsed, JSON_UNESCAPED_UNICODE)
            : (is_array($rawAttr) ? (string) json_encode($rawAttr, JSON_UNESCAPED_UNICODE) : $str($rawAttr));

        return [
            'id'        => is_scalar($this->attributes['id'] ?? null) ? (int) $this->attributes['id'] : 0,
            'username'  => $this->getDisplayUsername(),
            'module'    => $this->getModuleLabel(),
            'action'    => $this->getActionLabel(),
            'recordId'  => is_scalar($this->attributes['record_id'] ?? null) ? (int) $this->attributes['record_id'] : 0,
            'ipAddress' => $ip !== '' ? $ip : '-',
            'createdAt' => $str($this->attributes['created_at'] ?? null, '-'),
            'details'   => $parsed,
            'raw'       => $safeRaw,
        ];
    }
}
