<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Annotation\AnnotationAccess;
use App\Annotation\AnnotationFields;
use App\Annotation\AnnotationStorage;
use App\Annotation\ModerationState;
use App\Node\NodeRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Pcw\Iiif\Presentation\Mapping\AnnotationMapper;
use Pcw\Iiif\Presentation\Serializer\SerializationOptions;
use Pcw\Iiif\Presentation\Serializer\V3\Serializer;

/**
 * The moderation queue: pending annotations, oldest first, each published or rejected by a
 * moderator (tender WP3). Notifying contributors is left out of the POC.
 */
final class ModerationController extends Controller
{
    public function __construct(
        private readonly AnnotationAccess $access,
        private readonly AnnotationStorage $annotations,
    ) {
    }

    public function queue(Request $request, NodeRepository $nodes, AnnotationMapper $mapper, Serializer $serializer): View
    {
        abort_unless($this->access->canModerate(self::account($request)), 403);

        $pending = [];
        foreach ($this->annotations->loadByState(ModerationState::Pending) as $entity) {
            $node = $nodes->load(AnnotationFields::itemOf($entity));
            $pending[] = [
                'id' => AnnotationFields::idOf($entity),
                'node' => $node,
                'author' => AnnotationFields::ownerNameOf($entity),
                'motivation' => AnnotationFields::motivationOf($entity),
                'text' => AnnotationFields::textOf($entity),
                // What will be published, as php-iiif writes it.
                'json' => $serializer->serialize($mapper->map($entity), new SerializationOptions(pretty: true, includeContext: false)),
            ];
        }

        return view('moderation', ['pending' => $pending]);
    }

    /**
     * Form field: decision = publish or reject.
     */
    public function decide(Request $request, int $id): RedirectResponse
    {
        abort_unless($this->access->canModerate(self::account($request)), 403);
        $entity = $this->annotations->load($id) ?? abort(404);

        $state = match ($request->input('decision')) {
            'publish' => ModerationState::Published,
            'reject' => ModerationState::Rejected,
            default => abort(422, 'Choose publish or reject'),
        };
        $this->annotations->setState($id, $state);

        return redirect('/admin/moderation', 303)->with('status', sprintf(
            'Annotation %d by %s: %s.',
            $id,
            AnnotationFields::ownerNameOf($entity),
            strtolower($state->label()),
        ));
    }
}
