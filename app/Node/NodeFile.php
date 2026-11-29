<?php

declare(strict_types=1);

namespace App\Node;

/**
 * One of an item's files (file_managed plus its node__field_media item). Each is one canvas of
 * the item's manifest, identified by its fid: …/iiif/3/item/{nid}/canvas/{fid}.
 *
 * Also used for an item's cover image (node__field_cover).
 */
final class NodeFile
{
    /**
     * @param array<string, string> $label e.g. ['en' => 'Image 1', 'cy' => 'Delwedd 1']
     */
    public function __construct(
        public readonly int $fid,
        public readonly string $url,
        public readonly string $mime,
        public readonly ?int $width,
        public readonly ?int $height,
        public readonly array $label,
        /** Seconds, for audio and video. */
        public readonly ?float $duration = null,
    ) {
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    /**
     * e.g. "54:42" or "1:02:03", for a recording.
     */
    public function durationText(): ?string
    {
        if ($this->duration === null) {
            return null;
        }
        $seconds = (int) round($this->duration);

        return $seconds >= 3600
            ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60)
            : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }
}
