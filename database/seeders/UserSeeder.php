<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Annotation\AnnotationAccess as Can;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The roles, what each may do with annotations, and the demo users. Every demo user's password
 * is "password" (see README.md).
 */
final class UserSeeder extends Seeder
{
    public const PASSWORD = 'password';

    /** Role => [label, permissions]. (Drupal: user.role.{id}.yml.) */
    private const ROLES = [
        'administrator' => ['Administrator', [Can::ANNOTATE, Can::MODERATE, Can::ADMINISTER]],
        'moderator' => ['Moderator', [Can::ANNOTATE, Can::MODERATE]],
        // Every account holder: may annotate items whose owner lets anyone annotate.
        'member' => ['Member', [Can::ANNOTATE]],
    ];

    /**
     * uid => [name, mail, role, "Let anyone annotate" default for their new items].
     * What each one owns is in NodeSeeder.
     */
    private const USERS = [
        1 => ['Site Admin', 'admin@example.org', 'administrator', true],
        99 => ['Collection Moderator', 'moderator@example.org', 'moderator', true],
        1203 => ['Rhys Evans', 'rhys@example.org', 'member', true],
        2981 => ['Siân Morgan', 'sian@example.org', 'member', true],
        // Keeps her family photographs to herself.
        4567 => ['Jane Jones', 'jane@example.org', 'member', false],
        // One of the annotators in Lychee's audio and video samples.
        3342 => ['Tom Davies', 'tom@example.org', 'member', true],
        // Own nothing: they can only annotate items that are open to everyone.
        5001 => ['Demo User One', 'demo1@example.org', 'member', true],
        5002 => ['Demo User Two', 'demo2@example.org', 'member', true],
    ];

    public function run(): void
    {
        $weight = 0;
        foreach (self::ROLES as $id => [$label, $permissions]) {
            DB::table('role')->insert(['id' => $id, 'label' => $label, 'weight' => $weight++]);
            foreach ($permissions as $permission) {
                DB::table('role__permissions')->insert(['role_id' => $id, 'permission' => $permission]);
            }
        }

        $hash = Hash::make(self::PASSWORD);
        foreach (self::USERS as $uid => [$name, $mail, $role, $allowAnnotations]) {
            DB::table('users')->insert(['uid' => $uid, 'uuid' => (string) Str::uuid()]);
            DB::table('users_field_data')->insert([
                'uid' => $uid, 'name' => $name, 'mail' => $mail, 'pass' => $hash, 'status' => 1, 'created' => now()->getTimestamp(),
            ]);
            DB::table('user__roles')->insert(['entity_id' => $uid, 'delta' => 0, 'roles_target_id' => $role]);
            DB::table('user__field_allow_annotations')->insert(['entity_id' => $uid, 'delta' => 0, 'field_allow_annotations_value' => $allowAnnotations]);
        }
    }
}
