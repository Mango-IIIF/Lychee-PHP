<?php

declare(strict_types=1);

namespace App\Iiif;

use App\Annotation\AnnotationFields;
use App\Annotation\AnnotationStorage;
use App\Annotation\ModerationState;
use App\Node\Node;
use Pcw\Iiif\Presentation\Mapping\AnnotationMapper;
use Pcw\Iiif\Presentation\Mapping\IdStrategy;
use Pcw\Iiif\Presentation\Model\Annotation;
use Pcw\Iiif\Presentation\Model\AnnotationPage;

/**
 * Publishes an item's annotations with php-iiif's AnnotationMapper (fields → W3C JSON). Only
 * published annotations are public: pending and rejected ones never appear here (tender WP2/WP3).
 */
final class AnnotationPagePublisher
{
    public function __construct(
        private readonly IdStrategy $ids,
        private readonly AnnotationMapper $mapper,
        private readonly AnnotationStorage $annotations,
    ) {
    }

    /**
     * …/iiif/3/item/{nid}/annotations
     */
    public function page(Node $node): AnnotationPage
    {
        $published = $this->annotations->loadByItem($node->nid, ModerationState::Published);
        $pages = $this->mapper->mapPages($published, AnnotationMapper::GROUP_BY_ITEM);

        // GROUP_BY_ITEM gives one page per item, named "annotations"; an item with none gets an empty page.
        return $pages[$node->nid] ?? AnnotationPage::create($this->ids->annotationPage($node->nid, UriScheme::ANNOTATIONS_PAGE));
    }

    /**
     * …/iiif/3/item/{nid}/annotation/{aid}, if it is published.
     */
    public function annotation(Node $node, int $id): ?Annotation
    {
        $entity = $this->annotations->load($id);
        if ($entity === null || AnnotationFields::itemOf($entity) !== $node->nid || AnnotationFields::stateOf($entity) !== ModerationState::Published) {
            return null;
        }

        return $this->mapper->map($entity);
    }
}
