<?php

declare(strict_types=1);

namespace App\Annotation;

use App\Account\Account;
use Pcw\Iiif\Presentation\Annotation\Motivation;
use Pcw\Iiif\Presentation\Mapping\AnnotationMappingConfig;
use Pcw\Iiif\Presentation\Mapping\FieldReader;

/**
 * How an annotation entity stores a W3C annotation: the one place the fields are named.
 *
 * php-iiif reads this mapping in both directions:
 * - AnnotationParser turns the JSON Lychee sends into these field values (for saving);
 * - AnnotationMapper turns stored field values back into IIIF JSON (for publishing).
 *
 * In Drupal these would be the base fields and bundle fields of an "annotation" entity type, and
 * an entity's values are what $entity->toArray() returns: field name => list of items, e.g.
 * ['field_motivation' => [['value' => 'commenting']]]. Each field is stored in its own
 * annotation__{field} table (see the annotation migration), as STORAGE lists.
 */
final class AnnotationFields
{
    // Base fields every Drupal content entity has.
    public const ID = 'id';
    public const UUID = 'uuid';
    public const OWNER = 'uid';
    public const CREATED = 'created';
    public const CHANGED = 'changed';
    /** pending, published or rejected (see ModerationState). Not part of the W3C annotation. */
    public const STATE = 'moderation_state';

    /** The node being annotated (an entity reference). */
    public const ITEM = 'field_item';
    /** One W3C motivation, e.g. "commenting" or "tagging". */
    public const MOTIVATION = 'field_motivation';
    /**
     * The file (fid) annotated, when the target is one of this site's own canvases. Only the fid is
     * stored: the canvas URI, …/iiif/3/item/{nid}/canvas/{fid}, is built from it when published.
     */
    public const TARGET_CANVAS = 'field_canvas_key';
    /** The canvas URI, when the target is a canvas in a manifest this site does not build. */
    public const TARGET_URI = 'field_target_uri';
    /** The manifest that canvas is part of (the target's `partOf`), or a whole external manifest. */
    public const TARGET_MANIFEST = 'field_target_manifest';
    /** "xywh=…", "t=…", "<svg…>" or "x,y": the selector type is worked out from the value. */
    public const SELECTOR = 'field_selector';

    /** The authoring languages; Lychee's `annotations.languages` option is set from these. */
    public const LANGUAGES = ['en', 'cy'];

    public const LABEL = ['en' => 'field_label_en', 'cy' => 'field_label_cy'];
    public const BODY = ['en' => 'field_body_en', 'cy' => 'field_body_cy'];
    /**
     * The AI model that wrote the text, if one did: a name, not translated. One field for the text
     * in every language, so php-iiif writes it on each language's TextualBody.
     */
    public const GENERATOR = 'field_generator';

    /**
     * Linked resources (a tag's or identification's Wikidata entity, a link's URL), as one
     * compound field so each URI, its names, its generator and its media type stay in step.
     */
    public const RESOURCE = 'field_resource';

    // Written by AI tools such as Lychee's RAMP prototype (php-iiif: "Importing RAMP suggestions").
    /** The AI model or tool that suggested the whole annotation (its `generator`). */
    public const ANNOTATION_GENERATOR = 'field_annotation_generator';
    /** What kind of thing a tag is, e.g. "Person", "Place" (a body with purpose "classifying"). */
    public const CLASSIFICATION = 'field_classification';
    /** The main text's explicit `purpose`, e.g. "tagging". */
    public const BODY_PURPOSE = 'field_body_purpose';

    /**
     * Every field and its properties: the columns of its annotation__{field} table, named
     * {field}_{property}. (Drupal: the field storage definitions.)
     *
     * @var array<string, list<string>>
     */
    public const STORAGE = [
        self::ITEM => ['target_id'],
        self::MOTIVATION => ['value'],
        self::TARGET_CANVAS => ['target_id'],
        self::TARGET_URI => ['value'],
        self::TARGET_MANIFEST => ['value'],
        self::SELECTOR => ['value'],
        self::LABEL['en'] => ['value'],
        self::LABEL['cy'] => ['value'],
        self::BODY['en'] => ['value'],
        self::BODY['cy'] => ['value'],
        self::GENERATOR => ['value'],
        self::RESOURCE => ['uri', 'title_en', 'title_cy', 'generator', 'manifest', 'format'],
        self::ANNOTATION_GENERATOR => ['value'],
        self::CLASSIFICATION => ['value'],
        self::BODY_PURPOSE => ['value'],
    ];

    /**
     * What each entity reference field points at, as table.key.
     *
     * @var array<string, string>
     */
    public const REFERENCES = [
        self::ITEM => 'node.nid',
        self::TARGET_CANVAS => 'file_managed.fid',
    ];

    /**
     * The mapping php-iiif's AnnotationParser and AnnotationMapper both use.
     */
    public static function mapping(): AnnotationMappingConfig
    {
        $resource = self::RESOURCE;

        return AnnotationMappingConfig::create()
            ->key(self::ID)
            ->item(self::ITEM)
            ->motivation(self::MOTIVATION)
            ->targetCanvas(self::TARGET_CANVAS . '.target_id')
            ->targetUri(self::TARGET_URI)
            ->targetManifest(self::TARGET_MANIFEST)
            ->selector(self::SELECTOR)
            ->label(self::LABEL)
            ->body(self::BODY)
            // Lychee writes text in several languages as one Choice (IIIF Cookbook recipe 0346).
            ->textChoice()
            ->generator(self::GENERATOR)
            ->resources("$resource.uri", title: false)
            ->resourceLabel(['en' => "$resource.title_en", 'cy' => "$resource.title_cy"])
            ->resourceGenerator("$resource.generator")
            ->resourceManifest("$resource.manifest")
            // A linked page (e.g. a Wikidata page, rather than an entity URI) is a Text resource.
            ->resourceFormat("$resource.format")
            ->annotationGenerator(self::ANNOTATION_GENERATOR)
            ->classification(self::CLASSIFICATION)
            ->bodyPurpose(self::BODY_PURPOSE)
            // AI-suggested tags and links can have a label, and a link can say what it is.
            ->rule(Motivation::Tagging, AnnotationMappingConfig::OPTIONAL_ONE, AnnotationMappingConfig::REQUIRED_ONE, AnnotationMappingConfig::OPTIONAL_ONE)
            ->rule(Motivation::Linking, AnnotationMappingConfig::OPTIONAL_ONE, AnnotationMappingConfig::OPTIONAL_ONE, AnnotationMappingConfig::REQUIRED_ONE)
            // The site sets these itself: the parser ignores whatever the client sent for them.
            // The creator is written as a Person with the owner's name, so Lychee can show it.
            ->creator(static fn (array $entity): string => Account::uriOf(self::ownerOf($entity)), name: self::OWNER . '.name')
            ->created(self::CREATED)
            ->modified(self::CHANGED)
            // Moderation state, as schema:creativeWorkStatus, so Lychee can tag the user's pending
            // annotations. Published ones have none, so the public responses don't change.
            ->status(self::STATE, [ModerationState::Pending->value => 'Draft', ModerationState::Rejected->value => 'Rejected']);
    }

    /**
     * @param array<string, mixed> $entity
     */
    public static function idOf(array $entity): int
    {
        return (int) FieldReader::string($entity, self::ID);
    }

    /**
     * @param array<string, mixed> $entity
     */
    public static function ownerOf(array $entity): int
    {
        return (int) FieldReader::string($entity, self::OWNER, 'target_id');
    }

    /**
     * @param array<string, mixed> $entity
     */
    public static function itemOf(array $entity): int
    {
        return (int) FieldReader::string($entity, self::ITEM, 'target_id');
    }

    /**
     * @param array<string, mixed> $entity
     */
    public static function motivationOf(array $entity): ?string
    {
        return FieldReader::string($entity, self::MOTIVATION);
    }

    /**
     * @param array<string, mixed> $entity
     */
    public static function ownerNameOf(array $entity): string
    {
        return (string) FieldReader::string($entity, self::OWNER, 'name');
    }

    /**
     * @param array<string, mixed> $entity
     */
    public static function stateOf(array $entity): ModerationState
    {
        return ModerationState::from((string) FieldReader::string($entity, self::STATE));
    }

    /**
     * The AI model or tool that suggested the annotation or any of its text, if one did: what the
     * item page credits (tender WP8.2).
     *
     * @param array<string, mixed> $entity
     */
    public static function generatorOf(array $entity): ?string
    {
        foreach ([self::ANNOTATION_GENERATOR, self::GENERATOR] as $field) {
            $name = FieldReader::string($entity, $field);
            if ($name !== null && $name !== '') {
                return $name;
            }
        }

        return FieldReader::string($entity, self::RESOURCE, 'generator');
    }

    /**
     * A line of text to recognise the annotation by, e.g. in the moderation queue: its text, else
     * its label, else the name of what it links to.
     *
     * @param array<string, mixed> $entity
     */
    public static function textOf(array $entity): string
    {
        $candidates = [
            ...array_map(static fn (string $field): ?string => FieldReader::string($entity, $field), [...array_values(self::BODY), ...array_values(self::LABEL)]),
            FieldReader::string($entity, self::RESOURCE, 'title_en'),
            FieldReader::string($entity, self::RESOURCE, 'uri'),
        ];
        foreach ($candidates as $text) {
            if ($text !== null && $text !== '') {
                return $text;
            }
        }

        return '';
    }
}
