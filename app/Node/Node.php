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
}
