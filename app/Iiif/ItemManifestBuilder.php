<?php

declare(strict_types=1);

namespace App\Iiif;

use App\Account\AccountRepository;
use App\Annotation\AnnotationStorage;
use App\Node\Node;
use App\Node\NodeRepository;
use Pcw\Iiif\Presentation\Exception\MappingException;
use Pcw\Iiif\Presentation\Input\PresentationInput;
use Pcw\Iiif\Presentation\Mapping\HtmlSanitizer;
use Pcw\Iiif\Presentation\Mapping\IsoDate;
use Pcw\Iiif\Presentation\Mapping\PublishingIdStrategy;
use Pcw\Iiif\Presentation\Model\AnnotationPage;
use Pcw\Iiif\Presentation\Model\Manifest;
use Pcw\Iiif\Presentation\Model\ManifestReference;
use Pcw\Iiif\Presentation\Value\LanguageMap;
use Pcw\Iiif\Presentation\Value\MetadataEntry;
use Pcw\Iiif\Presentation\Value\RequiredStatement;

/**
 * Builds an item's IIIF Presentation 3 manifest from its node fields.
 */
final class ItemManifestBuilder
{
    /** The site's licence codes => what the manifest says about them. */
    private const LICENCES = [
        'creative-archive' => '<a href="https://www.peoplescollection.wales/help/copyright/creative-archive-licence">Creative Archive Licence</a>',
    ];

    private readonly HtmlSanitizer $html;

    public function __construct(
        private readonly PublishingIdStrategy $ids,
        private readonly NodeRepository $nodes,
        private readonly AnnotationStorage $annotations,
        private readonly PresentationInput $structuresInput,
        private readonly AccountRepository $accounts,
        private readonly ItemManifestMedia $media,
    ) {
        $this->html = new HtmlSanitizer;
    }

    public function build(Node $node): Manifest
    {
        $manifest = Manifest::create($this->ids->manifest($node->nid));
        $this->setLabel($manifest, $node);
        $this->setSummary($manifest, $node);
        $this->addMetadata($manifest, $node);
        $this->setNavDate($manifest, $node);
        $this->setAttribution($manifest, $node);
        $manifest->addHomepage(url('/node/'.$node->nid), ['en' => 'Item page', 'cy' => 'Tudalen yr eitem']);

        $cover = $this->media->cover($node);
        $this->media->addCanvases($manifest, $node, $cover);
        $this->media->addTranscripts($manifest, $node);
        $thumbnail = $cover ?? ($manifest->getItems()[0]->getThumbnails()[0] ?? null);
        if ($thumbnail !== null) {
            $manifest->addThumbnail($thumbnail);
        }

        $this->addStructures($manifest, $node);
        $this->addPublishedAnnotations($manifest, $node);

        return $manifest;
    }

    public function buildReference(Node $node): ManifestReference
    {
        $reference = ManifestReference::create($this->ids->manifest($node->nid));
        $this->setLabel($reference, $node);
        $this->setNavDate($reference, $node);
        $thumbnail = $this->media->cover($node) ?? $this->media->firstCanvasThumbnail($node);
        if ($thumbnail !== null) {
            $reference->addThumbnail($thumbnail);
        }

        return $reference;
    }

    private function setLabel(Manifest|ManifestReference $resource, Node $node): void
    {
        $label = LanguageMap::from($node->title)->map($this->html->toPlainText(...));
        if (! $label->isEmpty()) {
            $resource->setLabel($label);
        } elseif ($resource instanceof Manifest) {
            throw new MappingException('Manifest has no label in title');
        }
    }

    private function setSummary(Manifest $manifest, Node $node): void
    {
        $descriptions = array_intersect_key($node->body, $node->title);
        $summary = LanguageMap::from($descriptions)->map($this->html->toPlainText(...));
        if (! $summary->isEmpty()) {
            $manifest->setSummary($summary);
        }
    }

    private function addMetadata(Manifest $manifest, Node $node): void
    {
        $creator = $this->html->toPlainText($node->creator ?? '');
        if ($creator !== '') {
            $manifest->addMetadata(MetadataEntry::create(['en' => 'Creator', 'cy' => 'Crëwr'], $creator));
        }

        $date = $this->html->toPlainText($node->date ?? '');
        if ($date !== '') {
            $manifest->addMetadata(MetadataEntry::create(['en' => 'Date', 'cy' => 'Dyddiad'], $date));
        }

        $account = $this->accounts->load($node->ownerUid);
        $contributor = $this->html->toPlainText($account?->name ?? '');
        if ($contributor !== '') {
            $manifest->addMetadata(MetadataEntry::create(['en' => 'Contributed by', 'cy' => 'Cyfrannwyd gan'], $contributor));
        }
    }

    private function setNavDate(Manifest|ManifestReference $resource, Node $node): void
    {
        $navDate = IsoDate::toNavDate($node->date);
        if ($navDate !== null) {
            $resource->setNavDate($navDate);
        }
    }

    private function setAttribution(Manifest $manifest, Node $node): void
    {
        $credit = $this->html->sanitizeIfMarkup($node->attribution ?? '');
        $licence = self::LICENCES[$node->licence ?? ''] ?? null;
        if ($credit === '' && $licence === null) {
            return;
        }

        // Sanitize the combined HTML so a plain credit and a licence link render together.
        $value = $licence === null ? $credit : $this->html->sanitize($credit.' '.$licence);
        $manifest->setRequiredStatement(RequiredStatement::create(
            ['en' => 'Attribution', 'cy' => 'Priodoliad'],
            ['en' => $value],
        ));
    }

    /**
     * The saved table of contents as Ranges, checked against this manifest's canvases again in
     * case a file has been removed since it was saved.
     */
    private function addStructures(Manifest $manifest, Node $node): void
    {
        $saved = $this->nodes->structures($node);
        if ($saved === null || $saved === []) {
            return;
        }

        $result = $this->structuresInput->structures($saved, $manifest);
        if ($result->isValid() && is_array($result->resource)) {
            foreach ($result->resource as $range) {
                $manifest->addStructure($range);
            }
        }
    }

    private function addPublishedAnnotations(Manifest $manifest, Node $node): void
    {
        if (! $this->annotations->hasPublished($node->nid)) {
            return;
        }

        // Viewers fetch the referenced annotation page from its own URL.
        $page = AnnotationPage::create($this->ids->annotationPage($node->nid, UriScheme::ANNOTATIONS_PAGE));
        $manifest->addAnnotationPage($page->referenced());
        $manifest->setSearchService($this->ids->search($node->nid));
    }
}
