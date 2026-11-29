<?php

declare(strict_types=1);

namespace App\Changeset;

/**
 * A changeset that passed every check: what ChangesetService will write.
 */
final class ChangesetPlan
{
    /**
     * @param list<Operation> $operations
     * @param list<array<string, mixed>>|null $structures the cleaned table of contents, or null to leave it as it is
     */
    public function __construct(
        public readonly array $operations,
        public readonly ?array $structures = null,
    ) {
    }
}
