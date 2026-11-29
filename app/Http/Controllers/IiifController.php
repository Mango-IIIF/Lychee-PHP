<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Iiif\AnnotationPagePublisher;
use App\Iiif\AnnotationSearch;
use App\Iiif\CollectionBuilder;
use App\Iiif\IiifResponse;
use App\Iiif\ItemManifestBuilder;
use App\Node\Node;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The public, read-only IIIF URLs from the tender (WP1, WP2, WP7):
 *
 *   GET /iiif/3/item/{nid}/manifest
 *   GET /iiif/3/item/{nid}/annotations
 *   GET /iiif/3/item/{nid}/annotation/{aid}
 *   GET /iiif/3/item/{nid}/search?q=
 *   GET /iiif/3/collection/{nid}
 *
 * Everything is built from storage by php-iiif on each request; only published annotations appear.
 */
final class IiifController extends Controller
{
    public function manifest(Node $node, ItemManifestBuilder $manifests): Response
    {
        abort_if($node->isCollection(), 404);

        return IiifResponse::of($manifests->build($node));
    }

    public function annotations(Node $node, AnnotationPagePublisher $pages): Response
    {
        abort_if($node->isCollection(), 404);

        return IiifResponse::of($pages->page($node));
    }

    public function annotation(Node $node, int $aid, AnnotationPagePublisher $pages): Response
    {
        return IiifResponse::of($pages->annotation($node, $aid) ?? abort(404));
    }

    public function search(Request $request, Node $node, AnnotationSearch $search): Response
    {
        abort_if($node->isCollection(), 404);

        return IiifResponse::of($search->search($node, (string) $request->query('q', ''), max(0, $request->integer('page'))));
    }

    public function collection(Node $node, CollectionBuilder $collections): Response
    {
        abort_unless($node->isCollection(), 404);

        return IiifResponse::of($collections->build($node));
    }
}
