<?php

declare(strict_types=1);

namespace Modules\UserMng\Entities;

use CodeIgniter\Shield\Entities\User as ShieldUser;
use Modules\Profile\Models\ProfileModel;

/**
 * User Entity Class
 *
 * Extends Shield's User entity to provide profile display name and email serialization.
 */
final class User extends ShieldUser
{
    /**
     * Get user's full name from associated account profile.
     *
     * @return string
     */
    public function getFullName(): string
    {
        $accountModel = model(ProfileModel::class);
        $account      = $accountModel->findByUserId((int) $this->id);

        if ($account) {
            if (! empty($account->full_name)) {
                return (string) $account->full_name;
            }

            return trim($account->first_name . ' ' . $account->last_name);
        }

        return (string) $this->username;
    }

    /**
     * Override toArray to ensure email is included.
     *
     * @param bool $onlyChanged Whether to return only changed properties
     * @param bool $cast        Whether to cast properties
     * @param bool $recursive   Whether to recursively convert nested entities
     * @return array<string, mixed>
     */
    public function toArray(bool $onlyChanged = false, bool $cast = true, bool $recursive = false): array
    {
        $data          = parent::toArray($onlyChanged, $cast, $recursive);
        $data['email'] = $this->getEmail() ?? ($this->attributes['email'] ?? null);

        return $data;
    }

    /**
     * Override jsonSerialize to ensure email is always present.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        $data          = parent::jsonSerialize();
        $data['email'] = $this->getEmail() ?? ($this->attributes['email'] ?? null);

        return $data;
    }
}
