<?php

declare(strict_types=1);

namespace App\Account;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Contracts\Hashing\Hasher;

/**
 * Lets Laravel's login (Auth::attempt(), the `auth` middleware, auth()->user()) use the
 * Drupal-shaped user tables. Registered as the "accounts" driver in AppServiceProvider and
 * named in config/auth.php.
 *
 * Users log in with their email address and password.
 */
final class AccountUserProvider implements UserProvider
{
    public function __construct(
        private readonly AccountRepository $accounts,
        private readonly Hasher $hasher,
    ) {
    }

    public function retrieveById($identifier): ?Account
    {
        return is_numeric($identifier) ? $this->accounts->load((int) $identifier) : null;
    }

    /**
     * @param array{email?: string} $credentials
     */
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): ?Account
    {
        $mail = $credentials['email'] ?? null;

        return is_string($mail) && $mail !== '' ? $this->accounts->loadByMail($mail) : null;
    }

    /**
     * @param array{password?: string} $credentials
     */
    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials): bool
    {
        $hash = $user instanceof Account ? $this->accounts->passwordHash($user->uid) : null;
        $password = $credentials['password'] ?? null;

        return $hash !== null && is_string($password) && $this->hasher->check($password, $hash);
    }

    /**
     * Upgrades the stored hash after a login if the hashing settings have changed.
     *
     * @param array{password?: string} $credentials
     */
    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void
    {
        $hash = $user instanceof Account ? $this->accounts->passwordHash($user->uid) : null;
        $password = $credentials['password'] ?? null;
        if ($hash === null || !is_string($password) || (!$force && !$this->hasher->needsRehash($hash))) {
            return;
        }
        $this->accounts->setPasswordHash($user->uid, $this->hasher->make($password));
    }

    // "Remember me" is not offered.

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Account
    {
        return null;
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void
    {
    }
}
