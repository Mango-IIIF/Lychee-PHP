<?php

declare(strict_types=1);

namespace Tests;

/**
 * Annotations and changesets as Lychee writes them, for the tests.
 */
final class LycheeJson
{
    /**
     * A note on a region of a canvas.
     *
     * @return array<string, mixed>
     */
    public static function comment(string $id, string $canvas, string $manifest, string $text = 'A note'): array
    {
        return [
            'id' => $id,
            'type' => 'Annotation',
            'motivation' => 'commenting',
            'body' => ['type' => 'TextualBody', 'value' => $text, 'format' => 'text/plain', 'language' => 'en'],
            'target' => [
                'type' => 'SpecificResource',
                'source' => ['id' => $canvas, 'type' => 'Canvas', 'partOf' => ['id' => $manifest, 'type' => 'Manifest']],
                'selector' => ['type' => 'FragmentSelector', 'conformsTo' => 'http://www.w3.org/TR/media-frags/', 'value' => 'xywh=pixel:10,20,30,40'],
            ],
        ];
    }

    /**
     * A tag on a whole canvas.
     *
     * @return array<string, mixed>
     */
    public static function tag(string $id, string $canvas, string $manifest, string $text): array
    {
        return [
            'id' => $id,
            'type' => 'Annotation',
            'motivation' => 'tagging',
            'body' => ['type' => 'TextualBody', 'value' => $text, 'format' => 'text/plain', 'language' => 'en'],
            'target' => ['id' => $canvas, 'type' => 'Canvas', 'partOf' => ['id' => $manifest, 'type' => 'Manifest']],
        ];
    }

    /**
     * What getChangeset() returns.
     *
     * @param list<mixed> $created
     * @param list<mixed> $updated
     * @param list<mixed> $deleted
     *
     * @return array<string, mixed>
     */
    public static function changeset(string $manifest, array $created = [], array $updated = [], array $deleted = []): array
    {
        return ['manifestId' => $manifest, 'created' => $created, 'updated' => $updated, 'deleted' => $deleted, 'structuresChanged' => false];
    }

    /**
     * A draft id, as Lychee gives a new annotation.
     */
    public static function draft(int $n = 1): string
    {
        return sprintf('urn:uuid:00000000-0000-4000-8000-%012d', $n);
    }
}
