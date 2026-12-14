<?php

declare(strict_types=1);

namespace Modules\UserMng\Handlers;

use Modules\Profile\Models\ProfileModel;

/**
 * UserCreatedHandler
 *
 * Single source of truth for default `profiles` row creation. Registered as the official callable
 * Shield `register` listener (`Events::on('register', [UserCreatedHandler::class, 'handle'])`) and
 * reused by lazy profile initialization paths (`UserModel::resolveUserAndProfile()`,
 * `ProfileViewPayloadLibrary::buildPayload()`). Idempotent: the `profiles.user_id` UNIQUE key
 * (`unique_user`) plus the pre-insert lookup guarantee at most one profile row per user.
 */
final class UserCreatedHandler
{
    /**
     * Creates a default profile row when a new Shield user account is registered.
     *
     * @param mixed $user Newly registered Shield User entity or event payload
     *
     * @return void
     */
    public static function handle(mixed $user): void
    {
        if (! is_object($user) || empty($user->id)) {
            return;
        }

        $userId = (int) $user->id;
        if ($userId <= 0) {
            return;
        }

        $profileModel    = new ProfileModel();
        $existingProfile = $profileModel->findByUserId($userId);

        if ($existingProfile) {
            return;
        }

        $firstName = ! empty($user->username) ? (string) $user->username : 'User';

        $profileData = [
            'user_id'    => $userId,
            'first_name' => $firstName,
            'full_name'  => $firstName,
        ];

        try {
            $result = $profileModel->insert($profileData);

            if (! $result) {
                log_message('error', 'Failed to create profile for User ID: ' . $userId);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Error creating profile for User ID ' . $userId . ': ' . $e->getMessage());
        }
    }
}
