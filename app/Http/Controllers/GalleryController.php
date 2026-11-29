<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Account\Account;
use App\Annotation\AnnotationAccess;
use App\Annotation\AnnotationFields;
use App\Annotation\AnnotationStorage;
use App\Annotation\ModerationState;
use App\Iiif\UriScheme;
use App\Node\Node;
use App\Node\NodeRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Pcw\Iiif\Presentation\Mapping\PublishingIdStrategy;

/**
 * The public pages: the gallery of items and collections, and each node's page with the Mango
 * viewer (tender WP8.1 and WP8.2).
 */
final class GalleryController extends Controller
{
    /** W3C motivations as the item page names them. */
    private const KINDS = [
        'commenting' => 'Note',
        'tagging' => 'Tag',
        'identifying' => 'Identification',
        'supplementing' => 'Transcription',
        'linking' => 'Link',
        'highlighting' => 'Highlight',
    ];

    public function __construct(
        private readonly NodeRepository $nodes,
        private readonly AnnotationStorage $annotations,
        private readonly AnnotationAccess $access,
        private readonly PublishingIdStrategy $ids,
    ) {
    }

    public function gallery(): View
    {
        return view('gallery', [
            'items' => $this->nodes->items(),
            'collections' => $this->nodes->collections(),
            'annotationCounts' => $this->annotations->countPublishedByItem(),
        ]);
    }

    public function show(Request $request, Node $node): View
    {
        if ($node->isCollection()) {
            return view('collection', [
                'collection' => $node,
                'items' => array_filter(array_map($this->nodes->load(...), $node->items)),
                'collectionUrl' => $this->ids->collection($node->nid),
            ]);
        }

        $account = $request->user();
        $account = $account instanceof Account ? $account : null;
        $published = $this->annotations->loadByItem($node->nid, ModerationState::Published);

        return view('item', [
            'node' => $node,
            'manifestUrl' => $this->ids->manifest($node->nid),
            'annotationsUrl' => $this->ids->annotationPage($node->nid, UriScheme::ANNOTATIONS_PAGE),
            'annotationCount' => count($published),
            'annotations' => array_map(static fn (array $entity): array => [
                'kind' => self::KINDS[AnnotationFields::motivationOf($entity) ?? ''] ?? (string) AnnotationFields::motivationOf($entity),
                'text' => AnnotationFields::textOf($entity),
                'author' => AnnotationFields::ownerNameOf($entity),
                // AI attribution (WP8.2): the tool that suggested it, if any.
                'generator' => AnnotationFields::generatorOf($entity),
            ], $published),
            // Contributors are credited by display name (WP8.2).
            'contributors' => array_values(array_unique(array_map(AnnotationFields::ownerNameOf(...), $published))),
            'myPending' => $account === null ? 0 : count(array_filter(
                $this->annotations->loadByItem($node->nid, ModerationState::Pending),
                static fn (array $entity): bool => AnnotationFields::ownerOf($entity) === $account->uid,
            )),
            'canAnnotate' => $account !== null && $this->access->canAnnotate($account, $node),
            'canEdit' => $account !== null && $this->access->canEditNode($account, $node),
            'collections' => array_filter($this->nodes->collections(), static fn (Node $c): bool => in_array($node->nid, $c->items, true)),
        ]);
    }
}
