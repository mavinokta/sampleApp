<?php

declare(strict_types=1);

namespace Modules\Profile\Entities;

use CodeIgniter\Entity\Entity;

/**
 * UserDevice Entity (`user_devices` table).
 *
 * Represents a single tracked browser/session device row for a Shield user.
 *
 * @property int         $id
 * @property int         $user_id
 * @property string      $device_id
 * @property string|null $session_id
 * @property string|null $remember_selector
 * @property string      $device_name
 * @property string      $device_icon
 * @property string      $ip_address
 * @property string|null $user_agent
 * @property string      $last_active_at
 * @property string|null $revoked_at
 * @property string|null $created_at
 * @property string|null $updated_at
 */
final class UserDevice extends Entity
{
    /**
     * Disables automatic `CodeIgniter\I18n\Time` mutation so timestamp columns remain plain strings.
     *
     * @var list<string>
     */
    protected $dates = [];

    /**
     * Attribute type casting map for device properties.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'id'      => 'integer',
        'user_id' => 'integer',
    ];

    /**
     * Returns whether this device row has been remotely revoked.
     *
     * @return bool
     */
    public function isRevoked(): bool
    {
        return trim((string) ($this->attributes['revoked_at'] ?? '')) !== '';
    }
}
