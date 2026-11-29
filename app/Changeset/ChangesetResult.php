<?php

declare(strict_types=1);

namespace App\Changeset;

use App\Annotation\ModerationState;

/**
 * What a saved changeset did, for the response and the submission log.
 */
final class ChangesetResult
{
    /**
     * @param array<string, string> $idMap draft urn:uuid: id => the URI the site gave the annotation
     * @param list<array{action: string, submittedId: string, storedId: string, motivation: ?string, state: string, note?: string}> $operations
     */
    public function __construct(
        public readonly array $idMap,
        public readonly array $operations,
        public readonly bool $structuresSaved,
    ) {
    }

    /**
     * @return array{created: int, updated: int, deleted: int, pending: int, structuresSaved: bool}
     */
    public function summary(): array
    {
        $count = fn (OperationType $type): int => count(array_filter(
            $this->operations,
            static fn (array $op): bool => $op['action'] === $type->value,
        ));

        return [
            'created' => $count(OperationType::Create),
            'updated' => $count(OperationType::Update),
            'deleted' => $count(OperationType::Delete),
            // Created or edited, and now waiting for a moderator.
            'pending' => count(array_filter(
                $this->operations,
                static fn (array $op): bool => $op['action'] !== OperationType::Delete->value && $op['state'] === ModerationState::Pending->value,
            )),
            'structuresSaved' => $this->structuresSaved,
        ];
    }
}
