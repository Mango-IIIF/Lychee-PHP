<?php

declare(strict_types=1);

namespace App\Annotation;

use App\Account\Account;
use App\Node\Node;

/**
 * Who may do what with annotations, following the tender (WP3). The POC's version of a Drupal
 * entity access handler, with permissions a module would declare in its *.permissions.yml
 * (granted to roles in database/seeders/UserSeeder.php).
 *
 * - An item's owner may always annotate it. Any other logged-in user may, if the owner has turned
 *   on "Let anyone annotate" (crowdsourcing).
 * - An annotation may be edited or deleted by its creator, the item's owner, or an admin. A
 *   volunteer cannot change someone else's annotation.
 * - The table of contents belongs to the item: its owner or an admin may change it.
 * - Moderators publish or reject annotations. Theirs (and admins') are published straight away;
 *   everyone else's wait as pending.
 *
 * Ownership is read from storage, never from the submitted JSON: a volunteer could otherwise claim
 * someone else's annotation by sending their id as its `creator`.
 */
final class AnnotationAccess
{
    /** Annotate items whose owner allows it. Every logged-in user has it. */
    public const ANNOTATE = 'create annotation';
    /** Publish and reject annotations. */
    public const MODERATE = 'moderate annotations';
    /** Annotate any item, and edit or delete any annotation or table of contents. */
    public const ADMINISTER = 'administer annotations';

    public function canAnnotate(Account $account, Node $node): bool
    {
        if ($node->isCollection()) {
            return false;
        }

        return $this->isAdmin($account)
            || $this->owns($account, $node)
            || ($node->allowsAnnotations && $account->hasPermission(self::ANNOTATE));
    }

    /**
     * @param array<string, mixed> $stored the annotation as saved
     */
    public function canUpdate(Account $account, Node $node, array $stored): bool
    {
        return $this->isAdmin($account) || $this->owns($account, $node) || AnnotationFields::ownerOf($stored) === $account->uid;
    }

    /**
     * @param array<string, mixed> $stored the annotation as saved
     */
    public function canDelete(Account $account, Node $node, array $stored): bool
    {
        return $this->canUpdate($account, $node, $stored);
    }

    /**
     * The node edit form: the titles and the crowdsourcing setting.
     */
    public function canEditNode(Account $account, Node $node): bool
    {
        return $this->isAdmin($account) || $this->owns($account, $node);
    }

    /**
     * The item's table of contents (chapters): those who may edit the item.
     */
    public function canEditStructures(Account $account, Node $node): bool
    {
        return !$node->isCollection() && $this->canEditNode($account, $node);
    }

    public function canModerate(Account $account): bool
    {
        return $account->hasPermission(self::MODERATE) || $this->isAdmin($account);
    }

    /**
     * What a change by this user leaves the annotation as.
     */
    public function stateAfterChange(Account $account): ModerationState
    {
        return $this->canModerate($account) ? ModerationState::Published : ModerationState::Pending;
    }

    /**
     * Whether the editor should show this user an annotation that isn't published: their own, and
     * on their own item, everyone's (they may edit those). Moderators see all of them.
     *
     * @param array<string, mixed> $stored
     */
    public function canSeeUnpublished(Account $account, Node $node, array $stored): bool
    {
        return $this->canModerate($account) || $this->canUpdate($account, $node, $stored);
    }

    /**
     * The same rules in the shape of Lychee's `annotations` options, so the editor only offers
     * what the server will accept.
     *
     * @return array{permissions: array{edit: string, delete: string}, visibility: string, contents: bool}
     */
    public function editorOptions(Account $account, Node $node): array
    {
        // Those who may edit the item may change any annotation on it; anyone else only their own.
        $scope = $this->canEditNode($account, $node) ? 'all' : 'own';

        return [
            'permissions' => ['edit' => $scope, 'delete' => $scope],
            'visibility' => 'all',
            'contents' => $this->canEditStructures($account, $node),
        ];
    }

    private function isAdmin(Account $account): bool
    {
        return $account->hasPermission(self::ADMINISTER);
    }

    private function owns(Account $account, Node $node): bool
    {
        return $node->ownerUid === $account->uid;
    }
}
