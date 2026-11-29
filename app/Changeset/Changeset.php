<?php

declare(strict_types=1);

namespace App\Changeset;

/**
 * What Lychee's getChangeset() sends: the session's changes to one item.
 *
 *   { manifestId, created: [Annotation], updated: [Annotation], deleted: [id],
 *     structuresChanged, structures?: [Range] }
 *
 * Only the envelope is checked here. The annotations inside are checked one by one by
 * ChangesetValidator, so that every problem can be reported, not just the first.
 */
final class Changeset
{
    /**
     * @param list<mixed> $created annotations with draft urn:uuid: ids
     * @param list<mixed> $updated annotations with the ids the site gave them
     * @param list<mixed> $deleted ids
     * @param list<mixed>|null $structures the whole table of contents, when it changed
     * @param array<string, string> $expectedModified optional base timestamps keyed by annotation id
     */
    public function __construct(
        public readonly string $manifestId,
        public readonly array $created = [],
        public readonly array $updated = [],
        public readonly array $deleted = [],
        public readonly bool $structuresChanged = false,
        public readonly ?array $structures = null,
        public readonly array $expectedModified = [],
    ) {
    }

    /**
     * @param array<mixed> $data decoded JSON
     *
     * @throws ChangesetRejected if the envelope is malformed
     */
    public static function fromArray(array $data): self
    {
        $errors = [];
        $manifestId = $data['manifestId'] ?? null;
        if (!is_string($manifestId) || $manifestId === '') {
            $errors[] = ChangesetError::invalid('changeset', null, 'The changeset needs a manifestId', 'manifestId');
        }
        foreach (['created', 'updated', 'deleted'] as $list) {
            if (isset($data[$list]) && !(is_array($data[$list]) && array_is_list($data[$list]))) {
                $errors[] = ChangesetError::invalid('changeset', null, sprintf('"%s" must be a list', $list), $list);
            }
        }
        $structures = $data['structures'] ?? null;
        if ($structures !== null && !(is_array($structures) && array_is_list($structures))) {
            $errors[] = ChangesetError::invalid('changeset', null, '"structures" must be a list of Ranges', 'structures');
        }
        $expectedModified = [];
        if (isset($data['expectedModified'])) {
            $rawExpected = $data['expectedModified'];
            if (!is_array($rawExpected) || ($rawExpected !== [] && array_is_list($rawExpected))) {
                $errors[] = ChangesetError::invalid('changeset', null, '"expectedModified" must be an object mapping annotation ids to timestamps', 'expectedModified');
            } else {
                foreach ($rawExpected as $id => $timestamp) {
                    if (!is_string($id) || $id === '' || !is_string($timestamp) || trim($timestamp) === '') {
                        $errors[] = ChangesetError::invalid('changeset', is_string($id) ? $id : null, '"expectedModified" entries must map annotation ids to non-empty timestamps', 'expectedModified');
                    } else {
                        $expectedModified[$id] = trim($timestamp);
                    }
                }
            }
        }
        if ($errors !== []) {
            throw new ChangesetRejected($errors);
        }

        return new self(
            manifestId: (string) $manifestId,
            created: $data['created'] ?? [],
            updated: $data['updated'] ?? [],
            deleted: $data['deleted'] ?? [],
            structuresChanged: ($data['structuresChanged'] ?? false) === true,
            structures: $structures,
            expectedModified: $expectedModified,
        );
    }
}
