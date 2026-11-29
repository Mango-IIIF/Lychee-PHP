<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Annotation\AnnotationAccess;
use App\Submission\SubmissionLog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Where a successful save lands: what was sent, and what the site stored. Users see their own
 * submissions; moderators see everyone's.
 */
final class SubmissionController extends Controller
{
    public function show(Request $request, int $id, SubmissionLog $submissions, AnnotationAccess $access): Response
    {
        $account = self::account($request);
        $seesAll = $access->canModerate($account);
        $submission = $submissions->find($id);
        if ($submission !== null && !$seesAll && (int) $submission['uid'] !== $account->uid) {
            abort(403);
        }

        return response()->view('submission', [
            'id' => $id,
            'submission' => $submission,
            'recent' => $submissions->recent(uid: $seesAll ? null : $account->uid),
        ], $submission === null ? 404 : 200);
    }
}
