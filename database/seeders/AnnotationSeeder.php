<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Account\AccountRepository;
use App\Annotation\AnnotationStorage;
use App\Annotation\ModerationState;
use App\Changeset\Changeset;
use App\Changeset\ChangesetError;
use App\Changeset\ChangesetRejected;
use App\Changeset\ChangesetService;
use App\Node\CanvasMigrationMap;
use App\Node\NodeRepository;
use Illuminate\Database\Seeder;
use Pcw\Iiif\Presentation\Mapping\IdStrategy;

/**
 * Sample annotations, so items open with some already on them.
 *
 * manifests/annotations/{nid}.json lists, per user, the annotations they made on that item, written
 * as Lychee would send them (draft urn:uuid: ids), and the moderation state they should end up in
 * ("published" unless the group says "state": "pending"). Each user's list is saved as one
 * changeset through ChangesetService, the same way the editor's save does, so the sample data obeys
 * the same rules and a mistake in a file stops the install.
 *
 * The files name the canvases of the source manifests. Each one is moved onto the site's own
 * canvas, …/iiif/3/item/{nid}/canvas/{fid}, through the import's migrate map.
 */
final class AnnotationSeeder extends Seeder
{
    public function __construct(
        private readonly NodeRepository $nodes,
        private readonly AccountRepository $accounts,
        private readonly ChangesetService $changesets,
        private readonly AnnotationStorage $annotations,
        private readonly CanvasMigrationMap $canvasMap,
        private readonly IdStrategy $ids,
    ) {
    }

    public function run(): void
    {
        $files = glob(base_path('manifests/annotations/*.json')) ?: [];
        natsort($files);
        foreach ($files as $file) {
            $nid = (int) basename($file, '.json');
            $node = $this->nodes->load($nid) ?? throw new \RuntimeException(sprintf('%s: there is no node %d', basename($file), $nid));

            $count = 0;
            foreach (json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) as $group) {
                $account = $this->accounts->load($group['uid']) ?? throw new \RuntimeException(sprintf('%s: there is no user %d', basename($file), $group['uid']));
                $annotations = array_map($this->onSiteCanvases(...), $group['annotations']);
                try {
                    $result = $this->changesets->save(new Changeset($this->ids->manifest($nid), created: $annotations), $node, $account);
                } catch (ChangesetRejected $rejected) {
                    throw new \RuntimeException(sprintf("%s, user %d:\n%s", basename($file), $group['uid'], self::describe($rejected)), previous: $rejected);
                }
                $this->setState($result->idMap, ModerationState::from($group['state'] ?? ModerationState::Published->value));
                $count += count($result->idMap);
            }
            $this->command?->line(sprintf('  Annotated item %d: %d annotation%s', $nid, $count, $count === 1 ? '' : 's'));
        }
    }

    /**
     * Replaces every source canvas the annotation names with the site's canvas for the same file:
     * {"id": …, "type": "Canvas"} in its target or a link's body, or a target written as a string,
     * e.g. "…/canvas/audio#t=0,190".
     *
     * @param array<mixed> $value
     *
     * @return array<mixed>
     */
    private function onSiteCanvases(array $value): array
    {
        if (($value['type'] ?? null) === 'Canvas' && is_string($value['id'] ?? null)) {
            $value['id'] = $this->siteCanvas($value['id']);
        }
        if (($value['type'] ?? null) === 'Annotation' && is_string($value['target'] ?? null)) {
            [$canvas, $fragment] = array_pad(explode('#', $value['target'], 2), 2, null);
            $value['target'] = $this->siteCanvas($canvas) . ($fragment === null ? '' : "#$fragment");
        }

        return array_map(fn (mixed $child): mixed => is_array($child) ? $this->onSiteCanvases($child) : $child, $value);
    }

    private function siteCanvas(string $sourceCanvasId): string
    {
        $site = $this->canvasMap->lookup($sourceCanvasId) ?? throw new \RuntimeException(sprintf('No imported canvas for %s', $sourceCanvasId));

        return $this->ids->canvas($site['nid'], $site['fid']);
    }

    /**
     * Gives the new annotations their sample state: saved by a member, they start as pending.
     *
     * @param array<string, string> $idMap draft id => the annotation's URI
     */
    private function setState(array $idMap, ModerationState $state): void
    {
        foreach ($idMap as $uri) {
            $id = $this->ids->parseAnnotation($uri)['key'] ?? throw new \LogicException("Not an annotation URI: $uri");
            $this->annotations->setState((int) $id, $state);
        }
    }

    private static function describe(ChangesetRejected $rejected): string
    {
        return implode("\n", array_map(
            static fn (ChangesetError $error): string => sprintf('  %s %s %s: %s', $error->scope, $error->id ?? '', $error->path, $error->message),
            $rejected->errors,
        ));
    }
}
