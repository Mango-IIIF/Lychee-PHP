{{--
    An item's Annotate page or Edit form, with the editor embedded.

    @var \App\Node\Node $node
    @var string $mode "annotate" or "node"
    @var bool $canEdit whether the user may use the Edit form
    @var bool $moderated whether this user's changes wait for a moderator
    @var array<string, mixed> $settings read by public/assets/annotate.js
--}}
@extends('layout')

@section('title', ($mode === 'node' ? 'Edit ' : 'Annotate ') . $node->label())

@section('content')
  <nav aria-label="breadcrumb">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="/">Gallery</a></li>
      <li class="breadcrumb-item"><a href="/node/{{ $node->nid }}">{{ $node->label() }}</a></li>
      <li class="breadcrumb-item active" aria-current="page">{{ $mode === 'node' ? 'Edit' : 'Annotate' }}</li>
    </ol>
  </nav>

  <h1 class="h3">{{ $node->label() }}</h1>

  <ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link" href="/node/{{ $node->nid }}">View</a></li>
    <li class="nav-item">
      <a @class(['nav-link', 'active' => $mode === 'annotate']) href="/node/{{ $node->nid }}/annotate">Annotate</a>
    </li>
    @if ($canEdit)
      <li class="nav-item">
        <a @class(['nav-link', 'active' => $mode === 'node']) href="/node/{{ $node->nid }}/edit">Edit</a>
      </li>
    @endif
  </ul>

  @if ($moderated)
    <div class="alert alert-info">New and changed annotations are checked by a moderator before they are published.</div>
  @endif
  <div id="error-banner" class="alert alert-danger" role="alert" hidden></div>

  @if ($mode === 'node')
    <form id="node-form" method="post" action="/node/{{ $node->nid }}/edit">
      @csrf
      <input type="hidden" name="changeset_json" id="changeset-input" value="" />

      <div class="row g-3 mb-3">
        <div class="col-md-6">
          <label for="title-en" class="form-label">Title (English)</label>
          <input id="title-en" name="title_en" type="text" class="form-control" value="{{ $formValues['title_en'] }}" required />
        </div>
        <div class="col-md-6">
          <label for="title-cy" class="form-label">Teitl (Cymraeg)</label>
          <input id="title-cy" name="title_cy" type="text" class="form-control" value="{{ $formValues['title_cy'] }}" lang="cy" />
        </div>
        <div class="col-md-6">
          <div class="form-check">
            <input id="allow-annotations" name="allow_annotations" type="checkbox" value="1" class="form-check-input" @checked($formValues['allow_annotations']) />
            <label for="allow-annotations" class="form-check-label">Let anyone with an account annotate this item</label>
          </div>
        </div>
        <div class="col-md-6">
          <label for="revision-log" class="form-label">Revision log message</label>
          <input id="revision-log" name="revision_log" type="text" class="form-control" value="{{ $formValues['revision_log'] }}" />
        </div>
      </div>

      @include('partials.save-bar')
    </form>
  @else
    @include('partials.save-bar')
  @endif

  <div class="border mb-3">
    <mango-annotation-editor id="editor"></mango-annotation-editor>
  </div>

  <details>
    <summary>Changeset JSON (what will be sent)</summary>
    <pre id="changeset-json" class="bg-body-tertiary border p-2 mt-2 small overflow-auto" style="max-height: 30rem">{}</pre>
  </details>

  <script type="application/json" id="drupal-settings">@json($settings)</script>
  <script type="module" src="/vendor/lychee/mango-annotation-editor.js"></script>
  <script type="module" src="/assets/annotate.js"></script>
@endsection
