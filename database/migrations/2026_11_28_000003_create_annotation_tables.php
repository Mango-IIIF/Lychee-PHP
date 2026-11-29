<?php

declare(strict_types=1);

use App\Annotation\AnnotationFields;
use App\Annotation\ModerationState;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Annotations: a content entity whose fields are listed in AnnotationFields::STORAGE. Each field
 * gets its own annotation__{field} table, with one {field}_{property} column per property, as
 * Drupal's SQL field storage would create them.
 *
 * moderation_state is pending, published or rejected (Drupal: content_moderation). Only published
 * annotations appear at the IIIF URLs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annotation', static function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('bundle')->default('annotation');
        });

        Schema::create('annotation_field_data', static function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedInteger('uid');
            $table->string('moderation_state')->default(ModerationState::Pending->value)->index();
            $table->unsignedInteger('created');
            $table->unsignedInteger('changed');
            $table->foreign('id')->references('id')->on('annotation')->cascadeOnDelete();
            $table->foreign('uid')->references('uid')->on('users');
        });

        foreach (AnnotationFields::STORAGE as $field => $properties) {
            Schema::create("annotation__$field", static function (Blueprint $table) use ($field, $properties): void {
                $table->unsignedBigInteger('entity_id');
                $table->unsignedInteger('delta');
                foreach ($properties as $index => $property) {
                    $column = "{$field}_{$property}";
                    if ($property === 'target_id') {
                        // An entity reference: field_item to the node, field_canvas_key to the file.
                        [$referencedTable, $referencedKey] = explode('.', AnnotationFields::REFERENCES[$field]);
                        $table->unsignedInteger($column)->index();
                        $table->foreign($column)->references($referencedKey)->on($referencedTable);
                    } else {
                        // The first property holds the value; the rest of a compound field are optional.
                        $table->text($column)->nullable($index > 0);
                    }
                }
                $table->primary(['entity_id', 'delta']);
                $table->foreign('entity_id')->references('id')->on('annotation')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(AnnotationFields::STORAGE) as $field) {
            Schema::dropIfExists("annotation__$field");
        }
        Schema::dropIfExists('annotation_field_data');
        Schema::dropIfExists('annotation');
    }
};
