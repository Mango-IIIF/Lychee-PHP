<?php

declare(strict_types=1);

namespace App\Account;

use Illuminate\Database\ConnectionInterface;

/**
 * Loads users with their roles and permissions from users_field_data, user__roles and the role
 * tables. (Drupal: the user storage, plus role config.)
 */
final class AccountRepository
{
    public function __construct(private readonly ConnectionInterface $db)
    {
    }

    public function load(int $uid): ?Account
    {
        $user = $this->db->table('users_field_data')->where('uid', $uid)->where('status', 1)->first(['name', 'mail']);
        if ($user === null) {
            return null;
        }
        $roles = $this->db->table('user__roles as ur')
            ->join('role as r', 'r.id', '=', 'ur.roles_target_id')
            ->where('ur.entity_id', $uid)
            ->orderBy('ur.delta')
            ->pluck('r.label');
        $permissions = $this->db->table('user__roles as ur')
            ->join('role__permissions as p', 'p.role_id', '=', 'ur.roles_target_id')
            ->where('ur.entity_id', $uid)
            ->distinct()
            ->pluck('p.permission');

        return new Account(
            uid: $uid,
            name: (string) $user->name,
            mail: (string) $user->mail,
            roles: $roles->map(strval(...))->all(),
            permissions: $permissions->map(strval(...))->all(),
        );
    }

    public function loadByMail(string $mail): ?Account
    {
        $uid = $this->db->table('users_field_data')->where('mail', mb_strtolower(trim($mail)))->value('uid');

        return $uid === null ? null : $this->load((int) $uid);
    }

    /**
     * The stored password hash, for checking a login.
     */
    public function passwordHash(int $uid): ?string
    {
        $hash = $this->db->table('users_field_data')->where('uid', $uid)->value('pass');

        return $hash === null ? null : (string) $hash;
    }

    public function setPasswordHash(int $uid, string $hash): void
    {
        $this->db->table('users_field_data')->where('uid', $uid)->update(['pass' => $hash]);
    }

    /**
     * The account's default for "Let anyone annotate" on new items. Off unless set.
     */
    public function allowsAnnotationsByDefault(int $uid): bool
    {
        return (bool) $this->db->table('user__field_allow_annotations')->where('entity_id', $uid)->value('field_allow_annotations_value');
    }
}
