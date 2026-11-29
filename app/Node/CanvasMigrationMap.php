<?php

declare(strict_types=1);

namespace App\Node;

use Illuminate\Database\ConnectionInterface;

/**
 * Which file each imported canvas became, in migrate_map_iiif_canvas. (Drupal: a migration's map
 * table, read with the migration_lookup process plugin.)
 *
 * Data that names a canvas of a source manifest, such as the sample annotations, is moved onto
 * the site's own canvas through this: …/iiif/3/item/{nid}/canvas/{fid}.
 */
final class CanvasMigrationMap
{
    public function __construct(private readonly ConnectionInterface $db)
    {
    }

    public function record(string $sourceCanvasId, int $fid): void
    {
        $this->db->table('migrate_map_iiif_canvas')->updateOrInsert(['sourceid1' => $sourceCanvasId], ['destid1' => $fid]);
    }

    /**
     * The item and file a source canvas became, or null if it wasn't imported.
     *
     * @return array{nid: int, fid: int}|null
     */
    public function lookup(string $sourceCanvasId): ?array
    {
        $row = $this->db->table('migrate_map_iiif_canvas as m')
            ->join('node__field_media as media', 'media.field_media_target_id', '=', 'm.destid1')
            ->where('m.sourceid1', $sourceCanvasId)
            ->first(['media.entity_id', 'm.destid1']);

        return $row === null ? null : ['nid' => (int) $row->entity_id, 'fid' => (int) $row->destid1];
    }
}
