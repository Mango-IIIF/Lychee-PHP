<?php

declare(strict_types=1);

namespace App\Iiif;

use App\Account\Account;
use App\Annotation\AnnotationAccess;
use App\Annotation\AnnotationFields;
use App\Annotation\AnnotationStorage;
use App\Annotation\ModerationState;
use App\Node\Node;
use Pcw\Iiif\Presentation\Mapping\AnnotationMapper;
use Pcw\Iiif\Presentation\Model\AnnotationPage;

/**
 * The annotations the editor loads besides the public manifest's, for a logged-in user.
 *
 * The public manifest only refers to published annotations, so a user would lose sight of theirs
 * while they wait for moderation, and might add them again. The editor opens the public manifest
 * and also loads this private page (Lychee's `annotations.sources`), which adds the pending
 * annotations the user may see, marked "Draft". Lychee merges the two by id, using this page's
 * copy. Served by AnnotateController, to logged-in users only.
 */
final class EditorSource
{
    public function __construct(
        private readonly AnnotationMapper $mapper,
        private readonly AnnotationStorage $annotations,
        private readonly AnnotationAccess $access,
    ) {
    }

    public static function pageUrl(Node $node): string
    {
        return url("/node/{$node->nid}/annotate/annotations");
    }

    /**
     * Published annotations, plus the pending ones this user may see: their own, everyone's on an
     * item they own, or all of them for a moderator. Rejected annotations are left out.
     */
    public function page(Node $node, Account $account): AnnotationPage
    {
        $visible = array_filter(
            $this->annotations->loadByItem($node->nid),
            fn (array $entity): bool => match (AnnotationFields::stateOf($entity)) {
                ModerationState::Published => true,
                ModerationState::Pending => $this->access->canSeeUnpublished($account, $node, $entity),
                ModerationState::Rejected => false,
            },
        );

        return AnnotationPage::create(self::pageUrl($node))->addItems(array_map($this->mapper->map(...), array_values($visible)));
    }
}
