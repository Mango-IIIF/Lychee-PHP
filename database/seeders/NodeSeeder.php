<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Account\AccountRepository;
use App\Node\ManifestImporter;
use App\Node\NodeRepository;
use Illuminate\Database\Seeder;

/**
 * The items, imported from manifests/{nid}.json (with any transcripts from manifests/files/{nid}/),
 * and the collections in manifests/collections/{nid}.json. (Drupal: a migration.)
 *
 * Each item gets an owner, and starts with its owner's "Let anyone annotate" default.
 */
final class NodeSeeder extends Seeder
{
    /** nid => the user who contributed the item. */
    private const OWNERS = [
        445580 => 1203, 1126971 => 1203, 477520 => 1203, 486654 => 1203,
        1944826 => 2981, 3026546 => 2981, 3026556 => 2981, 3026706 => 2981, 3029808 => 2981,
        1398731 => 4567, 1398736 => 4567,
        547644 => 1, 745066 => 1,
        // The audio and video items, as an institution's uploads.
        550555 => 1, 574604 => 1,
    ];

    public function run(ManifestImporter $importer, NodeRepository $nodes, AccountRepository $accounts): void
    {
        foreach (self::files('manifests') as $nid => $file) {
            $owner = self::OWNERS[$nid] ?? throw new \RuntimeException("No owner for manifests/$nid.json in NodeSeeder::OWNERS");
            $node = $importer->import($nid, self::json($file), basename($file), $owner, $accounts->allowsAnnotationsByDefault($owner), base_path("manifests/files/$nid"));
            $this->command?->line(sprintf('  Item %d: %s (%s, %d %s, %s)', $nid, $node->label(), $node->mediaType, count($node->files), count($node->files) === 1 ? 'file' : 'files', $node->ownerName));
        }

        foreach (self::files('manifests/collections') as $nid => $file) {
            $data = self::json($file);
            $collection = $nodes->createCollection($nid, $data['title'], $data['body'] ?? [], $data['owner'], $data['items'], 'Imported from collections/' . basename($file));
            $this->command?->line(sprintf('  Collection %d: %s (%d items)', $nid, $collection->label(), count($collection->items)));
        }
    }

    /**
     * @return array<int, string> nid => path, by nid
     */
    private static function files(string $directory): array
    {
        $files = [];
        foreach (glob(base_path("$directory/*.json")) ?: [] as $file) {
            $nid = (int) basename($file, '.json');
            if ($nid <= 0) {
                throw new \InvalidArgumentException(sprintf('%s: files must be named {nid}.json', $file));
            }
            $files[$nid] = $file;
        }
        ksort($files);

        return $files;
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(string $file): array
    {
        return json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }
}
