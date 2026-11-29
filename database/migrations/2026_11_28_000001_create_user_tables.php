<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Users, as Drupal stores them (users, users_field_data, user__roles, user__{field}).
 *
 * Drupal keeps roles and their permissions in config (user.role.{id}.yml); the role and
 * role__permissions tables stand in for it.
 *
 * The tables here and in the next migrations copy Drupal's SQL storage, so the queries in app/
 * read like the ones Drupal's entity storage runs:
 *   {entity}              the entity's id and uuid
 *   {entity}_field_data   its base fields (owner, dates, title…)
 *   {entity}__{field}     one table per field: entity_id, delta, then {field}_{property} columns
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', static function (Blueprint $table): void {
            $table->unsignedInteger('uid')->primary();
            $table->uuid('uuid')->unique();
        });

        Schema::create('users_field_data', static function (Blueprint $table): void {
            $table->unsignedInteger('uid')->primary();
            $table->string('name')->unique();
            $table->string('mail')->unique();
            // A password hash, checked by App\Account\AccountUserProvider when someone logs in.
            $table->string('pass');
            $table->boolean('status')->default(true);
            $table->unsignedInteger('created');
            $table->foreign('uid')->references('uid')->on('users');
        });

        Schema::create('role', static function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('label');
            $table->integer('weight')->default(0);
        });

        Schema::create('role__permissions', static function (Blueprint $table): void {
            $table->string('role_id');
            $table->string('permission');
            $table->primary(['role_id', 'permission']);
            $table->foreign('role_id')->references('id')->on('role');
        });

        Schema::create('user__roles', static function (Blueprint $table): void {
            $table->unsignedInteger('entity_id');
            $table->unsignedInteger('delta');
            $table->string('roles_target_id');
            $table->primary(['entity_id', 'delta']);
            $table->foreign('entity_id')->references('uid')->on('users');
            $table->foreign('roles_target_id')->references('id')->on('role');
        });

        // The account's default for "Let anyone annotate", given to each new item they own.
        Schema::create('user__field_allow_annotations', static function (Blueprint $table): void {
            $table->unsignedInteger('entity_id');
            $table->unsignedInteger('delta');
            $table->boolean('field_allow_annotations_value');
            $table->primary(['entity_id', 'delta']);
            $table->foreign('entity_id')->references('uid')->on('users');
        });
    }

    public function down(): void
    {
        foreach (['user__field_allow_annotations', 'user__roles', 'role__permissions', 'role', 'users_field_data', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
