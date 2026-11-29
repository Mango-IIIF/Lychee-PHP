<?php

declare(strict_types=1);

namespace App\Iiif;

use App\Node\Node;
use App\Node\NodeRepository;
use Pcw\Iiif\Presentation\Exception\MappingException;
use Pcw\Iiif\Presentation\Mapping\HtmlSanitizer;
use Pcw\Iiif\Presentation\Mapping\PublishingIdStrategy;
use Pcw\Iiif\Presentation\Model\Collection;
use Pcw\Iiif\Presentation\Value\LanguageMap;

/**
 * Builds a IIIF Collection with references to its items' manifests.
 */
final class CollectionBuilder
{
    public function __construct(
        private readonly PublishingIdStrategy $ids,
        private readonly ItemManifestBuilder $items,
        private readonly NodeRepository $nodes,
    ) {}

    public function build(Node $node): Collection
    {
        $collection = Collection::create($this->ids->collection($node->nid));

        $html = new HtmlSanitizer;
        $label = LanguageMap::from($node->title)->map($html->toPlainText(...));
        if ($label->isEmpty()) {
            throw new MappingException('Collection has no label in title');
        }
        $collection->setLabel($label);

        $descriptions = array_intersect_key($node->body, $node->title);
        $summary = LanguageMap::from($descriptions)->map($html->toPlainText(...));
        if (! $summary->isEmpty()) {
            $collection->setSummary($summary);
        }
        $collection->addHomepage(url('/node/'.$node->nid), ['en' => 'Collection page', 'cy' => 'Tudalen y casgliad']);

        foreach ($node->items as $nid) {
            $item = $this->nodes->load($nid);
            if ($item !== null && ! $item->isCollection()) {
                $collection->addItem($this->items->buildReference($item));
            }
        }

        return $collection;
    }
}
