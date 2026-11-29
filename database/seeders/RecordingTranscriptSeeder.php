<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Node\ManifestImporter;
use App\Node\NodeRepository;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

/**
 * Adds missing transcript languages to the bundled recordings on an existing installation.
 */
final class RecordingTranscriptSeeder extends Seeder
{
    public function run(ManifestImporter $importer, NodeRepository $nodes): void
    {
        foreach ([550555, 574604] as $nid) {
            $node = $nodes->load($nid);
            if ($node === null || !in_array($node->mediaType, ['audio', 'video'], true)) {
                continue;
            }

            $manifest = File::json(base_path("manifests/$nid.json"), JSON_THROW_ON_ERROR);
            $importer->syncTranscripts($node, $manifest, base_path("manifests/files/$nid"));
        }
    }
}
