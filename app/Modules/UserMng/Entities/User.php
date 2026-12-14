<?php

declare(strict_types=1);

namespace Modules\UserMng\Entities;

use CodeIgniter\Shield\Entities\User as ShieldUser;

/**
 * User Entity Class (`Modules\UserMng\Models\UserModel::$returnType`).
 *
 * Thin official extension point of Shield's `User` entity. Instances must be created through
 * Shield's `UserModel::createNewUser($data)` factory so the configured `$returnType` is honored.
 *
 * Intentionally declares no magic `get*()` / `set*()` accessors or `toArray()` / `jsonSerialize()`
 * overrides: CI4 `Entity::__get()` / `__isset()` route `$user->snake_case` reads to `getSnakeCase()`
 * methods, so profile-derived accessors (for example `getFullName()`) would shadow joined columns and
 * trigger one extra database query per entity (N+1). Profile display data is resolved by
 * `UserDetailPayloadLibrary` / `UserListQueryLibrary` instead.
 *
 * @property int|null                      $id             Primary key (`shield_users.id`)
 * @property string|null                   $username       Unique login name
 * @property string|null                   $status         Shield ban status (`banned` or null)
 * @property string|null                   $status_message Shield ban reason message
 * @property bool                          $active         Shield activation flag (`int-bool` cast)
 * @property \CodeIgniter\I18n\Time|null   $last_active    Last activity timestamp
 * @property \CodeIgniter\I18n\Time|null   $created_at     Creation timestamp
 * @property \CodeIgniter\I18n\Time|null   $updated_at     Last update timestamp
 * @property \CodeIgniter\I18n\Time|null   $deleted_at     Soft-delete timestamp
 */
final class User extends ShieldUser
{
}
