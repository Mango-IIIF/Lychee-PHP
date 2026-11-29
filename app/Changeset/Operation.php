<?php

declare(strict_types=1);

namespace App\Changeset;

/**
 * One checked change, ready to be written: an annotation to create, update or delete.
 */
final class Operation
{
    /**
     * @param array<string, list<array<string, mixed>>> $fields entity field values from AnnotationParser
     */
    private function __construct(
        public readonly OperationType $type,
        /** The id Lychee sent: a draft urn:uuid: for a create, the site's URI otherwise. */
        public readonly string $submittedId,
        /** The stored entity's id (null for a create). */
        public readonly ?int $entityId,
        public readonly array $fields = [],
        /** The draft's UUID, kept on the new entity (create only). */
        public readonly ?string $uuid = null,
    ) {
    }

    /**
     * @param array<string, list<array<string, mixed>>> $fields
     */
    public static function create(string $draftId, string $uuid, array $fields): self
    {
        return new self(OperationType::Create, $draftId, null, $fields, $uuid);
    }

    /**
     * @param array<string, list<array<string, mixed>>> $fields
     */
    public static function update(string $id, int $entityId, array $fields): self
    {
        return new self(OperationType::Update, $id, $entityId, $fields);
    }

    public static function delete(string $id, int $entityId): self
    {
        return new self(OperationType::Delete, $id, $entityId);
    }
}
