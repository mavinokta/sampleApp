<?php

declare(strict_types=1);

namespace Modules\Sample\Entities;

use CodeIgniter\Entity\Entity;

/**
 * SampleItem Entity Class (`sample_items` table).
 *
 * Represents a single record in the `sample_items` table with automatic type casting (`$casts`)
 * per Official CI4 Entity standards (`models/entities.html`).
 *
 * @property int         $id
 * @property string      $name
 * @property string|null $description
 * @property int         $is_active
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property string|null $deleted_at
 */
final class SampleItem extends Entity
{
    /** @var list<string> Date attributes managed as raw strings for serialization parity */
    protected $dates = [];

    /** @var array<string, string> Attribute type casts */
    protected $casts = [
        'id'        => 'integer',
        'is_active' => 'integer',
    ];
}
