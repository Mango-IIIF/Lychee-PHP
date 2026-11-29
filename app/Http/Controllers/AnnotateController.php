<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Annotation\AnnotationAccess;
use App\Annotation\AnnotationFields;
use App\Annotation\ModerationState;
use App\Iiif\EditorSource;
use App\Iiif\IiifResponse;
use App\Node\Node;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pcw\Iiif\Presentation\Mapping\IdStrategy;

/**
 * The pages that embed <mango-annotation-editor>, for logged-in users:
 * - /node/{nid}/annotate: the item's Annotate page, which saves with an AJAX POST;
 * - /node/{nid}/edit: the node edit form (owner or admin), which posts the changeset in a hidden
 *   field with the titles and the crowdsourcing setting.
 *
 * And what the editor loads besides the public manifest: the item's annotations including the
 * pending ones this user may see (see EditorSource).
 */
final class AnnotateController extends Controller
{
    public const MODE_ANNOTATE = 'annotate';
    public const MODE_NODE_FORM = 'node';

    public function __construct(
        private readonly AnnotationAccess $access,
        private readonly EditorSource $editorSource,
        private readonly IdStrategy $ids,
    ) {
    }

    public function annotate(Request $request, Node $node): View
    {
        abort_unless($this->access->canAnnotate(self::account($request), $node), 403, 'Only the owner may annotate this item.');

        return $this->page($request, $node, self::MODE_ANNOTATE);
    }

    public function editForm(Request $request, Node $node): View
    {
        abort_unless($this->access->canEditNode(self::account($request), $node), 403, 'Only the owner or an admin may edit this item.');

        return $this->page($request, $node, self::MODE_NODE_FORM);
    }

    public function editorPage(Request $request, Node $node): Response
    {
        $account = self::account($request);
        abort_unless($this->access->canAnnotate($account, $node), 403);

        return IiifResponse::of($this->editorSource->page($node, $account), public: false);
    }

    private function page(Request $request, Node $node, string $mode): View
    {
        $account = self::account($request);
        $pending = $mode === self::MODE_NODE_FORM ? $request->session()->pull("pending_edit.{$node->nid}") : null;
        $formValues = [
            'title_en' => is_array($pending) && is_string($pending['title_en'] ?? null) ? $pending['title_en'] : ($node->title['en'] ?? ''),
            'title_cy' => is_array($pending) && is_string($pending['title_cy'] ?? null) ? $pending['title_cy'] : ($node->title['cy'] ?? ''),
            'allow_annotations' => is_array($pending) && is_bool($pending['allow_annotations'] ?? null) ? $pending['allow_annotations'] : $node->allowsAnnotations,
            'revision_log' => is_array($pending) && is_string($pending['revision_log'] ?? null) ? $pending['revision_log'] : '',
        ];
        $initialChangeset = is_array($pending) && is_array($pending['changeset'] ?? null) ? $pending['changeset'] : null;

        return view('annotate', [
            'node' => $node,
            'mode' => $mode,
            'canEdit' => $this->access->canEditNode($account, $node),
            'moderated' => $this->access->stateAfterChange($account) === ModerationState::Pending,
            'formValues' => $formValues,
            // Like drupalSettings: read by public/assets/annotate.js.
            'settings' => [
                'mode' => $mode,
                'csrfToken' => csrf_token(),
                'saveUrl' => url("/node/{$node->nid}/annotations"),
                // The editor opens the public manifest, which the changeset names.
                'manifestUrl' => $this->ids->manifest($node->nid),
                'saveLabel' => $mode === self::MODE_NODE_FORM ? 'Save' : 'Submit changes',
                ...($initialChangeset !== null ? ['initialChangeset' => $initialChangeset] : []),
                'editor' => [
                    'theme' => 'light',
                    'language' => 'en',
                    // The page already renders the item's heading, so hide Lychee's duplicate brand & title.
                    'header' => ['showBrand' => false, 'showTitle' => false],
                    ...($node->mediaType === 'audio' ? ['av' => ['showAudioArtwork' => false]] : []),
                    'annotations' => [
                        'languages' => AnnotationFields::LANGUAGES,
                        'mediaType' => $node->mediaType,
                        'userId' => $account->uri(),
                        'userName' => $account->name,
                        // The user's pending annotations, beside the manifest's published ones.
                        'sources' => [EditorSource::pageUrl($node)],
                        // permissions, visibility and contents: what this user may do on this item.
                        ...$this->access->editorOptions($account, $node),
                        // The page's own button saves to the site, so Lychee's Download button is hidden.
                        'showExport' => false,
                    ],
                ],
            ],
        ]);
    }
}
