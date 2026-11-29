<?php

declare(strict_types=1);

namespace App\Changeset;

use Pcw\Iiif\Presentation\Validation\Violation;

/**
 * One problem with a changeset, located so the editor (or a developer) can find it.
 */
final class ChangesetError
{
    public function __construct(
        public readonly ErrorKind $kind,
        /** Which part of the changeset: "changeset", "created", "updated", "deleted" or "structures". */
        public readonly string $scope,
        /** The annotation's id as sent, or e.g. "created[2]" when it has none. */
        public readonly ?string $id,
        public readonly string $message,
        /** Where in the annotation, e.g. "body[0].language" (from php-iiif's violations). */
        public readonly string $path = '',
    ) {
    }

    public static function invalid(string $scope, ?string $id, string $message, string $path = ''): self
    {
        return new self(ErrorKind::Invalid, $scope, $id, $message, $path);
    }

    public static function conflict(string $scope, ?string $id, string $message): self
    {
        return new self(ErrorKind::Conflict, $scope, $id, $message);
    }

    public static function forbidden(string $scope, ?string $id, string $message): self
    {
        return new self(ErrorKind::Forbidden, $scope, $id, $message);
    }

    public static function fromViolation(string $scope, ?string $id, Violation $violation): self
    {
        return self::invalid($scope, $id, $violation->message, $violation->path);
    }

    /**
     * @return array{kind: string, scope: string, id: ?string, path: string, message: string}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'scope' => $this->scope,
            'id' => $this->id,
            'path' => $this->path,
            'message' => $this->message,
        ];
    }
}
