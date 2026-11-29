<?php

declare(strict_types=1);

namespace App\Changeset;

use App\Account\Account;
use App\Annotation\AnnotationAccess;
use App\Annotation\AnnotationFields;
use App\Annotation\AnnotationStorage;
use App\Iiif\ItemManifestBuilder;
use App\Node\Node;
use Pcw\Iiif\Presentation\Exception\InvalidResourceException;
use Pcw\Iiif\Presentation\Input\PresentationInput;
use Pcw\Iiif\Presentation\Mapping\AnnotationMapper;
use Pcw\Iiif\Presentation\Mapping\AnnotationParser;
use Pcw\Iiif\Presentation\Mapping\IdStrategy;
use Pcw\Iiif\Presentation\Model\Manifest;
use Pcw\Iiif\Presentation\Validation\Violation;

/**
 * Checks a whole changeset before anything is written, and turns it into a plan of operations.
 *
 * For every annotation it answers:
 * 1. Is it one this site can change? (draft id for a create; this node's URI for an update/delete)
 * 2. May this user do it? (AnnotationAccess: the item's owner and crowdsourcing setting, and the
 *    stored creator, never the submitted one)
 * 3. Can it be stored, and is it about this item? (php-iiif's AnnotationParser, given the item's
 *    manifest, checks the target canvas and manifest; AnnotationMapper checks the motivation rules)
 *
 * Every problem is collected, so the user sees them all at once.
 */
final class ChangesetValidator
{
    private const DRAFT_ID = '/^urn:uuid:([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$/i';

    public function __construct(
        private readonly IdStrategy $ids,
        private readonly ItemManifestBuilder $manifests,
        private readonly AnnotationParser $parser,
        private readonly AnnotationMapper $mapper,
        private readonly AnnotationStorage $annotations,
        private readonly AnnotationAccess $access,
        private readonly PresentationInput $structuresInput,
    ) {
    }

    /**
     * @throws ChangesetRejected listing every problem
     */
    public function validate(Changeset $changeset, Node $node, Account $account): ChangesetPlan
    {
        if ($node->isCollection()) {
            throw ChangesetRejected::because(ChangesetError::invalid('changeset', null, 'Collections are not annotated; annotate their items'));
        }
        $manifest = $this->manifests->build($node);
        if ($changeset->manifestId !== $manifest->getId()) {
            throw ChangesetRejected::because(ChangesetError::invalid(
                'changeset',
                null,
                sprintf('The changeset is for %s, but this item\'s manifest is %s', $changeset->manifestId, $manifest->getId()),
                'manifestId',
            ));
        }

        $errors = [];
        $operations = [];
        foreach ($changeset->created as $index => $annotation) {
            $operations[] = $this->collect($errors, fn (): Operation => $this->planCreate($annotation, "created[$index]", $node, $manifest, $account));
        }
        foreach ($changeset->updated as $index => $annotation) {
            $operations[] = $this->collect($errors, fn (): Operation => $this->planUpdate($annotation, "updated[$index]", $node, $manifest, $account, $changeset->expectedModified));
        }
        foreach ($changeset->deleted as $index => $id) {
            $operations[] = $this->collect($errors, fn (): Operation => $this->planDelete($id, "deleted[$index]", $node, $account, $changeset->expectedModified));
        }
        $structures = $this->collect($errors, fn (): ?array => $this->planStructures($changeset, $node, $manifest, $account));

        if ($errors !== []) {
            throw new ChangesetRejected($errors);
        }

        return new ChangesetPlan(array_values(array_filter($operations)), $structures);
    }

    private function planCreate(mixed $annotation, string $ref, Node $node, Manifest $manifest, Account $account): Operation
    {
        $annotation = self::object($annotation, 'created', $ref);
        $draftId = is_string($annotation['id'] ?? null) ? $annotation['id'] : $ref;
        $uuid = preg_match(self::DRAFT_ID, $draftId, $match) === 1 ? strtolower($match[1]) : null;
        if ($uuid === null) {
            throw ChangesetRejected::because(ChangesetError::invalid('created', $draftId, 'A new annotation needs a draft "urn:uuid:" id; the site gives it its permanent URI', 'id'));
        }
        if (!$this->access->canAnnotate($account, $node)) {
            throw ChangesetRejected::because(ChangesetError::forbidden('created', $draftId, 'You may not annotate this item: only its owner may, unless they let anyone annotate it'));
        }

        return Operation::create($draftId, $uuid, $this->toFields('created', $draftId, $annotation, $node, $manifest));
    }

    /**
     * @param array<string, string> $expectedModified
     */
    private function planUpdate(mixed $annotation, string $ref, Node $node, Manifest $manifest, Account $account, array $expectedModified = []): Operation
    {
        $annotation = self::object($annotation, 'updated', $ref);
        $id = is_string($annotation['id'] ?? null) ? $annotation['id'] : $ref;
        $stored = $this->stored('updated', $id, $node);
        if (!$this->access->canUpdate($account, $node, $stored)) {
            throw ChangesetRejected::because(ChangesetError::forbidden('updated', $id, 'You may not edit this annotation: only its creator, the item\'s owner or an admin may'));
        }
        $this->checkExpectedVersion('updated', $id, $stored, $expectedModified);

        return Operation::update($id, AnnotationFields::idOf($stored), $this->toFields('updated', $id, $annotation, $node, $manifest));
    }

    /**
     * @param array<string, string> $expectedModified
     */
    private function planDelete(mixed $id, string $ref, Node $node, Account $account, array $expectedModified = []): Operation
    {
        if (!is_string($id) || $id === '') {
            throw ChangesetRejected::because(ChangesetError::invalid('deleted', $ref, 'Deleted annotations are listed by their id'));
        }
        $stored = $this->stored('deleted', $id, $node);
        if (!$this->access->canDelete($account, $node, $stored)) {
            throw ChangesetRejected::because(ChangesetError::forbidden('deleted', $id, 'You may not delete this annotation: only its creator, the item\'s owner or an admin may'));
        }
        $this->checkExpectedVersion('deleted', $id, $stored, $expectedModified);

        return Operation::delete($id, AnnotationFields::idOf($stored));
    }

    /**
     * Optimistic concurrency check: if the editor reported the version timestamp it loaded for
     * this annotation, refuse the write with 409 Conflict when the stored entity has moved on.
     *
     * @param array<string, mixed> $stored
     * @param array<string, string> $expectedModified
     */
    private function checkExpectedVersion(string $scope, string $id, array $stored, array $expectedModified): void
    {
        if (!array_key_exists($id, $expectedModified)) {
            return;
        }
        $expected = AnnotationParser::parseTimestamp($expectedModified[$id]);
        if ($expected === null) {
            throw ChangesetRejected::because(ChangesetError::invalid($scope, $id, 'expectedModified must be a valid ISO-8601 timestamp', 'expectedModified'));
        }
        $current = $this->mapper->timestamp($stored);
        if ($current !== null && $current->getTimestamp() !== $expected->getTimestamp()) {
            throw ChangesetRejected::because(ChangesetError::conflict($scope, $id, 'This annotation was changed by someone else since you loaded the page; reload and try again'));
        }
    }

    /**
     * The saved table of contents, cleaned by php-iiif's PresentationInput, or null if unchanged.
     *
     * @return list<array<string, mixed>>|null
     */
    private function planStructures(Changeset $changeset, Node $node, Manifest $manifest, Account $account): ?array
    {
        if (!$changeset->structuresChanged) {
            return null;
        }
        if (!$this->access->canEditStructures($account, $node)) {
            throw ChangesetRejected::because(ChangesetError::forbidden('structures', null, 'Only the item\'s owner or an admin may change its table of contents'));
        }

        // Given the manifest, PresentationInput also refuses a Range on a canvas that isn't the item's.
        $result = $this->structuresInput->structures($changeset->structures ?? [], $manifest);
        $errors = self::errorsFrom($result->violations, 'structures', null);
        if ($errors !== []) {
            throw new ChangesetRejected($errors);
        }

        /** @var list<array<string, mixed>> */
        return $result->data ?? [];
    }

    /**
     * The entity an update or delete refers to. Only annotations whose URI this site minted for
     * this node can be changed.
     *
     * @return array<string, mixed>
     */
    private function stored(string $scope, string $id, Node $node): array
    {
        $parts = $this->ids->parseAnnotation($id);
        if ($parts === null) {
            throw ChangesetRejected::because(ChangesetError::invalid($scope, $id, 'This annotation is not stored by this site, so it cannot be changed here'));
        }
        if ($parts['item'] !== (string) $node->nid) {
            throw ChangesetRejected::because(ChangesetError::invalid($scope, $id, sprintf('This annotation belongs to node %s, not %d', $parts['item'], $node->nid)));
        }
        $entity = $this->annotations->load((int) $parts['key']);
        if ($entity === null || AnnotationFields::itemOf($entity) !== $node->nid) {
            throw ChangesetRejected::because(ChangesetError::conflict($scope, $id, 'This annotation no longer exists; someone may have deleted it since the page was loaded'));
        }

        return $entity;
    }

    /**
     * The annotation as entity fields, checked against the item and the motivation rules.
     *
     * @param array<string, mixed> $annotation
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function toFields(string $scope, string $id, array $annotation, Node $node, Manifest $manifest): array
    {
        try {
            // Given the manifest, the parser rejects a target on any other canvas or manifest.
            $fields = $this->parser->parse($annotation, item: $node->nid, manifest: $manifest);
        } catch (InvalidResourceException $e) {
            throw new ChangesetRejected(self::errorsFrom($e->violations(), $scope, $id));
        }

        // e.g. "a tagging annotation needs text in at least one language".
        $errors = self::errorsFrom($this->mapper->check($fields), $scope, $id);
        if ($errors !== []) {
            throw new ChangesetRejected($errors);
        }

        return $fields;
    }

    /**
     * Runs one check, adding its errors to $errors instead of stopping at the first.
     *
     * @template T
     *
     * @param list<ChangesetError> $errors
     * @param callable(): T $check
     *
     * @return T|null
     */
    private function collect(array &$errors, callable $check): mixed
    {
        try {
            return $check();
        } catch (ChangesetRejected $rejected) {
            array_push($errors, ...$rejected->errors);

            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function object(mixed $value, string $scope, string $ref): array
    {
        if (!is_array($value) || array_is_list($value)) {
            throw ChangesetRejected::because(ChangesetError::invalid($scope, $ref, 'Each annotation must be a JSON object'));
        }

        return $value;
    }

    /**
     * The errors among php-iiif's violations (warnings are left out).
     *
     * @param list<Violation> $violations
     *
     * @return list<ChangesetError>
     */
    private static function errorsFrom(array $violations, string $scope, ?string $id): array
    {
        return array_values(array_map(
            static fn (Violation $v): ChangesetError => ChangesetError::fromViolation($scope, $id, $v),
            array_filter($violations, static fn (Violation $v): bool => $v->isError()),
        ));
    }
}
