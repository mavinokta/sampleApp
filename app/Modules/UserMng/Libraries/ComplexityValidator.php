<?php

declare(strict_types=1);

namespace Modules\UserMng\Libraries;

use CodeIgniter\Shield\Authentication\Passwords\BaseValidator;
use CodeIgniter\Shield\Authentication\Passwords\ValidatorInterface;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Result;

/**
 * Custom Password Complexity Validator for CodeIgniter Shield.
 * Enforces at least one uppercase letter, one lowercase letter,
 * one digit, and one special character (symbol).
 */
final class ComplexityValidator extends BaseValidator implements ValidatorInterface
{
    /**
     * Error message.
     *
     * @var string|null
     */
    protected ?string $error = null;

    /**
     * Suggestion message.
     *
     * @var string|null
     */
    protected ?string $suggestion = null;

    /**
     * Checks the password against complexity requirements.
     *
     * @param string    $password
     * @param User|null $user
     *
     * @return Result
     */
    public function check(string $password, ?User $user = null): Result
    {
        $hasUppercase = preg_match('/[A-Z]/', $password);
        $hasLowercase = preg_match('/[a-z]/', $password);
        $hasNumber    = preg_match('/\d/', $password);
        $hasSpecial   = preg_match('/[^A-Za-z0-9]/', $password); // Any non-alphanumeric character is a symbol

        if (! $hasUppercase || ! $hasLowercase || ! $hasNumber || ! $hasSpecial) {
            $msg = lang('UserMng.security_tab.password_requirements');
            if ($msg === 'UserMng.security_tab.password_requirements') {
                $msg = lang('App.password_requirements');
            }
            $this->error      = $msg;
            $this->suggestion = $msg;

            return new Result([
                'success'   => false,
                'reason'    => $this->error,
                'extraInfo' => $this->suggestion,
            ]);
        }

        return new Result([
            'success' => true,
        ]);
    }

    /**
     * Returns the error message.
     *
     * @return string|null
     */
    public function error(): ?string
    {
        return $this->error;
    }

    /**
     * Returns the suggestion message.
     *
     * @return string|null
     */
    public function suggestion(): ?string
    {
        return $this->suggestion;
    }
}
