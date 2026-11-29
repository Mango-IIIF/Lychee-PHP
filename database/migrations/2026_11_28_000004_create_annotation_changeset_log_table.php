<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Changesets the site accepted: what Lychee sent and what was stored. A debugging aid for the
 * POC (a Drupal site might log to watchdog instead).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annotation_changeset_log', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('nid');
            $table->unsignedInteger('uid');
            $table->string('submit_mode');
            // The node revision saved with it, when it came from the node edit form.
            $table->unsignedInteger('vid')->nullable();
            $table->unsignedInteger('created');
            $table->json('summary');
            $table->json('id_map');
            $table->json('operations');
            $table->json('changeset');
            $table->json('published_page');
            $table->foreign('nid')->references('nid')->on('node');
            $table->foreign('uid')->references('uid')->on('users');
            $table->foreign('vid')->references('vid')->on('node_revision');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annotation_changeset_log');
    }
};
