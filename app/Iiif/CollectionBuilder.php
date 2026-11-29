<?php

declare(strict_types=1);

namespace App\Iiif;

use App\Node\Node;
use App\Node\NodeRepository;
use Pcw\Iiif\Presentation\Mapping\CollectionMapper;
use Pcw\Iiif\Presentation\Mapping\FieldReader;
use Pcw\Iiif\Presentation\Mapping\MappingConfig;
use Pcw\Iiif\Presentation\Mapping\PublishingIdStrategy;
use Pcw\Iiif\Presentation\Model\Collection;

/**
 * A collection node as a IIIF Collection that lists its items' manifests by reference (tender
 * WP1), mapped by php-iiif's CollectionMapper. Each member is described by the item mapping in
 * ItemManifestBuilder: its label, date and first image. The collection and its members are mapped
 * from all their translations, so their labels are in English and Welsh.
 */
final class CollectionBuilder
{
    private readonly CollectionMapper $mapper;

    public function __construct(
        PublishingIdStrategy $ids,
        ItemManifestBuilder $items,
        private readonly NodeRepository $nodes,
    ) {
        $config = MappingConfig::create()
            ->defaultLanguage('en')
            ->label('title')
            ->summary('body')
            ->members('field_items')
            ->homepage(static fn (array $entity): array => [[
                'id' => url('/node/' . FieldReader::string($entity, 'nid')),
                'label' => ['en' => 'Collection page', 'cy' => 'Tudalen y casgliad'],
            ]]);
        $this->mapper = new CollectionMapper($ids, $config, $items->mapper());
    }

    public function build(Node $collection): Collection
    {
        $members = [];
        foreach ($collection->items as $nid) {
            $item = $this->nodes->load($nid);
            if ($item !== null && !$item->isCollection()) {
                $members[] = $item->translations();
            }
        }

        return $this->mapper->mapTranslations($collection->translations(), $members);
    }
}
