<?php

declare(strict_types=1);

namespace App\Changeset;

/**
 * A changeset that was not saved, with every reason why. Nothing in it was written.
 */
final class ChangesetRejected extends \RuntimeException
{
    /**
     * @param list<ChangesetError> $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(sprintf('Changeset rejected (%d problem%s)', count($errors), count($errors) === 1 ? '' : 's'));
    }

    public static function because(ChangesetError $error): self
    {
        return new self([$error]);
    }

    /**
     * The status for the whole response: invalid JSON (422) outranks a conflict (409), which
     * outranks a permission problem (403).
     */
    public function httpStatus(): int
    {
        $statuses = array_map(static fn (ChangesetError $e): int => $e->kind->httpStatus(), $this->errors);
        foreach ([422, 409, 403] as $status) {
            if (in_array($status, $statuses, true)) {
                return $status;
            }
        }

        return 422;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function errorsToArray(): array
    {
        return array_map(static fn (ChangesetError $e): array => $e->toArray(), $this->errors);
    }
}
