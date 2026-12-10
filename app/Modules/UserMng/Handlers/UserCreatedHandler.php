<?php

declare(strict_types=1);

namespace Modules\UserMng\Handlers;

use Modules\Profile\Models\ProfileModel;

/**
 * UserCreatedHandler
 *
 * Listens for the CodeIgniter Shield `register` event and automatically
 * creates an initial `profiles` record for the newly registered user.
 */
final class UserCreatedHandler
{
    /**
     * Creates a default profile row when a new Shield user account is registered.
     *
     * @param object $user Newly registered Shield User entity
     *
     * @return void
     */
    public static function handle($user): void
    {
        log_message('debug', 'UserCreatedHandler executed for User ID: ' . $user->id);

        $profileModel    = new ProfileModel();
        $existingProfile = $profileModel->findByUserId((int) $user->id);

        if ($existingProfile) {
            log_message('info', 'Profile already exists for User ID: ' . $user->id . '. No action taken.');

            return;
        }

        $firstName = ! empty($user->username) ? (string) $user->username : 'User';

        $profileData = [
            'user_id'    => (int) $user->id,
            'first_name' => $firstName,
            'full_name'  => $firstName,
        ];

        try {
            $result = $profileModel->insert($profileData);

            if ($result) {
                log_message('info', 'Profile created successfully for User ID: ' . $user->id);
            } else {
                log_message('error', 'Failed to create profile for User ID: ' . $user->id);
            }
        } catch (\Throwable $e) {
            log_message('error', 'Error creating profile for User ID ' . $user->id . ': ' . $e->getMessage());
            log_message('error', 'Stack trace: ' . $e->getTraceAsString());
        }
    }
}
