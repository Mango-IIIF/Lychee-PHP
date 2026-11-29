<?php

declare(strict_types=1);

namespace App\Changeset;

use App\Account\Account;
use App\Annotation\AnnotationAccess;
use App\Annotation\AnnotationFields;
use App\Annotation\AnnotationStorage;
use App\Node\Node;
use App\Node\NodeRepository;
use Illuminate\Database\ConnectionInterface;
use Pcw\Iiif\Presentation\Mapping\IdStrategy;

/**
 * Saves a Lychee changeset: checks all of it, then writes all of it, annotations and table of
 * contents, in one database transaction.
 *
 * Created and edited annotations wait for moderation, unless a moderator or admin made the change
 * (AnnotationAccess::stateAfterChange()).
 *
 * This is the one service a Drupal controller or form submit handler calls.
 *
 * @phpstan-type Done array{action: string, submittedId: string, storedId: string, motivation: ?string, state: string, note?: string}
 */
final class ChangesetService
{
    public function __construct(
        private readonly ChangesetValidator $validator,
        private readonly ConnectionInterface $db,
        private readonly AnnotationStorage $annotations,
        private readonly AnnotationAccess $access,
        private readonly NodeRepository $nodes,
        private readonly IdStrategy $ids,
    ) {
    }

    /**
     * @throws ChangesetRejected with every problem found; nothing has been saved
     */
    public function save(Changeset $changeset, Node $node, Account $account): ChangesetResult
    {
        return $this->db->transaction(function () use ($changeset, $node, $account): ChangesetResult {
            $plan = $this->validator->validate($changeset, $node, $account);

            return $this->apply($plan, $node, $account);
        });
    }

    private function apply(ChangesetPlan $plan, Node $node, Account $account): ChangesetResult
    {
        $operations = [];
        // Lychee's draft id => the new annotation's URI, so the editor can replace its drafts.
        $idMap = [];
        foreach ($plan->operations as $operation) {
            $done = match ($operation->type) {
                OperationType::Create => $this->create($operation, $node, $account),
                OperationType::Update => $this->update($operation, $node, $account),
                OperationType::Delete => $this->delete($operation, $node),
            };
            $operations[] = $done;
            if ($operation->type === OperationType::Create) {
                $idMap[$done['submittedId']] = $done['storedId'];
            }
        }
        if ($plan->structures !== null) {
            $this->nodes->saveStructures($node, $plan->structures);
        }

        return new ChangesetResult($idMap, $operations, $plan->structures !== null);
    }

    /**
     * @return Done
     */
    private function create(Operation $operation, Node $node, Account $account): array
    {
        $uuid = (string) $operation->uuid;

        // The same draft sent twice (e.g. retried after a timeout) is saved once.
        $existing = $this->annotations->loadByUuid($uuid);
        if ($existing !== null && AnnotationFields::itemOf($existing) !== $node->nid) {
            throw ChangesetRejected::because(ChangesetError::conflict('created', $operation->submittedId, 'This draft id is already used on another item'));
        }
        if ($existing !== null) {
            return $this->done($operation, $node, $existing) + ['note' => 'Already saved by an earlier request; not saved again'];
        }

        $state = $this->access->stateAfterChange($account);

        return $this->done($operation, $node, $this->annotations->create($uuid, $account->uid, $operation->fields, $state));
    }

    /**
     * @return Done
     */
    private function update(Operation $operation, Node $node, Account $account): array
    {
        $state = $this->access->stateAfterChange($account);

        return $this->done($operation, $node, $this->annotations->update((int) $operation->entityId, $operation->fields, $state));
    }

    /**
     * @return Done
     */
    private function delete(Operation $operation, Node $node): array
    {
        $id = (int) $operation->entityId;
        $stored = $this->annotations->load($id) ?? throw new \LogicException('Checked in validation');
        $this->annotations->delete($id);

        return $this->done($operation, $node, $stored);
    }

    /**
     * @param array<string, mixed> $entity
     *
     * @return Done
     */
    private function done(Operation $operation, Node $node, array $entity): array
    {
        return [
            'action' => $operation->type->value,
            'submittedId' => $operation->submittedId,
            'storedId' => $this->ids->annotation($node->nid, AnnotationFields::idOf($entity)),
            'motivation' => AnnotationFields::motivationOf($entity),
            'state' => AnnotationFields::stateOf($entity)->value,
        ];
    }
}
