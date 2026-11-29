<?php

declare(strict_types=1);

/**
 * Every route the site answers. (Drupal: the module's routing.yml.)
 *
 * All of these are in Laravel's "web" middleware group: sessions, and CSRF checks on every POST
 * (a hidden _token field in forms, an X-CSRF-TOKEN header on AJAX requests). Routes in the `auth`
 * group send visitors who aren't logged in to /login; what each user may do there is checked by
 * App\Annotation\AnnotationAccess in the controllers.
 */

use App\Http\Controllers\AnnotateController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\IiifController;
use App\Http\Controllers\ModerationController;
use App\Http\Controllers\SaveController;
use App\Http\Controllers\SubmissionController;
use App\Node\Node;
use App\Node\NodeRepository;
use Illuminate\Support\Facades\Route;

// {node} in a path is loaded from storage, or the request is a 404.
Route::bind('node', static fn (string $nid): Node => app(NodeRepository::class)->load((int) $nid) ?? abort(404));
Route::pattern('node', '[0-9]+');

// Public pages.
Route::get('/', [GalleryController::class, 'gallery']);
Route::get('/node/{node}', [GalleryController::class, 'show']);

Route::get('/login', [AuthController::class, 'form'])->name('login')->middleware('guest');
Route::post('/login', [AuthController::class, 'login'])->middleware(['guest', 'throttle:10,1']);

Route::middleware('auth')->group(static function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);

    // The editor, and what it loads and saves.
    Route::get('/node/{node}/annotate', [AnnotateController::class, 'annotate']);
    Route::get('/node/{node}/annotate/annotations', [AnnotateController::class, 'editorPage']);
    Route::post('/node/{node}/annotations', [SaveController::class, 'saveJson']);
    Route::get('/node/{node}/edit', [AnnotateController::class, 'editForm']);
    Route::post('/node/{node}/edit', [SaveController::class, 'saveNodeForm']);

    Route::get('/submissions/{id}', [SubmissionController::class, 'show'])->whereNumber('id');

    Route::get('/admin/moderation', [ModerationController::class, 'queue']);
    Route::post('/admin/moderation/{id}', [ModerationController::class, 'decide'])->whereNumber('id');
});

// The public IIIF URLs from the tender: read-only, readable from any origin.
Route::prefix('/iiif/3')->group(static function (): void {
    Route::get('/item/{node}/manifest', [IiifController::class, 'manifest']);
    Route::get('/item/{node}/annotations', [IiifController::class, 'annotations']);
    Route::get('/item/{node}/annotation/{aid}', [IiifController::class, 'annotation'])->whereNumber('aid');
    Route::get('/item/{node}/search', [IiifController::class, 'search']);
    Route::get('/collection/{node}', [IiifController::class, 'collection']);
});
