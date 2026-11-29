<?php

declare(strict_types=1);

namespace App\Iiif;

use Illuminate\Http\Response;
use Pcw\Iiif\Presentation\Model\Resource;
use Pcw\Iiif\Presentation\Search\SearchResponse;
use Pcw\Iiif\Presentation\Serializer\SerializationOptions;
use Pcw\Iiif\Presentation\Serializer\V3\Serializer;

/**
 * A IIIF resource as an HTTP response, serialised by php-iiif with the IIIF JSON-LD content type.
 *
 * Public resources can be read from any origin (CORS), so viewers on other sites can load them
 * (tender WP1). The editor's private annotation page is for this site only and is never cached.
 *
 * Each annotation page says whether it is embedded: a recording's transcript page (which has no URL
 * of its own) is written in full, and the item's annotation page as a reference to its URL.
 */
final class IiifResponse
{
    private const PRESENTATION = 'application/ld+json;profile="http://iiif.io/api/presentation/3/context.json"';
    private const SEARCH = 'application/ld+json;profile="http://iiif.io/api/search/2/context.json"';

    public static function of(Resource|SearchResponse $resource, bool $public = true): Response
    {
        $json = (new Serializer())->serialize($resource, new SerializationOptions(pretty: true));
        $headers = ['Content-Type' => $resource instanceof SearchResponse ? self::SEARCH : self::PRESENTATION];
        if ($public) {
            $headers['Access-Control-Allow-Origin'] = '*';
        } else {
            $headers['Cache-Control'] = 'private, no-store';
        }

        return new Response($json, 200, $headers);
    }
}
