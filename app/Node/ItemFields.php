<?php

declare(strict_types=1);

namespace App\Node;

/**
 * The fields of a new item, as ManifestImporter reads them from a manifest, for
 * NodeRepository::createItem(). Files are described by their uri: a URL for media hosted
 * elsewhere, or public://… for a file stored on this site.
 */
final class ItemFields
{
    /**
     * @param array<string, string> $title per language
     * @param array<string, string> $body per language
     * @param list<array{uri: string, mime: string, width: ?int, height: ?int, duration: ?float, label: array<string, string>}> $files
     * @param array{uri: string, mime: string, width: int, height: int, label: ?string}|null $cover
     * @param list<array{uri: string, langcode: string, label: string}> $transcripts WebVTT files
     */
    public function __construct(
        public readonly array $title,
        public readonly array $body,
        /** image, audio or video. */
        public readonly string $mediaType,
        public readonly array $files,
        public readonly ?string $creator = null,
        public readonly ?string $date = null,
        public readonly ?array $cover = null,
        public readonly array $transcripts = [],
        public readonly ?string $licence = null,
        public readonly ?string $attribution = null,
    ) {
    }
}
