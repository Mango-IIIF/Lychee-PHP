<?php

declare(strict_types=1);

namespace App\Node;

/**
 * A node: an item (images, audio or video) or a collection of items.
 *
 * Text fields are language maps, e.g. ['en' => 'Aberystwyth Castle', 'cy' => 'Castell Aberystwyth'],
 * with a key only for the languages the node has been translated into.
 */
final class Node
{
    public const ITEM = 'item';
    public const COLLECTION = 'collection';

    /**
     * @param array<string, string> $title
     * @param array<string, string> $body the description
     * @param list<NodeFile> $files an item's files, in order: its canvases
     * @param list<int> $items a collection's items (nids), in order
     * @param list<NodeTranscript> $transcripts a recording's transcripts, one per language
     */
    public function __construct(
        public readonly int $nid,
        public readonly string $type,
        public readonly int $vid,
        public readonly array $title,
        public readonly array $body,
        /** The content owner: who contributed the item. */
        public readonly int $ownerUid,
        public readonly string $ownerName,
        /** "Let anyone annotate": crowdsourcing is on, so any logged-in user may annotate. */
        public readonly bool $allowsAnnotations,
        /** image, audio or video; Lychee's `annotations.mediaType`. */
        public readonly string $mediaType,
        public readonly ?string $creator,
        /** YYYY-MM-DD. */
        public readonly ?string $date,
        public readonly array $files = [],
        public readonly array $items = [],
        /** Shown with audio, and before a video plays. */
        public readonly ?NodeFile $cover = null,
        public readonly array $transcripts = [],
        /** A licence code, e.g. "creative-archive" (see ItemManifestBuilder::LICENCES). */
        public readonly ?string $licence = null,
        /** The credit line, e.g. "© Veteran Films". */
        public readonly ?string $attribution = null,
    ) {
    }

    /**
     * The title in one language, falling back to English.
     */
    public function label(string $langcode = 'en'): string
    {
        return $this->title[$langcode] ?? $this->title['en'] ?? (string) reset($this->title);
    }

    public function isCollection(): bool
    {
        return $this->type === self::COLLECTION;
    }

    /**
     * What the item is, for listings: e.g. "3 images", "Audio · 54:42", "Video · 14:07".
     */
    public function mediaSummary(): string
    {
        $recording = $this->files[0] ?? null;
        if ($this->mediaType !== 'image' && $recording !== null) {
            return ucfirst($this->mediaType) . ($recording->durationText() === null ? '' : ' · ' . $recording->durationText());
        }

        return count($this->files) . ' ' . (count($this->files) === 1 ? 'image' : 'images');
    }

    /**
     * The image for listings: the cover, or else the first image.
     */
    public function thumbnail(): ?NodeFile
    {
        if ($this->cover !== null) {
            return $this->cover;
        }
        foreach ($this->files as $file) {
            if ($file->isImage()) {
                return $file;
            }
        }

        return null;
    }

    /**
     * One translation as a Drupal-normalised entity array, as $node->getTranslation($langcode)
     * ->toArray() gives it: field name => list of items. This is what php-iiif's mappers read.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function toArray(string $langcode = 'en'): array
    {
        $value = static fn (?string $v): array => $v === null ? [] : [['value' => $v]];

        return [
            'nid' => [['value' => $this->nid]],
            'type' => [['target_id' => $this->type]],
            'langcode' => [['value' => $langcode]],
            'title' => $value($this->title[$langcode] ?? null),
            'body' => isset($this->body[$langcode]) ? [['value' => $this->body[$langcode], 'format' => 'plain_text']] : [],
            'uid' => [['target_id' => $this->ownerUid]],
            'field_creator' => $value($this->creator),
            'field_date' => $value($this->date),
            // A media field's items: the file reference, its size or length, and (here) its title per language.
            'field_media' => array_map(static fn (NodeFile $file): array => [
                'target_id' => $file->fid,
                'width' => $file->width,
                'height' => $file->height,
                'duration' => $file->duration,
                'title_en' => $file->label['en'] ?? null,
                'title_cy' => $file->label['cy'] ?? null,
            ], $this->files),
            'field_cover' => $this->cover === null ? [] : [[
                'target_id' => $this->cover->fid,
                'width' => $this->cover->width,
                'height' => $this->cover->height,
                'title_en' => $this->cover->label['en'] ?? null,
            ]],
            'field_transcript' => array_map(static fn (NodeTranscript $t): array => [
                'target_id' => $t->fid,
                'langcode' => $t->langcode,
                'label' => $t->label,
            ], $this->transcripts),
            'field_licence' => $value($this->licence),
            'field_attribution' => $value($this->attribution),
            'field_items' => array_map(static fn (int $nid): array => ['target_id' => $nid], $this->items),
        ];
    }

    /**
     * Every translation as an entity array, keyed by langcode, English first.
     *
     * @return array<string, array<string, list<array<string, mixed>>>>
     */
    public function translations(): array
    {
        $translations = [];
        foreach (array_keys($this->title) as $langcode) {
            $translations[$langcode] = $this->toArray($langcode);
        }

        return $translations;
    }
}
