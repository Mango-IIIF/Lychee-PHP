<?php

declare(strict_types=1);

namespace App\Iiif;

use Pcw\Iiif\Presentation\Mapping\TemplateIdStrategy;

/**
 * The tender's versioned, language-neutral IIIF URI scheme, under {APP_URL}/iiif/3, as templates
 * for php-iiif's TemplateIdStrategy, which builds them and reads them back:
 *
 *   /item/{nid}/manifest          the item's manifest
 *   /item/{nid}/canvas/{fid}      one of its files (not served; a canvas is part of the manifest)
 *   /item/{nid}/annotations       its published annotations, as an AnnotationPage
 *   /item/{nid}/annotation/{aid}  one published annotation
 *   /item/{nid}/search?q=         Content Search 2.0 over its published annotations
 *   /collection/{nid}             a collection
 */
final class UriScheme
{
    /** {base} is {APP_URL}/iiif/3. */
    public const TEMPLATES = [
        'manifest' => '{base}/item/{item}/manifest',
        'canvas' => '{base}/item/{item}/canvas/{key}',
        'annotation' => '{base}/item/{item}/annotation/{key}',
        'annotationPage' => '{base}/item/{item}/{name}',
        'collection' => '{base}/collection/{item}',
        'search' => '{base}/item/{item}/search',
        // Not served: the tender has no autocomplete.
        'autocomplete' => '{base}/item/{item}/autocomplete',
    ];

    /** The AnnotationPage's {name}: /item/{nid}/annotations. */
    public const ANNOTATIONS_PAGE = 'annotations';

    public static function idStrategy(string $siteUrl): TemplateIdStrategy
    {
        return new TemplateIdStrategy(rtrim($siteUrl, '/') . '/iiif/3', self::TEMPLATES);
    }
}
