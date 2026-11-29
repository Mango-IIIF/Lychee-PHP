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
 * IIIF Content Search 2.0 over one item's published annotations (tender WP7), at
 * …/iiif/3/item/{nid}/search?q=. The search is a SQL LIKE over the label, text and linked
 * resource names in English and Welsh; php-iiif's SearchResponse formats the answer, with where
 * the query matched each annotation's text.
 */
final class AnnotationSearch
{
    public const PAGE_SIZE = 20;

    /** The fields whose text can match, in the order a match is looked for. */
    private const TEXT_FIELDS = [
        [AnnotationFields::BODY['en'], 'value'], [AnnotationFields::BODY['cy'], 'value'],
        [AnnotationFields::LABEL['en'], 'value'], [AnnotationFields::LABEL['cy'], 'value'],
        [AnnotationFields::RESOURCE, 'title_en'], [AnnotationFields::RESOURCE, 'title_cy'],
    ];

    public function __construct(
        private readonly AnnotationStorage $annotations,
        private readonly AnnotationMapper $mapper,
        private readonly PublishingIdStrategy $ids,
    ) {
    }

    /**
     * @param int $page numbered from 0
     */
    public function search(Node $node, string $query, int $page = 0): SearchResponse
    {
        $searchUrl = $this->ids->search($node->nid);
        $pageUrl = static fn (int $n): string => $searchUrl . '?' . http_build_query(['q' => $query, 'page' => $n], '', '&', PHP_QUERY_RFC3986);
        $response = SearchResponse::create($pageUrl($page));

        $query = trim($query);
        $matches = $query === '' ? [] : $this->annotations->searchPublished($node->nid, $query);
        $response->setPaging(total: count($matches), pageSize: self::PAGE_SIZE, page: $page, pageUrl: $pageUrl);

        foreach (array_slice($matches, $page * self::PAGE_SIZE, self::PAGE_SIZE) as $entity) {
            $response->addResult($this->mapper->map($entity), self::match($entity, $query));
        }

        return $response;
    }

    /**
     * Where the query falls in the first field that contains it, for the viewer to highlight.
     *
     * @param array<string, mixed> $entity
     */
    private static function match(array $entity, string $query): ?TextQuoteSelector
    {
        foreach (self::TEXT_FIELDS as [$field, $property]) {
            foreach (FieldReader::values($entity, $field, $property) as $text) {
                $selector = TextQuoteSelector::fromMatch((string) $text, $query);
                if ($selector !== null) {
                    return $selector;
                }
            }
        }

        return null;
    }
}
