<?php

declare(strict_types=1);

namespace Modules\Biblio\Entities;

use CodeIgniter\Entity\Entity;

/**
 * BiblioTabProfile Entity Class (`biblio_user_profiles` table).
 *
 * Represents a single library reader membership profile record and defines
 * automatic type casting (`$casts`) per Official CI4 Entity standards (`models/entities.html`).
 *
 * @property int         $id
 * @property int         $user_id
 * @property string|null $member_card_no
 * @property int|null    $favorite_category_id
 * @property int|null    $favorite_author_id
 * @property int|null    $reading_goal_annual
 * @property string|null $curator_notes
 * @property string|null $created_at
 * @property string|null $updated_at
 */
final class BiblioTabProfile extends Entity
{
    /**
     * Disables automatic `CodeIgniter\I18n\Time` mutation on `created_at` / `updated_at` so `toArray()` returns plain strings.
     *
     * @var list<string>
     */
    protected $dates = [];

    /**
     * Attribute type casting map for reader profile properties.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'id'                   => 'integer',
        'user_id'              => 'integer',
        'favorite_category_id' => '?integer',
        'favorite_author_id'   => '?integer',
        'reading_goal_annual'  => '?integer',
    ];
}

