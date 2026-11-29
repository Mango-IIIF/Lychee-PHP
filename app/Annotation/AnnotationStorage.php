<?php

declare(strict_types=1);

namespace App\Annotation;

use Illuminate\Database\ConnectionInterface;

/**
 * Loads and saves annotation entities: base fields in annotation and annotation_field_data, every
 * other field in its own annotation__{field} table. Entities are the field arrays php-iiif reads
 * and writes, e.g. ['field_motivation' => [['value' => 'tagging']], …].
 *
 * (Drupal: $entityTypeManager->getStorage('annotation'), which does the same table work.)
 * Writes are expected inside a database transaction, so a changeset is saved whole or not at all.
 */
final class AnnotationStorage
{
    public function __construct(private readonly ConnectionInterface $db)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function load(int $id): ?array
    {
        return $this->loadMultiple([$id])[0] ?? null;
    }

    /**
     * Finds the annotation a draft became, so a re-sent draft is not saved twice.
     *
     * @return array<string, mixed>|null
     */
    public function loadByUuid(string $uuid): ?array
    {
        $id = $this->db->table('annotation')->where('uuid', $uuid)->value('id');

        return $id === null ? null : $this->load((int) $id);
    }

    /**
     * @param ModerationState|null $state only annotations in this state; null for all
     *
     * @return list<array<string, mixed>> the node's annotations, oldest first
     */
    public function loadByItem(int $nid, ?ModerationState $state = null): array
    {
        $ids = $this->db->table('annotation__field_item as i')
            ->join('annotation_field_data as d', 'd.id', '=', 'i.entity_id')
            ->where('i.field_item_target_id', $nid)
            ->when($state !== null, static fn ($query) => $query->where('d.moderation_state', $state?->value))
            ->orderBy('i.entity_id')
            ->pluck('i.entity_id');

        return $this->loadMultiple($ids->map(intval(...))->all());
    }

    /**
     * Every annotation in one state, oldest change first: e.g. the moderation queue.
     *
     * @return list<array<string, mixed>>
     */
    public function loadByState(ModerationState $state): array
    {
        $ids = $this->db->table('annotation_field_data')->where('moderation_state', $state->value)->orderBy('changed')->orderBy('id')->pluck('id');

        return $this->loadMultiple($ids->map(intval(...))->all());
    }

    /**
     * The node's published annotations whose label, text or linked resource names contain the
     * query, in English or Welsh (tender WP7).
     *
     * @return list<array<string, mixed>> oldest first
     */
    public function searchPublished(int $nid, string $query): array
    {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query) . '%';
        $columns = [];
        foreach (['en', 'cy'] as $langcode) {
            $columns[] = [AnnotationFields::LABEL[$langcode], AnnotationFields::LABEL[$langcode] . '_value'];
            $columns[] = [AnnotationFields::BODY[$langcode], AnnotationFields::BODY[$langcode] . '_value'];
            $columns[] = [AnnotationFields::RESOURCE, AnnotationFields::RESOURCE . "_title_$langcode"];
        }

        $ids = $this->db->table('annotation__field_item as i')
            ->join('annotation_field_data as d', 'd.id', '=', 'i.entity_id')
            ->where('i.field_item_target_id', $nid)
            ->where('d.moderation_state', ModerationState::Published->value)
            ->where(function ($matches) use ($columns, $like): void {
                foreach ($columns as [$field, $column]) {
                    $matches->orWhereExists(fn ($text) => $text->from("annotation__$field as t")
                        ->whereColumn('t.entity_id', 'i.entity_id')
                        ->whereRaw("t.$column LIKE ? ESCAPE '\\'", [$like]));
                }
            })
            ->orderBy('i.entity_id')
            ->pluck('i.entity_id');

        return $this->loadMultiple($ids->map(intval(...))->all());
    }

    /**
     * Whether the node has any published annotations: if not, its manifest doesn't refer to its
     * annotation page or search service.
     */
    public function hasPublished(int $nid): bool
    {
        return $this->db->table('annotation__field_item as i')
            ->join('annotation_field_data as d', 'd.id', '=', 'i.entity_id')
            ->where('i.field_item_target_id', $nid)
            ->where('d.moderation_state', ModerationState::Published->value)
            ->exists();
    }

    /**
     * @return array<int, int> nid => number of published annotations
     */
    public function countPublishedByItem(): array
    {
        return $this->db->table('annotation__field_item as i')
            ->join('annotation_field_data as d', 'd.id', '=', 'i.entity_id')
            ->where('d.moderation_state', ModerationState::Published->value)
            ->selectRaw('i.field_item_target_id AS nid, COUNT(*) AS total')
            ->groupBy('i.field_item_target_id')
            ->pluck('total', 'nid')
            ->map(intval(...))
            ->all();
    }

    /**
     * @param array<string, list<array<string, mixed>>> $fields from AnnotationParser
     *
     * @return array<string, mixed> the saved entity, with its new id
     */
    public function create(string $uuid, int $ownerUid, array $fields, ModerationState $state): array
    {
        $now = now()->getTimestamp();
        $id = (int) $this->db->table('annotation')->insertGetId(['uuid' => $uuid]);
        $this->db->table('annotation_field_data')->insert([
            'id' => $id, 'uid' => $ownerUid, 'moderation_state' => $state->value, 'created' => $now, 'changed' => $now,
        ]);
        $this->writeFields($id, $fields);

        return $this->load($id) ?? throw new \LogicException('The annotation was not saved');
    }

    /**
     * Replaces the annotation's fields. The id, uuid, owner and created date are kept.
     *
     * @param array<string, list<array<string, mixed>>> $fields from AnnotationParser
     *
     * @return array<string, mixed> the saved entity
     */
    public function update(int $id, array $fields, ModerationState $state): array
    {
        $this->db->table('annotation_field_data')->where('id', $id)->update(['moderation_state' => $state->value, 'changed' => now()->getTimestamp()]);
        $this->writeFields($id, $fields);

        return $this->load($id) ?? throw new \OutOfBoundsException(sprintf('No annotation %d', $id));
    }

    /**
     * A moderator's decision. The changed date is kept: it is when the content last changed.
     */
    public function setState(int $id, ModerationState $state): void
    {
        $this->db->table('annotation_field_data')->where('id', $id)->update(['moderation_state' => $state->value]);
    }

    /**
     * Its field rows go with it (ON DELETE CASCADE).
     */
    public function delete(int $id): void
    {
        $this->db->table('annotation')->where('id', $id)->delete();
    }

    /**
     * @param list<int> $ids
     *
     * @return list<array<string, mixed>> in the order of $ids, skipping any that don't exist
     */
    private function loadMultiple(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        // Base fields, with the owner's name alongside the reference, as Drupal's computed
        // `entity` property would give it. AnnotationFields uses it for the creator's name.
        $entities = [];
        $baseRows = $this->db->table('annotation as a')
            ->join('annotation_field_data as d', 'd.id', '=', 'a.id')
            ->join('users_field_data as u', 'u.uid', '=', 'd.uid')
            ->whereIn('a.id', $ids)
            ->get(['a.id', 'a.uuid', 'd.uid', 'u.name', 'd.moderation_state', 'd.created', 'd.changed']);
        foreach ($baseRows as $row) {
            $entities[(int) $row->id] = [
                AnnotationFields::ID => [['value' => (int) $row->id]],
                AnnotationFields::UUID => [['value' => $row->uuid]],
                AnnotationFields::OWNER => [['target_id' => (int) $row->uid, 'name' => $row->name]],
                AnnotationFields::STATE => [['value' => $row->moderation_state]],
                AnnotationFields::CREATED => [['value' => (int) $row->created]],
                AnnotationFields::CHANGED => [['value' => (int) $row->changed]],
                ...array_fill_keys(array_keys(AnnotationFields::STORAGE), []),
            ];
        }

        foreach (AnnotationFields::STORAGE as $field => $properties) {
            $columns = array_map(static fn (string $p): string => "{$field}_{$p} as $p", $properties);
            $rows = $this->db->table("annotation__$field")
                ->whereIn('entity_id', $ids)
                ->orderBy('entity_id')
                ->orderBy('delta')
                ->get(['entity_id', ...$columns]);
            foreach ($rows as $row) {
                $item = array_filter(array_intersect_key((array) $row, array_flip($properties)), static fn (mixed $v): bool => $v !== null);
                $entities[(int) $row->entity_id][$field][] = $item;
            }
        }

        return array_values(array_filter(array_map(static fn (int $id): ?array => $entities[$id] ?? null, $ids)));
    }

    /**
     * Replaces the rows of every field given.
     *
     * @param array<string, list<array<string, mixed>>> $fields
     */
    private function writeFields(int $id, array $fields): void
    {
        foreach (AnnotationFields::STORAGE as $field => $properties) {
            if (!array_key_exists($field, $fields)) {
                continue;
            }
            $this->db->table("annotation__$field")->where('entity_id', $id)->delete();
            foreach (array_values($fields[$field]) as $delta => $item) {
                $row = ['entity_id' => $id, 'delta' => $delta];
                foreach ($properties as $property) {
                    $row["{$field}_{$property}"] = $item[$property] ?? null;
                }
                $this->db->table("annotation__$field")->insert($row);
            }
        }
    }
}
