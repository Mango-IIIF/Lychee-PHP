<?php

declare(strict_types=1);

namespace App\Iiif;

use App\Account\AccountRepository;
use App\Annotation\AnnotationStorage;
use App\Node\Node;
use App\Node\NodeRepository;
use Pcw\Iiif\Presentation\Input\PresentationInput;
use Pcw\Iiif\Presentation\Mapping\FieldReader;
use Pcw\Iiif\Presentation\Mapping\ManifestMapper;
use Pcw\Iiif\Presentation\Mapping\MappingConfig;
use Pcw\Iiif\Presentation\Mapping\PublishingIdStrategy;
use Pcw\Iiif\Presentation\Mapping\Resolver\MapRightsResolver;
use Pcw\Iiif\Presentation\Mapping\Resolver\RightsResult;
use Pcw\Iiif\Presentation\Model\AnnotationPage;
use Pcw\Iiif\Presentation\Model\Manifest;
use Pcw\Iiif\Presentation\Model\Range;
use Pcw\Iiif\Presentation\Value\LanguageMap;

/**
 * An item's IIIF Presentation 3 manifest (tender WP1), mapped from its fields by php-iiif's
 * ManifestMapper. The field mapping is config() below:
 *
 *   title, body              label, summary (one value per translation: English and Welsh)
 *   field_creator            metadata "Creator", language-neutral
 *   field_date               metadata "Date", language-neutral, and navDate
 *   the owner                metadata "Contributed by"
 *   field_attribution        requiredStatement, in English, with the licence (field_licence, LICENCES) added
 *   field_media (each file)  a Canvas, …/canvas/{fid}: an image, sound or video (NodeMediaResolver)
 *   field_cover              audio: the accompanying and placeholder image; video: the poster
 *   field_transcript         the recording canvas's WebVTT transcripts, one per language, also
 *                            offered as downloads (WP4)
 *   the node page            homepage
 *
 * The mapper doesn't know about the saved table of contents or annotations, so build() adds those:
 *
 *   field_iiif_structures    structures: chapters or a table of contents (WP5)
 *   published annotations    a reference to …/annotations and the …/search service, only when
 *                            the item has some (WP2, WP7)
 */
final class ItemManifestBuilder
{
    /** The site's licence codes => what the manifest says about them. */
    private const LICENCES = [
        'creative-archive' => '<a href="https://www.peoplescollection.wales/help/copyright/creative-archive-licence">Creative Archive Licence</a>',
    ];

    private readonly ManifestMapper $mapper;

    public function __construct(
        private readonly PublishingIdStrategy $ids,
        private readonly NodeRepository $nodes,
        private readonly AnnotationStorage $annotations,
        private readonly PresentationInput $structuresInput,
        private readonly AccountRepository $accounts,
        NodeMediaResolver $media,
    ) {
        $this->mapper = new ManifestMapper($ids, $this->config(), $media, rights: self::rights());
    }

    /**
     * The mapper itself, which CollectionMapper uses for each member's reference.
     */
    public function mapper(): ManifestMapper
    {
        return $this->mapper;
    }

    public function build(Node $node): Manifest
    {
        $manifest = $this->mapper->mapTranslations($node->translations());

        foreach ($this->structures($node, $manifest) as $range) {
            $manifest->addStructure($range);
        }

        // Nothing to point at, or search, until an annotation is published.
        if ($this->annotations->hasPublished($node->nid)) {
            // Referenced, written as {id, type}: viewers fetch the page from its own URL.
            $manifest->addAnnotationPage(AnnotationPage::create($this->ids->annotationPage($node->nid, UriScheme::ANNOTATIONS_PAGE))->referenced());
            $manifest->setSearchService($this->ids->search($node->nid));
        }

        return $manifest;
    }

    /**
     * How the item's fields become the manifest. (In Drupal this could live in config, loaded with
     * MappingConfig::fromArray(), apart from the callbacks.)
     */
    private function config(): MappingConfig
    {
        // Untranslated fields (translatable: false) are read once, not repeated under every language:
        // names and dates as language-neutral ("none"), the credit line as the English it is in.
        return MappingConfig::create()
            ->defaultLanguage('en')
            ->label('title')
            ->summary('body')
            ->metadata('field_creator', label: ['en' => 'Creator', 'cy' => 'Crëwr'], translatable: false)
            ->metadata('field_date', label: ['en' => 'Date', 'cy' => 'Dyddiad'], translatable: false)
            ->metadata(function (array $entity): ?string {
                return $this->accounts->load((int) FieldReader::string($entity, 'uid', 'target_id'))?->name;
            }, label: ['en' => 'Contributed by', 'cy' => 'Cyfrannwyd gan'], translatable: false)
            ->requiredStatement(['en' => 'Attribution', 'cy' => 'Priodoliad'], ['en' => 'field_attribution'], translatable: false)
            ->navDate('field_date')
            ->homepage(static fn (array $entity): array => [[
                'id' => url('/node/' . FieldReader::string($entity, 'nid')),
                'label' => ['en' => 'Item page', 'cy' => 'Tudalen yr eitem'],
            ]])
            ->canvases('field_media')
            ->coverImage('field_cover')
            ->coverImageAsPlaceholder(true)
            ->transcripts('field_transcript', for: 'field_media', downloads: true);
    }

    /**
     * field_licence => rights. None of the licences has a Creative Commons or RightsStatements.org
     * URI, so each is a statement added to the requiredStatement.
     */
    private static function rights(): MapRightsResolver
    {
        return MapRightsResolver::fromField('field_licence', array_map(
            static fn (string $html): RightsResult => RightsResult::statement(LanguageMap::from(['en' => $html])),
            self::LICENCES,
        ));
    }

    /**
     * The saved table of contents as Ranges, checked against this manifest's canvases again in
     * case a file has been removed since it was saved.
     *
     * @return list<Range>
     */
    private function structures(Node $node, Manifest $manifest): array
    {
        $saved = $this->nodes->structures($node);
        if ($saved === null || $saved === []) {
            return [];
        }
        $result = $this->structuresInput->structures($saved, $manifest);

        return $result->isValid() && is_array($result->resource) ? array_values($result->resource) : [];
    }
}
