<?php

declare(strict_types=1);

namespace App\Iiif;

use App\Annotation\AnnotationFields;
use App\Annotation\AnnotationStorage;
use App\Node\Node;
use Pcw\Iiif\Presentation\Annotation\Selector\TextQuoteSelector;
use Pcw\Iiif\Presentation\Mapping\AnnotationMapper;
use Pcw\Iiif\Presentation\Mapping\FieldReader;
use Pcw\Iiif\Presentation\Mapping\PublishingIdStrategy;
use Pcw\Iiif\Presentation\Search\SearchResponse;

/**
 * Searches an item's published annotations and builds the IIIF Content Search 2.0 response, at
 * …/iiif/3/item/{nid}/search?q=…&page=…
 *
 * The response is one page of results:
 *
 *   {
 *     "@context": "http://iiif.io/api/search/2/context.json",
 *     "id": "…/search?q=castle&page=0",                         this page
 *     "type": "AnnotationPage",
 *     "startIndex": 0,
 *     "partOf": {                                                all the results
 *       "id": "…/search?q=castle", "type": "AnnotationCollection", "total": 2,
 *       "first": {"id": "…/search?q=castle&page=0", …}, "last": {…}
 *     },
 *     "items": [                                                 the annotations found, as published
 *       {"id": "…/annotation/1", "type": "Annotation", "motivation": "commenting", "body": …},
 *       {"id": "…/annotation/3", "type": "Annotation", "motivation": "identifying", "body": …}
 *     ],
 *     "annotations": [{"type": "AnnotationPage", "items": [      where the query is in each one's text
 *       {
 *         "id": "…/search?q=castle&page=0#match-1", "type": "Annotation", "motivation": "contextualizing",
 *         "target": {"type": "SpecificResource", "source": "…/annotation/1", "selector": [
 *           {"type": "TextQuoteSelector", "prefix": "Only parts of the ", "exact": "castle", "suffix": "'s towers and walls still"}
 *         ]}
 *       },
 *       …
 *     ]}]
 *   }
 *
 * "prev" and "next" are added when there are pages either side. The search itself is this site's
 * (a SQL LIKE in AnnotationStorage); php-iiif's SearchResponse only writes the answer.
 */
final class AnnotationSearch
{
    public const PAGE_SIZE = 20;

    /**
     * The text a query is looked for in, as [field, property]: each annotation's text, its label,
     * and the names of what it links to, in English and Welsh. A match is highlighted in the first
     * of these that contains it.
     *
     * @var list<array{string, string}>
     */
    public const SEARCHED_TEXT = [
        [AnnotationFields::BODY['en'], 'value'],
        [AnnotationFields::BODY['cy'], 'value'],
        [AnnotationFields::LABEL['en'], 'value'],
        [AnnotationFields::LABEL['cy'], 'value'],
        [AnnotationFields::RESOURCE, 'title_en'],
        [AnnotationFields::RESOURCE, 'title_cy'],
    ];

    public function __construct(
        private readonly AnnotationStorage $annotations,
        private readonly AnnotationMapper $mapper,
        private readonly PublishingIdStrategy $ids,
    ) {}

    /**
     * @param  string  $query  as the reader typed it: searched for as one phrase, ignoring case
     * @param  int  $page  numbered from 0
     */
    public function search(Node $node, string $query, int $page = 0): SearchResponse
    {
        $response = SearchResponse::create($this->pageUrl($node, $query, $page));

        $phrase = trim($query);
        $found = $this->findPublishedAnnotations($node, $phrase);
        $this->setPaging($response, $node, $query, $page, count($found));

        $onThisPage = array_slice($found, $page * self::PAGE_SIZE, self::PAGE_SIZE);
        $this->addResults($response, $onThisPage, $phrase);

        return $response;
    }

    /**
     * The item's published annotations with the phrase in any SEARCHED_TEXT, oldest first. A blank
     * query finds nothing.
     *
     * @return list<array<string, mixed>> annotation entities
     */
    private function findPublishedAnnotations(Node $node, string $phrase): array
    {
        if ($phrase === '') {
            return [];
        }

        return $this->annotations->searchPublished($node->nid, $phrase, self::SEARCHED_TEXT);
    }

    /**
     * partOf (the total, and the first and last pages), startIndex, and prev and next.
     */
    private function setPaging(SearchResponse $response, Node $node, string $query, int $page, int $total): void
    {
        $response->setPaging(
            total: $total,
            pageSize: self::PAGE_SIZE,
            page: $page,
            pageUrl: fn (int $n): string => $this->pageUrl($node, $query, $n),
        );
    }

    /**
     * Each annotation found goes in "items", exactly as it is published at …/annotations. Where
     * the phrase is in its text goes in "annotations", for the viewer to highlight.
     *
     * @param  list<array<string, mixed>>  $entities
     */
    private function addResults(SearchResponse $response, array $entities, string $phrase): void
    {
        foreach ($entities as $entity) {
            $annotation = $this->mapper->map($entity);
            $match = $this->findMatch($entity, $phrase);
            $response->addResult($annotation, $match);
        }
    }

    /**
     * The phrase and a few words either side of it, from the first SEARCHED_TEXT that contains it.
     *
     * @param  array<string, mixed>  $entity
     */
    private function findMatch(array $entity, string $phrase): ?TextQuoteSelector
    {
        foreach (self::SEARCHED_TEXT as [$field, $property]) {
            foreach (FieldReader::values($entity, $field, $property) as $text) {
                $match = TextQuoteSelector::fromMatch((string) $text, $phrase);
                if ($match !== null) {
                    return $match;
                }
            }
        }

        return null;
    }

    /**
     * A page's URL, which is also its id. It keeps the query as the reader typed it.
     */
    private function pageUrl(Node $node, string $query, int $page): string
    {
        $parameters = http_build_query(['q' => $query, 'page' => $page], '', '&', PHP_QUERY_RFC3986);

        return $this->ids->search($node->nid).'?'.$parameters;
    }
}
