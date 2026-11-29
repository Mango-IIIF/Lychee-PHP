<?php

declare(strict_types=1);

namespace App\Node;

/**
 * A WebVTT transcript of an item's recording, in one language (node__field_transcript, tender WP4).
 */
final class NodeTranscript
{
    public function __construct(
        public readonly int $fid,
        public readonly string $url,
        /** e.g. "en" or "cy". */
        public readonly string $langcode,
        /** e.g. "English transcript". */
        public readonly string $label,
    ) {
    }
}
