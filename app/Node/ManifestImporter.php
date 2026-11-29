<?php

declare(strict_types=1);

namespace App\Node;

use App\Iiif\ItemManifestBuilder;
use Pcw\Iiif\Presentation\Input\PresentationInput;
use Pcw\Iiif\Presentation\Mapping\PublishingIdStrategy;

/**
 * Turns IIIF Presentation 3 manifests into item nodes, as a Drupal migration would. It reads:
 *
 * - the title and summary (English and Welsh), and the creator and date from the metadata;
 * - one file per canvas: an image, or a recording (audio or video) with its duration;
 * - a recording's cover image (its accompanying or placeholder canvas);
 * - its WebVTT transcripts, from a local copy in $filesDirectory (the source URLs are a dev server);
 * - the licence and credit line (rights, requiredStatement);
 * - the table of contents (structures), moved onto this site's canvases.
 *
 * The manifest itself is not kept; the site builds its own from these fields (App\Iiif).
 * Files are named {nid}.json and keep that nid, as a migration would keep source IDs, so the
 * item's IIIF URIs stay the same however often the site is reinstalled.
 */
final class ManifestImporter
{
    private const PRESENTATION_3 = 'http://iiif.io/api/presentation/3/context.json';
    private const MEDIA_TYPES = ['Image' => 'image', 'Sound' => 'audio', 'Video' => 'video'];

    /** Metadata labels that name who made the original. */
    private const CREATOR_LABELS = ['Author', 'Creator / owner', 'Creator / copyright holder'];

    /** rights URIs => the site's licence codes (see ItemManifestBuilder::LICENCES). */
    private const LICENCES = [
        'https://www.peoplescollection.wales/help/copyright/creative-archive-licence' => 'creative-archive',
    ];

    public function __construct(
        private readonly NodeRepository $nodes,
        private readonly CanvasMigrationMap $canvasMap,
        private readonly FileStorage $files,
        private readonly ItemManifestBuilder $manifests,
        private readonly PresentationInput $structuresInput,
        private readonly PublishingIdStrategy $ids,
    ) {
    }

    /**
     * @param array<string, mixed> $manifest
     * @param string $filesDirectory where local copies of its transcripts are, by file name
     */
    public function import(int $nid, array $manifest, string $source, int $ownerUid, bool $allowsAnnotations, string $filesDirectory): Node
    {
        $context = (array) ($manifest['@context'] ?? []);
        if (!in_array(self::PRESENTATION_3, $context, true) || ($manifest['type'] ?? null) !== 'Manifest') {
            throw new \InvalidArgumentException(sprintf('%s: only IIIF Presentation 3 manifests can be imported', $source));
        }
        $canvases = array_values(array_filter($manifest['items'] ?? [], static fn (mixed $c): bool => is_array($c) && is_string($c['id'] ?? null)));
        if ($canvases === []) {
            throw new \InvalidArgumentException(sprintf('%s: the manifest has no canvases', $source));
        }

        $fields = new ItemFields(
            title: self::texts($manifest['label'] ?? null) ?: ['en' => $source],
            body: self::texts($manifest['summary'] ?? null),
            mediaType: self::MEDIA_TYPES[self::paintedBody($canvases[0])['type'] ?? ''] ?? 'image',
            files: array_map(self::file(...), $canvases),
            creator: self::metadata($manifest, self::CREATOR_LABELS),
            date: self::metadata($manifest, ['Created']),
            cover: self::cover($canvases[0]),
            transcripts: $this->transcripts($nid, $canvases[0], $filesDirectory),
            licence: self::LICENCES[$manifest['rights'] ?? ''] ?? null,
            attribution: self::texts($manifest['requiredStatement']['value'] ?? null)['en'] ?? null,
        );
        $node = $this->nodes->createItem($nid, $fields, $ownerUid, $allowsAnnotations, 'Imported from ' . $source);

        // Remember which file each source canvas became.
        foreach ($canvases as $index => $canvas) {
            $this->canvasMap->record($canvas['id'], $node->files[$index]->fid);
        }

        if (is_array($manifest['structures'] ?? null) && $manifest['structures'] !== []) {
            $this->importStructures($node, $manifest['structures'], (string) ($manifest['id'] ?? ''), $source);
        }

        return $node;
    }

    /**
     * Imports new transcript languages for a recording that is already installed.
     *
     * @param array<string, mixed> $manifest
     */
    public function syncTranscripts(Node $node, array $manifest, string $filesDirectory): void
    {
        $canvas = $manifest['items'][0] ?? null;
        if (!is_array($canvas)) {
            throw new \InvalidArgumentException("Item {$node->nid}: the source manifest has no canvas");
        }

        $existingLanguages = array_column($node->transcripts, 'langcode');
        $transcripts = $this->transcripts($node->nid, $canvas, $filesDirectory, $existingLanguages);
        if ($transcripts !== []) {
            $this->nodes->addTranscripts($node->nid, $node->ownerUid, $transcripts);
        }
    }

    /**
     * Moves the chapters onto this site's canvases and range ids, checks them with php-iiif
     * against the item's new manifest, and saves them.
     *
     * @param list<mixed> $ranges
     */
    private function importStructures(Node $node, array $ranges, string $sourceManifestId, string $source): void
    {
        $sourceBase = preg_replace('~/[^/]*$~', '', $sourceManifestId) ?? '';
        $siteRanges = $this->ids->manifest($node->nid) . '/range';
        $onSite = function (mixed $value) use (&$onSite, $sourceBase, $siteRanges): mixed {
            if (!is_array($value)) {
                return $value;
            }
            if (($value['type'] ?? null) === 'Canvas' && is_string($value['id'] ?? null)) {
                [$canvasId, $fragment] = array_pad(explode('#', $value['id'], 2), 2, null);
                $site = $this->canvasMap->lookup($canvasId);
                if ($site !== null) {
                    $value['id'] = $this->ids->canvas($site['nid'], $site['fid']) . ($fragment === null ? '' : "#$fragment");
                }
            } elseif (($value['type'] ?? null) === 'Range' && is_string($value['id'] ?? null) && str_starts_with($value['id'], $sourceBase)) {
                $value['id'] = $siteRanges . '/' . basename($value['id']);
            }

            return array_map($onSite, $value);
        };

        $result = $this->structuresInput->structures(array_map($onSite, $ranges), $this->manifests->build($node));
        if (!$result->isValid()) {
            $problems = array_map(static fn ($v): string => "{$v->path}: {$v->message}", array_filter($result->violations, static fn ($v): bool => $v->isError()));
            throw new \InvalidArgumentException(sprintf("%s: the table of contents is not valid:\n  %s", $source, implode("\n  ", $problems)));
        }
        $this->nodes->saveStructures($node, $result->data ?? []);
    }

    /**
     * A canvas's painted image or recording, as a file.
     *
     * @param array<string, mixed> $canvas
     *
     * @return array{uri: string, mime: string, width: ?int, height: ?int, duration: ?float, label: array<string, string>}
     */
    private static function file(array $canvas): array
    {
        $body = self::paintedBody($canvas);
        if (!is_string($body['id'] ?? null)) {
            throw new \InvalidArgumentException(sprintf('Canvas %s paints nothing', $canvas['id']));
        }

        return [
            'uri' => $body['id'],
            'mime' => is_string($body['format'] ?? null) ? $body['format'] : 'image/jpeg',
            'width' => isset($canvas['width']) ? (int) $canvas['width'] : null,
            'height' => isset($canvas['height']) ? (int) $canvas['height'] : null,
            'duration' => isset($canvas['duration']) ? (float) $canvas['duration'] : null,
            'label' => self::texts($canvas['label'] ?? null),
        ];
    }

    /**
     * The image shown with a recording: its accompanying canvas, or else its placeholder.
     *
     * @param array<string, mixed> $canvas
     *
     * @return array{uri: string, mime: string, width: int, height: int, label: ?string}|null
     */
    private static function cover(array $canvas): ?array
    {
        foreach (['accompanyingCanvas', 'placeholderCanvas'] as $property) {
            $image = is_array($canvas[$property] ?? null) ? self::paintedBody($canvas[$property]) : [];
            if (($image['type'] ?? null) === 'Image' && is_string($image['id'] ?? null) && isset($image['width'], $image['height'])) {
                return [
                    'uri' => $image['id'],
                    'mime' => is_string($image['format'] ?? null) ? $image['format'] : 'image/jpeg',
                    'width' => (int) $image['width'],
                    'height' => (int) $image['height'],
                    'label' => self::texts($canvas[$property]['label'] ?? $image['label'] ?? null)['en'] ?? null,
                ];
            }
        }

        return null;
    }

    /**
     * The WebVTT files a canvas is supplemented with, one per language, stored on this site from
     * the local copies in $filesDirectory.
     *
     * @param array<string, mixed> $canvas
     * @param list<string> $existingLanguages
     *
     * @return list<array{uri: string, langcode: string, label: string}>
     */
    private function transcripts(int $nid, array $canvas, string $filesDirectory, array $existingLanguages = []): array
    {
        $transcripts = [];
        foreach ($canvas['annotations'] ?? [] as $page) {
            foreach (is_array($page) ? ($page['items'] ?? []) : [] as $annotation) {
                if (($annotation['motivation'] ?? null) !== 'supplementing') {
                    continue;
                }
                $body = $annotation['body'] ?? [];
                foreach (($body['type'] ?? null) === 'Choice' ? ($body['items'] ?? []) : [$body] as $file) {
                    if (($file['format'] ?? null) !== 'text/vtt' || !is_string($file['id'] ?? null) || !is_string($file['language'] ?? null)) {
                        continue;
                    }
                    if (in_array($file['language'], $existingLanguages, true)) {
                        continue;
                    }
                    $local = $filesDirectory . '/' . basename((string) parse_url($file['id'], PHP_URL_PATH));
                    if (!is_file($local)) {
                        throw new \InvalidArgumentException(sprintf('No local copy of the transcript %s at %s', $file['id'], $local));
                    }
                    $transcripts[] = [
                        'uri' => $this->files->storePublic($local, "transcripts/$nid-{$file['language']}.vtt"),
                        'langcode' => $file['language'],
                        'label' => self::texts($file['label'] ?? null)[$file['language']] ?? 'Transcript',
                    ];
                }
            }
        }

        return $transcripts;
    }

    /**
     * @param array<string, mixed> $canvas
     *
     * @return array<string, mixed>
     */
    private static function paintedBody(array $canvas): array
    {
        $body = $canvas['items'][0]['items'][0]['body'] ?? null;

        return is_array($body) ? $body : [];
    }

    /**
     * The value of the first metadata entry with one of these English labels.
     *
     * @param array<string, mixed> $manifest
     * @param list<string> $labels
     */
    private static function metadata(array $manifest, array $labels): ?string
    {
        foreach ($manifest['metadata'] ?? [] as $entry) {
            if (is_array($entry) && in_array(self::texts($entry['label'] ?? null)['en'] ?? null, $labels, true)) {
                $values = self::texts($entry['value'] ?? null);

                return $values['en'] ?? $values['none'] ?? null;
            }
        }

        return null;
    }

    /**
     * A language map's first value per language, as plain text.
     *
     * @return array<string, string>
     */
    private static function texts(mixed $languageMap): array
    {
        $texts = [];
        foreach (is_array($languageMap) ? $languageMap : [] as $langcode => $values) {
            $first = is_array($values) ? ($values[0] ?? null) : null;
            if (is_string($first)) {
                $text = trim(str_replace("\r\n", "\n", html_entity_decode(strip_tags($first), ENT_QUOTES | ENT_HTML5)));
                if ($text !== '') {
                    $texts[(string) $langcode] = $text;
                }
            }
        }

        return $texts;
    }
}
