<?php

declare(strict_types=1);

namespace App\Node;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Loads and saves nodes: node, node_field_data and node_revision, the node__* field tables and
 * the files in file_managed. (Drupal: $entityTypeManager->getStorage('node').)
 */
final class NodeRepository
{
    private const JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly FileStorage $files,
    ) {
    }

    /**
     * @return array<int, Node> published items keyed by nid, newest first (as a gallery lists them)
     */
    public function items(): array
    {
        return $this->loadType(Node::ITEM);
    }

    /**
     * @return array<int, Node> published collections keyed by nid
     */
    public function collections(): array
    {
        return $this->loadType(Node::COLLECTION);
    }

    public function load(int $nid): ?Node
    {
        $rows = $this->db->table('node_field_data as n')
            ->join('users_field_data as u', 'u.uid', '=', 'n.uid')
            ->where('n.nid', $nid)
            ->orderByDesc('n.default_langcode')
            ->get(['n.nid', 'n.type', 'n.vid', 'n.langcode', 'n.title', 'n.uid', 'u.name as owner_name']);
        $first = $rows->first();
        if ($first === null) {
            return null;
        }

        return new Node(
            nid: $nid,
            type: (string) $first->type,
            vid: (int) $first->vid,
            title: $rows->pluck('title', 'langcode')->map(strval(...))->all(),
            body: $this->db->table('node__body')->where('entity_id', $nid)->where('delta', 0)->orderByRaw("langcode <> 'en'")->orderBy('langcode')
                ->pluck('body_value', 'langcode')->map(strval(...))->all(),
            ownerUid: (int) $first->uid,
            ownerName: (string) $first->owner_name,
            allowsAnnotations: (bool) $this->value($nid, 'field_allow_annotations'),
            mediaType: (string) ($this->value($nid, 'field_media_type') ?? 'image'),
            creator: $this->value($nid, 'field_creator'),
            date: $this->value($nid, 'field_date'),
            files: $this->files($nid),
            items: $this->db->table('node__field_items')->where('entity_id', $nid)->orderBy('delta')->pluck('field_items_target_id')->map(intval(...))->all(),
            cover: $this->cover($nid),
            transcripts: $this->transcripts($nid),
            licence: $this->value($nid, 'field_licence'),
            attribution: $this->value($nid, 'field_attribution'),
        );
    }

    /**
     * @return list<array<string, mixed>>|null the saved table of contents, or null if never saved
     */
    public function structures(Node $node): ?array
    {
        $json = $this->value($node->nid, 'field_iiif_structures');

        return $json === null ? null : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<array<string, mixed>> $ranges cleaned by php-iiif's PresentationInput
     */
    public function saveStructures(Node $node, array $ranges): void
    {
        $this->db->table('node__field_iiif_structures')->updateOrInsert(
            ['entity_id' => $node->nid, 'delta' => 0],
            ['field_iiif_structures_value' => json_encode($ranges, self::JSON)],
        );
    }

    /**
     * Saves the node form as a new revision: the titles, the crowdsourcing setting and a log message.
     *
     * @param array<string, string> $title per language; an empty one is left as it was
     *
     * @return int the new revision's id
     */
    public function saveForm(Node $node, array $title, bool $allowsAnnotations, string $log, int $uid): int
    {
        return $this->db->transaction(function () use ($node, $title, $allowsAnnotations, $log, $uid): int {
            $now = now()->getTimestamp();
            $vid = $this->addRevision($node->nid, $title['en'] ?? $node->label(), $log, $uid);
            foreach ($title as $langcode => $value) {
                $this->db->table('node_field_data')->where('nid', $node->nid)->where('langcode', $langcode)
                    ->update(['title' => $value, 'changed' => $now]);
            }
            $this->db->table('node_field_data')->where('nid', $node->nid)->update(['vid' => $vid, 'changed' => $now]);
            $this->setValue($node->nid, 'field_allow_annotations', $allowsAnnotations);

            return $vid;
        });
    }

    /**
     * Creates an item with its files (see ManifestImporter).
     */
    public function createItem(int $nid, ItemFields $fields, int $ownerUid, bool $allowsAnnotations, string $log): Node
    {
        return $this->db->transaction(function () use ($nid, $fields, $ownerUid, $allowsAnnotations, $log): Node {
            $this->insertNode($nid, Node::ITEM, $fields->title, $fields->body, $ownerUid, $log);
            $this->setValue($nid, 'field_allow_annotations', $allowsAnnotations);
            $this->setValue($nid, 'field_media_type', $fields->mediaType);
            $this->setValue($nid, 'field_creator', $fields->creator);
            $this->setValue($nid, 'field_date', $fields->date);
            $this->setValue($nid, 'field_licence', $fields->licence);
            $this->setValue($nid, 'field_attribution', $fields->attribution);

            foreach ($fields->files as $delta => $file) {
                $this->db->table('node__field_media')->insert([
                    'entity_id' => $nid,
                    'delta' => $delta,
                    'field_media_target_id' => $this->files->create($file['uri'], $file['mime'], $ownerUid),
                    'field_media_width' => $file['width'],
                    'field_media_height' => $file['height'],
                    'field_media_duration' => $file['duration'],
                    'field_media_title_en' => $file['label']['en'] ?? null,
                    'field_media_title_cy' => $file['label']['cy'] ?? null,
                ]);
            }
            if ($fields->cover !== null) {
                $this->db->table('node__field_cover')->insert([
                    'entity_id' => $nid,
                    'delta' => 0,
                    'field_cover_target_id' => $this->files->create($fields->cover['uri'], $fields->cover['mime'], $ownerUid),
                    'field_cover_width' => $fields->cover['width'],
                    'field_cover_height' => $fields->cover['height'],
                    'field_cover_title' => $fields->cover['label'],
                ]);
            }
            $this->addTranscripts($nid, $ownerUid, $fields->transcripts);

            return $this->load($nid) ?? throw new \LogicException('The item was not saved');
        });
    }

    /** @param list<array{uri: string, langcode: string, label: string}> $transcripts */
    public function addTranscripts(int $nid, int $ownerUid, array $transcripts): void
    {
        if ($transcripts === []) {
            return;
        }

        $this->db->transaction(function () use ($nid, $ownerUid, $transcripts): void {
            $this->db->table('node')->where('nid', $nid)->lockForUpdate()->first(['nid']);
            $existing = $this->db->table('node__field_transcript')->where('entity_id', $nid)
                ->pluck('field_transcript_langcode', 'delta')->all();
            $delta = $existing === [] ? 0 : max(array_keys($existing)) + 1;

            foreach ($transcripts as $transcript) {
                if (in_array($transcript['langcode'], $existing, true)) {
                    continue;
                }

                $this->db->table('node__field_transcript')->insert([
                    'entity_id' => $nid,
                    'delta' => $delta,
                    'field_transcript_target_id' => $this->files->create($transcript['uri'], 'text/vtt', $ownerUid),
                    'field_transcript_langcode' => $transcript['langcode'],
                    'field_transcript_label' => $transcript['label'],
                ]);
                $existing[$delta] = $transcript['langcode'];
                $delta++;
            }
        });
    }

    /**
     * @param array<string, string> $title
     * @param array<string, string> $body
     * @param list<int> $items the items' nids, in order
     */
    public function createCollection(int $nid, array $title, array $body, int $ownerUid, array $items, string $log): Node
    {
        return $this->db->transaction(function () use ($nid, $title, $body, $ownerUid, $items, $log): Node {
            $this->insertNode($nid, Node::COLLECTION, $title, $body, $ownerUid, $log);
            foreach (array_values($items) as $delta => $item) {
                $this->db->table('node__field_items')->insert(['entity_id' => $nid, 'delta' => $delta, 'field_items_target_id' => $item]);
            }

            return $this->load($nid) ?? throw new \LogicException('The collection was not saved');
        });
    }

    /**
     * @return array<int, Node>
     */
    private function loadType(string $type): array
    {
        $nids = $this->db->table('node_field_data')->where('type', $type)->where('status', 1)->where('default_langcode', 1)
            ->orderByDesc('created')->orderByDesc('nid')->pluck('nid');
        $nodes = [];
        foreach ($nids as $nid) {
            $nodes[(int) $nid] = $this->load((int) $nid);
        }

        return array_filter($nodes);
    }

    /**
     * @return list<NodeFile>
     */
    private function files(int $nid): array
    {
        return $this->db->table('node__field_media as m')
            ->join('file_managed as f', 'f.fid', '=', 'm.field_media_target_id')
            ->where('m.entity_id', $nid)
            ->orderBy('m.delta')
            ->get(['f.fid', 'f.uri', 'f.filemime', 'm.field_media_width', 'm.field_media_height', 'm.field_media_duration', 'm.field_media_title_en', 'm.field_media_title_cy'])
            ->map(fn (object $row): NodeFile => new NodeFile(
                fid: (int) $row->fid,
                url: $this->files->url((string) $row->uri),
                mime: (string) $row->filemime,
                width: $row->field_media_width === null ? null : (int) $row->field_media_width,
                height: $row->field_media_height === null ? null : (int) $row->field_media_height,
                label: array_filter(['en' => $row->field_media_title_en, 'cy' => $row->field_media_title_cy], is_string(...)),
                duration: $row->field_media_duration === null ? null : (float) $row->field_media_duration,
            ))
            ->all();
    }

    private function cover(int $nid): ?NodeFile
    {
        $row = $this->db->table('node__field_cover as c')
            ->join('file_managed as f', 'f.fid', '=', 'c.field_cover_target_id')
            ->where('c.entity_id', $nid)
            ->first(['f.fid', 'f.uri', 'f.filemime', 'c.field_cover_width', 'c.field_cover_height', 'c.field_cover_title']);

        return $row === null ? null : new NodeFile(
            fid: (int) $row->fid,
            url: $this->files->url((string) $row->uri),
            mime: (string) $row->filemime,
            width: (int) $row->field_cover_width,
            height: (int) $row->field_cover_height,
            label: $row->field_cover_title === null ? [] : ['en' => (string) $row->field_cover_title],
        );
    }

    /**
     * @return list<NodeTranscript>
     */
    private function transcripts(int $nid): array
    {
        return $this->db->table('node__field_transcript as t')
            ->join('file_managed as f', 'f.fid', '=', 't.field_transcript_target_id')
            ->where('t.entity_id', $nid)
            ->orderBy('t.delta')
            ->get(['f.fid', 'f.uri', 't.field_transcript_langcode', 't.field_transcript_label'])
            ->map(fn (object $row): NodeTranscript => new NodeTranscript(
                fid: (int) $row->fid,
                url: $this->files->url((string) $row->uri),
                langcode: (string) $row->field_transcript_langcode,
                label: (string) $row->field_transcript_label,
            ))
            ->all();
    }

    /**
     * The node, its first revision and one node_field_data and node__body row per language.
     * English is the default language.
     *
     * @param array<string, string> $title
     * @param array<string, string> $body
     */
    private function insertNode(int $nid, string $type, array $title, array $body, int $ownerUid, string $log): void
    {
        $now = now()->getTimestamp();
        $this->db->table('node')->insert(['nid' => $nid, 'type' => $type, 'uuid' => (string) Str::uuid()]);
        $vid = $this->addRevision($nid, $title['en'] ?? (string) reset($title), $log, $ownerUid);
        foreach ($title as $langcode => $value) {
            $this->db->table('node_field_data')->insert([
                'nid' => $nid, 'langcode' => $langcode, 'default_langcode' => $langcode === 'en', 'vid' => $vid, 'type' => $type,
                'title' => $value, 'uid' => $ownerUid, 'status' => 1, 'created' => $now, 'changed' => $now,
            ]);
        }
        foreach ($body as $langcode => $value) {
            $this->db->table('node__body')->insert(['entity_id' => $nid, 'langcode' => $langcode, 'delta' => 0, 'body_value' => $value]);
        }
    }

    private function addRevision(int $nid, string $title, string $log, int $uid): int
    {
        $vid = (int) $this->db->table('node_revision')->insertGetId([
            'nid' => $nid,
            'title' => $title,
            'revision_uid' => $uid,
            'revision_timestamp' => now()->getTimestamp(),
            'revision_log' => $log,
        ], 'vid');
        $this->db->table('node')->where('nid', $nid)->update(['vid' => $vid]);

        return $vid;
    }

    /**
     * The value of a single-value node__{field} table.
     */
    private function value(int $nid, string $field): ?string
    {
        $value = $this->db->table("node__$field")->where('entity_id', $nid)->where('delta', 0)->value("{$field}_value");

        return $value === null ? null : (string) $value;
    }

    private function setValue(int $nid, string $field, string|bool|null $value): void
    {
        if ($value === null) {
            $this->db->table("node__$field")->where('entity_id', $nid)->delete();

            return;
        }
        $this->db->table("node__$field")->updateOrInsert(['entity_id' => $nid, 'delta' => 0], ["{$field}_value" => $value]);
    }
}
