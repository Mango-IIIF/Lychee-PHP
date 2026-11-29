<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nodes of two types, and the files they show:
 * - "item": an image item (one or several images), or an audio or video recording, imported from a IIIF manifest
 *   by App\Node\ManifestImporter. Its manifest is built from these fields, not kept as JSON.
 * - "collection": a list of items, published as a IIIF Collection.
 *
 * The title and body are translatable: node_field_data and node__body have one row per language
 * (en, cy), as Drupal stores translations. The other fields are the same in every language.
 *
 * node_revision keeps every save of the node form with its log message. Drupal also keeps a copy
 * of every field per revision; only the English title is versioned here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('node', static function (Blueprint $table): void {
            $table->unsignedInteger('nid')->primary();
            $table->unsignedInteger('vid')->nullable();
            $table->string('type');
            $table->uuid('uuid')->unique();
        });

        Schema::create('node_revision', static function (Blueprint $table): void {
            $table->increments('vid');
            $table->unsignedInteger('nid');
            $table->string('title');
            $table->unsignedInteger('revision_uid');
            $table->unsignedInteger('revision_timestamp');
            $table->text('revision_log')->nullable();
            $table->foreign('nid')->references('nid')->on('node');
            $table->foreign('revision_uid')->references('uid')->on('users');
        });

        Schema::create('node_field_data', static function (Blueprint $table): void {
            $table->unsignedInteger('nid');
            $table->string('langcode', 12);
            $table->boolean('default_langcode');
            $table->unsignedInteger('vid');
            $table->string('type');
            $table->string('title');
            $table->unsignedInteger('uid');
            $table->boolean('status')->default(true);
            $table->unsignedInteger('created');
            $table->unsignedInteger('changed');
            $table->primary(['nid', 'langcode']);
            $table->foreign('nid')->references('nid')->on('node');
            $table->foreign('uid')->references('uid')->on('users');
        });

        // The description, per language.
        self::fieldTable('node__body', static function (Blueprint $table): void {
            $table->text('body_value');
            $table->string('body_format')->default('plain_text');
        }, translatable: true);

        // Files: the images and recordings the manifests paint, hosted elsewhere (the uri is a URL),
        // and transcripts stored on this site (public://…, served from /storage).
        Schema::create('file_managed', static function (Blueprint $table): void {
            $table->increments('fid');
            $table->uuid('uuid')->unique();
            $table->unsignedInteger('uid');
            $table->string('filename');
            $table->string('uri');
            $table->string('filemime');
            $table->unsignedInteger('created');
            $table->foreign('uid')->references('uid')->on('users');
        });

        // An item's files, in order. Each one is a canvas: …/canvas/{fid}. Images have a width and
        // height, audio a duration (seconds), video all three.
        self::fieldTable('node__field_media', static function (Blueprint $table): void {
            $table->unsignedInteger('field_media_target_id');
            $table->unsignedInteger('field_media_width')->nullable();
            $table->unsignedInteger('field_media_height')->nullable();
            $table->float('field_media_duration')->nullable();
            $table->string('field_media_title_en')->nullable();
            $table->string('field_media_title_cy')->nullable();
            $table->foreign('field_media_target_id')->references('fid')->on('file_managed');
        });

        // The image shown with audio, and before a video plays.
        self::fieldTable('node__field_cover', static function (Blueprint $table): void {
            $table->unsignedInteger('field_cover_target_id');
            $table->unsignedInteger('field_cover_width');
            $table->unsignedInteger('field_cover_height');
            $table->string('field_cover_title')->nullable();
            $table->foreign('field_cover_target_id')->references('fid')->on('file_managed');
        });

        // WebVTT transcripts of audio and video, one file per language (tender WP4).
        self::fieldTable('node__field_transcript', static function (Blueprint $table): void {
            $table->unsignedInteger('field_transcript_target_id');
            $table->string('field_transcript_langcode', 12);
            $table->string('field_transcript_label');
            $table->foreign('field_transcript_target_id')->references('fid')->on('file_managed');
        });

        // The licence (a code, e.g. "creative-archive") and the credit line shown with the item.
        self::fieldTable('node__field_licence', static function (Blueprint $table): void {
            $table->string('field_licence_value');
        });
        self::fieldTable('node__field_attribution', static function (Blueprint $table): void {
            $table->text('field_attribution_value');
        });

        // image, audio or video: what the item's files are.
        self::fieldTable('node__field_media_type', static function (Blueprint $table): void {
            $table->string('field_media_type_value');
        });

        // Who made the original, and when (YYYY-MM-DD): IIIF metadata and navDate.
        self::fieldTable('node__field_creator', static function (Blueprint $table): void {
            $table->string('field_creator_value');
        });
        self::fieldTable('node__field_date', static function (Blueprint $table): void {
            $table->string('field_date_value');
        });

        // The owner's "Let anyone annotate" setting for this item (crowdsourcing).
        self::fieldTable('node__field_allow_annotations', static function (Blueprint $table): void {
            $table->boolean('field_allow_annotations_value');
        });

        // The table of contents (IIIF structures, JSON), once someone has saved one.
        self::fieldTable('node__field_iiif_structures', static function (Blueprint $table): void {
            $table->longText('field_iiif_structures_value');
        });

        // A collection's items, in order.
        self::fieldTable('node__field_items', static function (Blueprint $table): void {
            $table->unsignedInteger('field_items_target_id');
            $table->foreign('field_items_target_id')->references('nid')->on('node');
        });

        // What the import made of each source canvas (Drupal: a migrate map table). The sample
        // annotations name the source canvases; this finds the file each one became.
        Schema::create('migrate_map_iiif_canvas', static function (Blueprint $table): void {
            $table->string('sourceid1')->primary();
            $table->unsignedInteger('destid1');
            $table->foreign('destid1')->references('fid')->on('file_managed');
        });
    }

    public function down(): void
    {
        foreach ([
            'migrate_map_iiif_canvas', 'node__field_items', 'node__field_iiif_structures', 'node__field_allow_annotations',
            'node__field_attribution', 'node__field_licence', 'node__field_transcript', 'node__field_cover',
            'node__field_date', 'node__field_creator', 'node__field_media_type', 'node__field_media', 'file_managed',
            'node__body', 'node_field_data', 'node_revision', 'node',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /**
     * A node field table: entity_id, delta (and langcode, if translatable), then the field's columns.
     */
    private static function fieldTable(string $name, \Closure $columns, bool $translatable = false): void
    {
        Schema::create($name, static function (Blueprint $table) use ($columns, $translatable): void {
            $table->unsignedInteger('entity_id');
            if ($translatable) {
                $table->string('langcode', 12);
            }
            $table->unsignedInteger('delta');
            $columns($table);
            $table->primary($translatable ? ['entity_id', 'langcode', 'delta'] : ['entity_id', 'delta']);
            $table->foreign('entity_id')->references('nid')->on('node');
        });
    }
};
