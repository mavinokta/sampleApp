<?php

declare(strict_types=1);

namespace Modules\Sample\Entities;

use CodeIgniter\Entity\Entity;

/**
 * SampleProfile Entity Class (`sample_profiles` table).
 *
 * Represents a user-scoped Sample profile record with automatic integer casting (`models/entities.html`).
 *
 * @property int         $id
 * @property int         $user_id
 * @property string|null $signature
 * @property string|null $note
 * @property string|null $created_at
 * @property string|null $updated_at
 */
final class SampleProfile extends Entity
{
    /** @var list<string> Date attributes managed as raw strings for serialization parity */
    protected $dates = [];

    /** @var array<string, string> Attribute type casts */
    protected $casts = [
        'id'      => 'integer',
        'user_id' => 'integer',
    ];
}
