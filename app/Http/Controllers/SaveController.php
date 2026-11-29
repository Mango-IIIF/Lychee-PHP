<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Annotation\AnnotationAccess;
use App\Changeset\Changeset;
use App\Changeset\ChangesetError;
use App\Changeset\ChangesetRejected;
use App\Changeset\ChangesetService;
use App\Iiif\AnnotationPagePublisher;
use App\Node\Node;
use App\Node\NodeRepository;
use App\Submission\SubmissionLog;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pcw\Iiif\Presentation\Serializer\V3\Serializer;

/**
 * Receives a changeset from the editor page, in either of the two ways a Drupal site would:
 * - POST /node/{nid}/annotations: JSON from the Annotate page, answered with JSON;
 * - POST /node/{nid}/edit: the node edit form, with the changeset in a hidden field. The node's
 *   new revision (titles, crowdsourcing setting) and the annotations are saved in one transaction.
 *
 * Both hand the changeset to ChangesetService and, on success, send the user to the submission
 * page. Laravel has already checked the login and the CSRF token by the time these run.
 */
final class SaveController extends Controller
{
    public function __construct(
        private readonly ChangesetService $changesets,
        private readonly SubmissionLog $submissions,
        private readonly AnnotationPagePublisher $pages,
        private readonly Serializer $serializer,
    ) {
    }

    /**
     * Body: {"changeset": {…getChangeset()…}}.
     */
    public function saveJson(Request $request, Node $node): JsonResponse
    {
        $raw = $request->input('changeset');
        if (!is_array($raw)) {
            return response()->json(['ok' => false, 'errors' => [['message' => 'Expected a JSON body with a "changeset" object']]], 400);
        }

        $account = self::account($request);
        try {
            $result = $this->changesets->save(Changeset::fromArray($raw), $node, $account);
        } catch (ChangesetRejected $rejected) {
            return response()->json(['ok' => false, 'errors' => $rejected->errorsToArray()], $rejected->httpStatus());
        }
        $id = $this->submissions->add(AnnotateController::MODE_ANNOTATE, $node, $account, $raw, $result, $this->publishedPage($node));

        return response()->json([
            'ok' => true,
            'id' => $id,
            'redirectUrl' => url("/submissions/$id"),
            'idMap' => $result->idMap,
            'summary' => $result->summary(),
        ]);
    }

    /**
     * Form fields: title_en, title_cy, allow_annotations, revision_log and changeset_json.
     */
    public function saveNodeForm(Request $request, Node $node, NodeRepository $nodes, AnnotationAccess $access, ConnectionInterface $db): RedirectResponse|Response
    {
        $account = self::account($request);
        abort_unless($access->canEditNode($account, $node), 403, 'Only the owner or an admin may edit this item.');

        $raw = json_decode((string) $request->input('changeset_json'), true);
        $title = array_filter(['en' => trim((string) $request->input('title_en')), 'cy' => trim((string) $request->input('title_cy'))]);
        try {
            if (!is_array($raw)) {
                throw ChangesetRejected::because(ChangesetError::invalid('changeset', null, 'The form had no changeset'));
            }
            if (!isset($title['en'])) {
                throw ChangesetRejected::because(ChangesetError::invalid('node', null, 'The English title is required', 'title_en'));
            }
            $changeset = Changeset::fromArray($raw);
            [$vid, $result] = $db->transaction(fn (): array => [
                $nodes->saveForm($node, $title, $request->boolean('allow_annotations'), trim((string) $request->input('revision_log')), $account->uid),
                $this->changesets->save($changeset, $node, $account),
            ]);
        } catch (ChangesetRejected $rejected) {
            $request->session()->put("pending_edit.{$node->nid}", [
                'title_en' => (string) $request->input('title_en', ''),
                'title_cy' => (string) $request->input('title_cy', ''),
                'allow_annotations' => $request->boolean('allow_annotations'),
                'revision_log' => (string) $request->input('revision_log', ''),
                'changeset' => is_array($raw) ? $raw : null,
            ]);

            return response()->view('rejected', ['node' => $node, 'problems' => $rejected->errors, 'canRestore' => is_array($raw)], $rejected->httpStatus());
        }
        $id = $this->submissions->add(AnnotateController::MODE_NODE_FORM, $node, $account, $raw, $result, $this->publishedPage($node), $vid);

        return redirect("/submissions/$id", 303);
    }

    /**
     * What the site now publishes for the node, built from storage by php-iiif.
     *
     * @return array<string, mixed>
     */
    private function publishedPage(Node $node): array
    {
        return json_decode($this->serializer->serialize($this->pages->page($node)), true, flags: JSON_THROW_ON_ERROR);
    }
}
