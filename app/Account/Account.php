<?php

declare(strict_types=1);

namespace App\Account;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A user, with the permissions their roles give them. (Drupal: AccountInterface.)
 *
 * It is what Laravel's auth()->user() returns once someone has logged in (see AccountUserProvider).
 * The password hash is never loaded into it: the provider checks passwords against storage.
 */
final class Account implements Authenticatable
{
    /** Users are identified in annotations by their profile URI (the W3C `creator`). */
    public const URI_PREFIX = 'https://www.peoplescollection.wales/user/';

    /**
     * @param list<string> $roles role labels, e.g. ["Moderator"]
     * @param list<string> $permissions e.g. ["create annotation"]
     */
    public function __construct(
        public readonly int $uid,
        public readonly string $name,
        public readonly string $mail,
        public readonly array $roles,
        private readonly array $permissions,
    ) {
    }

    public static function uriOf(int $uid): string
    {
        return self::URI_PREFIX . $uid;
    }

    public function uri(): string
    {
        return self::uriOf($this->uid);
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    /**
     * e.g. "Jane Jones" or "Collection Moderator (Moderator)".
     */
    public function label(): string
    {
        return $this->roles === [] ? $this->name : sprintf('%s (%s)', $this->name, implode(', ', $this->roles));
    }

    // Laravel's Authenticatable: the session keeps the uid.

    public function getAuthIdentifierName(): string
    {
        return 'uid';
    }

    public function getAuthIdentifier(): int
    {
        return $this->uid;
    }

    public function getAuthPasswordName(): string
    {
        return 'pass';
    }

    /**
     * Not kept on the account; AccountUserProvider reads the hash from storage when it checks one.
     */
    public function getAuthPassword(): string
    {
        return '';
    }

    // "Remember me" is not offered, so there is no remember token.

    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void
    {
    }

    public function getRememberTokenName(): string
    {
        return '';
    }
}
